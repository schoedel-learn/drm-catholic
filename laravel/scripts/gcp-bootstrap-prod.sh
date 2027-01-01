#!/usr/bin/env bash
# One-time, idempotent Google Cloud production bootstrap script for DRM Catholic.
# Run directly in Google Cloud Shell (https://shell.cloud.google.com) — no local
# gcloud installation required.
#
# Usage:
#   export GCP_PROJECT_ID="your-project-id"
#   bash gcp-bootstrap-prod.sh
#
# Optional overrides:
#   GCP_REGION=us-central1
#   GITHUB_REPO=schoedel-learn/drm-catholic
#   CUSTOM_DOMAIN=drm.catholic.work
#   SQL_TIER=db-f1-micro
#   SQL_INSTANCE=drm-prod-pg
#   DB_NAME=drm_prod
#   DB_USER=drm_app
#   ARTIFACT_REPO=drm-catholic
#   MAIL_FROM_ADDRESS=noreply@drm.catholic.work

set -euo pipefail

GCP_PROJECT_ID="${GCP_PROJECT_ID:-$(gcloud config get-value project 2>/dev/null || true)}"
GCP_REGION="${GCP_REGION:-us-central1}"
GITHUB_REPO="${GITHUB_REPO:-schoedel-learn/drm-catholic}"
CUSTOM_DOMAIN="${CUSTOM_DOMAIN:-drm.catholic.work}"
SQL_TIER="${SQL_TIER:-db-f1-micro}"
SQL_INSTANCE="${SQL_INSTANCE:-drm-prod-pg}"
DB_NAME="${DB_NAME:-drm_prod}"
DB_USER="${DB_USER:-drm_app}"
ARTIFACT_REPO="${ARTIFACT_REPO:-drm-catholic}"
CLOUD_RUN_SERVICE="${CLOUD_RUN_SERVICE:-drm-prod}"
MAIL_FROM_ADDRESS="${MAIL_FROM_ADDRESS:-noreply@drm.catholic.work}"
SCHEDULER_TZ="${SCHEDULER_TZ:-America/Chicago}"

if [[ -z "${GCP_PROJECT_ID}" ]]; then
  echo "ERROR: GCP_PROJECT_ID is not set. Run: export GCP_PROJECT_ID=\"your-project-id\"" >&2
  exit 1
fi

BUCKET_NAME="${GCS_PUBLIC_BUCKET:-${GCP_PROJECT_ID}-drm-prod-public}"
RUNTIME_SA_NAME="drm-prod-runtime"
DEPLOYER_SA_NAME="drm-prod-deployer"
SCHEDULER_SA_NAME="drm-prod-scheduler"
RUNTIME_SA="${RUNTIME_SA_NAME}@${GCP_PROJECT_ID}.iam.gserviceaccount.com"
DEPLOYER_SA="${DEPLOYER_SA_NAME}@${GCP_PROJECT_ID}.iam.gserviceaccount.com"
SCHEDULER_SA="${SCHEDULER_SA_NAME}@${GCP_PROJECT_ID}.iam.gserviceaccount.com"

echo "==> Bootstrapping DRM Catholic production in project '${GCP_PROJECT_ID}' (${GCP_REGION})"
gcloud config set project "${GCP_PROJECT_ID}" --quiet

# 1. Verify billing is linked
BILLING_ENABLED="$(gcloud billing projects describe "${GCP_PROJECT_ID}" --format='value(billingEnabled)' 2>/dev/null || echo 'false')"
if [[ "${BILLING_ENABLED}" != "True" && "${BILLING_ENABLED}" != "true" ]]; then
  echo "ERROR: Billing is not enabled on project '${GCP_PROJECT_ID}'." >&2
  echo "Enable billing at https://console.cloud.google.com/billing and re-run this script." >&2
  exit 1
fi

PROJECT_NUMBER="$(gcloud projects describe "${GCP_PROJECT_ID}" --format='value(projectNumber)')"

# 2. Enable required GCP APIs
echo "==> Enabling required APIs..."
gcloud services enable \
  run.googleapis.com \
  sqladmin.googleapis.com \
  secretmanager.googleapis.com \
  artifactregistry.googleapis.com \
  cloudscheduler.googleapis.com \
  iamcredentials.googleapis.com \
  storage.googleapis.com \
  logging.googleapis.com \
  cloudresourcemanager.googleapis.com \
  --project "${GCP_PROJECT_ID}"

# 3. Create Artifact Registry repository (if missing)
if ! gcloud artifacts repositories describe "${ARTIFACT_REPO}" --location "${GCP_REGION}" --project "${GCP_PROJECT_ID}" >/dev/null 2>&1; then
  echo "==> Creating Artifact Registry repository '${ARTIFACT_REPO}'..."
  gcloud artifacts repositories create "${ARTIFACT_REPO}" \
    --repository-format=docker \
    --location="${GCP_REGION}" \
    --description="DRM Catholic container images" \
    --project "${GCP_PROJECT_ID}"
else
  echo "==> Artifact Registry repository '${ARTIFACT_REPO}' already exists."
fi

# 4. Create service accounts (if missing)
create_sa() {
  local sa_name="$1"
  local display_name="$2"
  if ! gcloud iam service-accounts describe "${sa_name}@${GCP_PROJECT_ID}.iam.gserviceaccount.com" --project "${GCP_PROJECT_ID}" >/dev/null 2>&1; then
    echo "==> Creating service account '${sa_name}'..."
    gcloud iam service-accounts create "${sa_name}" \
      --display-name="${display_name}" \
      --project "${GCP_PROJECT_ID}"
  fi
}

create_sa "${RUNTIME_SA_NAME}" "DRM Catholic Production Runtime"
create_sa "${DEPLOYER_SA_NAME}" "DRM Catholic GitHub Production Deployer"
create_sa "${SCHEDULER_SA_NAME}" "DRM Catholic Cloud Scheduler Invoker"

# 5. Grant IAM roles
echo "==> Configuring IAM permissions..."
for role in roles/cloudsql.client roles/logging.logWriter; do
  gcloud projects add-iam-policy-binding "${GCP_PROJECT_ID}" \
    --member="serviceAccount:${RUNTIME_SA}" \
    --role="${role}" \
    --condition=None \
    --quiet >/dev/null
done

for role in roles/run.admin roles/artifactregistry.writer roles/cloudsql.client roles/logging.viewer; do
  gcloud projects add-iam-policy-binding "${GCP_PROJECT_ID}" \
    --member="serviceAccount:${DEPLOYER_SA}" \
    --role="${role}" \
    --condition=None \
    --quiet >/dev/null
done

gcloud iam service-accounts add-iam-policy-binding "${RUNTIME_SA}" \
  --member="serviceAccount:${DEPLOYER_SA}" \
  --role="roles/iam.serviceAccountUser" \
  --project "${GCP_PROJECT_ID}" \
  --quiet >/dev/null

gcloud projects add-iam-policy-binding "${GCP_PROJECT_ID}" \
  --member="serviceAccount:${SCHEDULER_SA}" \
  --role="roles/run.invoker" \
  --condition=None \
  --quiet >/dev/null

# 6. Create Cloud Storage bucket for persistent diocesan logos
if ! gcloud storage buckets describe "gs://${BUCKET_NAME}" --project "${GCP_PROJECT_ID}" >/dev/null 2>&1; then
  echo "==> Creating Cloud Storage bucket 'gs://${BUCKET_NAME}'..."
  gcloud storage buckets create "gs://${BUCKET_NAME}" \
    --project "${GCP_PROJECT_ID}" \
    --location "${GCP_REGION}" \
    --uniform-bucket-level-access
else
  echo "==> Cloud Storage bucket 'gs://${BUCKET_NAME}' already exists."
fi

gcloud storage buckets add-iam-policy-binding "gs://${BUCKET_NAME}" \
  --member="serviceAccount:${RUNTIME_SA}" \
  --role="roles/storage.objectAdmin" \
  --quiet >/dev/null

# 7. Create Cloud SQL PostgreSQL 16 instance (if missing)
if ! gcloud sql instances describe "${SQL_INSTANCE}" --project "${GCP_PROJECT_ID}" >/dev/null 2>&1; then
  echo "==> Creating Cloud SQL PostgreSQL 16 instance '${SQL_INSTANCE}' (takes 5-10 minutes)..."
  gcloud sql instances create "${SQL_INSTANCE}" \
    --project "${GCP_PROJECT_ID}" \
    --database-version=POSTGRES_16 \
    --tier="${SQL_TIER}" \
    --region="${GCP_REGION}" \
    --storage-size=10 \
    --storage-auto-increase \
    --backup-start-time=08:00 \
    --enable-point-in-time-recovery \
    --retained-backups-count=7
else
  echo "==> Cloud SQL instance '${SQL_INSTANCE}' already exists."
fi

CLOUDSQL_CONNECTION_NAME="$(gcloud sql instances describe "${SQL_INSTANCE}" --project "${GCP_PROJECT_ID}" --format='value(connectionName)')"

if ! gcloud sql databases describe "${DB_NAME}" --instance="${SQL_INSTANCE}" --project "${GCP_PROJECT_ID}" >/dev/null 2>&1; then
  echo "==> Creating PostgreSQL database '${DB_NAME}'..."
  gcloud sql databases create "${DB_NAME}" --instance="${SQL_INSTANCE}" --project "${GCP_PROJECT_ID}"
fi

# 8. Helper to ensure a secret exists and grant runtime accessor
ensure_secret() {
  local secret_name="$1"
  local secret_value="$2"
  if ! gcloud secrets describe "${secret_name}" --project "${GCP_PROJECT_ID}" >/dev/null 2>&1; then
    echo "==> Creating secret '${secret_name}'..."
    gcloud secrets create "${secret_name}" \
      --replication-policy=automatic \
      --project "${GCP_PROJECT_ID}"
    printf '%s' "${secret_value}" | gcloud secrets versions add "${secret_name}" \
      --data-file=- \
      --project "${GCP_PROJECT_ID}" >/dev/null
  else
    echo "==> Secret '${secret_name}' already exists (keeping existing version)."
  fi
  gcloud secrets add-iam-policy-binding "${secret_name}" \
    --member="serviceAccount:${RUNTIME_SA}" \
    --role="roles/secretmanager.secretAccessor" \
    --project "${GCP_PROJECT_ID}" \
    --quiet >/dev/null
}

latest_secret_version() {
  local secret_name="$1"
  gcloud secrets versions list "${secret_name}" \
    --project "${GCP_PROJECT_ID}" \
    --filter="state=ENABLED" \
    --sort-by="~name" \
    --limit=1 \
    --format='value(name)' | sed 's|.*/||'
}

# APP_KEY
APP_KEY_VALUE="base64:$(openssl rand -base64 32 | tr -d '\n')"
ensure_secret "drm-prod-app-key" "${APP_KEY_VALUE}"

# DB_PASSWORD (only creates DB user password when secret is created)
if ! gcloud secrets describe "drm-prod-db-password" --project "${GCP_PROJECT_ID}" >/dev/null 2>&1; then
  DB_PASSWORD_VALUE="$(openssl rand -base64 32 | tr -d '/+=' | head -c 32)"
  ensure_secret "drm-prod-db-password" "${DB_PASSWORD_VALUE}"
  if gcloud sql users list --instance="${SQL_INSTANCE}" --project "${GCP_PROJECT_ID}" --format='value(name)' | grep -qx "${DB_USER}"; then
    gcloud sql users set-password "${DB_USER}" \
      --instance="${SQL_INSTANCE}" \
      --password="${DB_PASSWORD_VALUE}" \
      --project "${GCP_PROJECT_ID}" --quiet
  else
    gcloud sql users create "${DB_USER}" \
      --instance="${SQL_INSTANCE}" \
      --password="${DB_PASSWORD_VALUE}" \
      --project "${GCP_PROJECT_ID}" --quiet
  fi
else
  ensure_secret "drm-prod-db-password" "unused"
fi

# SendGrid API Key (prompt securely only if secret does not exist yet)
if ! gcloud secrets describe "drm-prod-sendgrid-api-key" --project "${GCP_PROJECT_ID}" >/dev/null 2>&1; then
  echo ""
  read -r -s -p "Enter your SendGrid API Key (hidden input, starts with SG.): " SENDGRID_KEY
  echo ""
  if [[ -z "${SENDGRID_KEY}" ]]; then
    echo "ERROR: SendGrid API key cannot be empty." >&2
    exit 1
  fi
  ensure_secret "drm-prod-sendgrid-api-key" "${SENDGRID_KEY}"
  unset SENDGRID_KEY
else
  ensure_secret "drm-prod-sendgrid-api-key" "unused"
fi

APP_KEY_VER="$(latest_secret_version drm-prod-app-key)"
DB_PASS_VER="$(latest_secret_version drm-prod-db-password)"
SENDGRID_VER="$(latest_secret_version drm-prod-sendgrid-api-key)"

# 9. Workload Identity Federation for GitHub Actions (keyless deploys)
WIF_POOL="github-pool"
WIF_PROVIDER="github-provider"

if ! gcloud iam workload-identity-pools describe "${WIF_POOL}" --location="global" --project "${GCP_PROJECT_ID}" >/dev/null 2>&1; then
  echo "==> Creating Workload Identity Pool '${WIF_POOL}'..."
  gcloud iam workload-identity-pools create "${WIF_POOL}" \
    --location="global" \
    --display-name="GitHub Actions Pool" \
    --project "${GCP_PROJECT_ID}"
fi

if ! gcloud iam workload-identity-pools providers describe "${WIF_PROVIDER}" --workload-identity-pool="${WIF_POOL}" --location="global" --project "${GCP_PROJECT_ID}" >/dev/null 2>&1; then
  echo "==> Creating OIDC provider '${WIF_PROVIDER}'..."
  gcloud iam workload-identity-pools providers create-oidc "${WIF_PROVIDER}" \
    --workload-identity-pool="${WIF_POOL}" \
    --location="global" \
    --display-name="GitHub Actions OIDC" \
    --issuer-uri="https://token.actions.githubusercontent.com" \
    --attribute-mapping="google.subject=assertion.sub,attribute.repository=assertion.repository,attribute.environment=assertion.environment" \
    --attribute-condition="assertion.repository == '${GITHUB_REPO}' && assertion.environment == 'production'" \
    --project "${GCP_PROJECT_ID}"
fi

gcloud iam service-accounts add-iam-policy-binding "${DEPLOYER_SA}" \
  --project "${GCP_PROJECT_ID}" \
  --role="roles/iam.workloadIdentityUser" \
  --member="principalSet://iam.googleapis.com/projects/${PROJECT_NUMBER}/locations/global/workloadIdentityPools/${WIF_POOL}/attribute.repository/${GITHUB_REPO}" \
  --quiet >/dev/null

WIF_PROVIDER_FULL="projects/${PROJECT_NUMBER}/locations/global/workloadIdentityPools/${WIF_POOL}/providers/${WIF_PROVIDER}"

# 10. Create Cloud Scheduler job for weekday 7:30 AM reminders
SCHEDULER_JOB="drm-prod-weekday-reminders"
SCHEDULER_URI="https://${GCP_REGION}-run.googleapis.com/apis/run.googleapis.com/v1/namespaces/${GCP_PROJECT_ID}/jobs/drm-prod-reminders:run"

if ! gcloud scheduler jobs describe "${SCHEDULER_JOB}" --location="${GCP_REGION}" --project "${GCP_PROJECT_ID}" >/dev/null 2>&1; then
  echo "==> Creating Cloud Scheduler job '${SCHEDULER_JOB}'..."
  gcloud scheduler jobs create http "${SCHEDULER_JOB}" \
    --location="${GCP_REGION}" \
    --schedule="30 7 * * 1-5" \
    --time-zone="${SCHEDULER_TZ}" \
    --uri="${SCHEDULER_URI}" \
    --http-method=POST \
    --oauth-service-account-email="${SCHEDULER_SA}" \
    --project "${GCP_PROJECT_ID}"
else
  echo "==> Cloud Scheduler job '${SCHEDULER_JOB}' already exists."
fi

cat <<EOF

========================================================================
Bootstrap complete! Paste these into GitHub:
  Repo -> Settings -> Environments -> New environment: "production"
  Add each item under "Environment variables":
========================================================================
GCP_PROJECT_ID                  = ${GCP_PROJECT_ID}
GCP_REGION                      = ${GCP_REGION}
GCP_ARTIFACT_REPOSITORY         = ${ARTIFACT_REPO}
GCP_WIF_PROVIDER                = ${WIF_PROVIDER_FULL}
GCP_DEPLOYER_SERVICE_ACCOUNT    = ${DEPLOYER_SA}
GCP_CLOUDSQL_CONNECTION_NAME    = ${CLOUDSQL_CONNECTION_NAME}
GCS_PUBLIC_BUCKET               = ${BUCKET_NAME}
CLOUD_RUN_SERVICE               = ${CLOUD_RUN_SERVICE}
APP_URL                         = https://${CUSTOM_DOMAIN}
MAIL_FROM_ADDRESS               = ${MAIL_FROM_ADDRESS}
APP_KEY_SECRET_VERSION          = ${APP_KEY_VER}
DB_PASSWORD_SECRET_VERSION      = ${DB_PASS_VER}
SENDGRID_API_KEY_SECRET_VERSION = ${SENDGRID_VER}
========================================================================

Next steps:
  1. Run GitHub Actions -> "Deploy DRM Production" with seed_reference_data = true
  2. Map ${CUSTOM_DOMAIN} on GoDaddy (see docs/gcp-production-deployment.md)
  3. Provision your first diocese tenant using the drm-prod-migrate Cloud Run Job
EOF
