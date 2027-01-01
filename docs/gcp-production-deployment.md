# Google Cloud Production Deployment Guide (`drm.catholic.work`)

This guide takes DRM Catholic from your existing Google Cloud project (currently used for Gemini) to a production hosting stack using:

- **Cloud Run** (`drm-prod`) — FrankenPHP + PHP 8.4, auto-HTTPS, scales cleanly
- **Managed PostgreSQL (Neon free plan)** — external Postgres over TLS (`DB_SSLMODE=require`); no Cloud SQL instance, so there is no idle database charge. Keep the Neon project within its free limits (1 GB storage, 100 CU-hours/month, scale-to-zero)
- **Cloud Storage** (`<project>-drm-prod-public`) — mounted at `/app/storage/app/public` so uploaded diocesan logos persist across deploys
- **Secret Manager** — pinned secrets (`APP_KEY`, `DB_PASSWORD`, SendGrid API key, and optional paid Gemini API key)
- **Cloud Run Jobs + Cloud Scheduler** — safe `migrate --force` job (`drm-prod-migrate`) and weekday 7:30 AM reminders job (`drm-prod-reminders`)
- **SendGrid SMTP** (`smtp.sendgrid.net:587`) + **GoDaddy DNS** (`drm.catholic.work`)
- **GitHub Actions (Workload Identity Federation)** — keyless deploys via [deploy-prod.yml](../.github/workflows/deploy-prod.yml)

Your existing public demo pipeline (`laravel/Dockerfile`, `laravel/scripts/start-demo.sh`, `.github/workflows/deploy-demo.yml`) remains completely untouched.

---

## Pipeline: Local workstation (Dev) → GitHub `main` (Staging / Review) → Google Cloud (Production)

Changes flow through one deliberate pipeline:

1. **Local workstation (Dev):** Develop and test in the workstation checkout on a branch, then push the branch and open a Pull Request into `main`.
2. **GitHub `main` (Staging / Review Gate):** [ci.yml](../.github/workflows/ci.yml) runs PHPUnit tests against PostgreSQL 16, full migration chain, Pint, ESLint, Prettier, Vite build, Docker smoke test, and Composer/npm audits. `main` is PR-only and protected by required status checks. Every merge into `main` refreshes the disposable Cloud Run demo preview (`.github/workflows/deploy-demo.yml`).
3. **Google Cloud (Production — `drm.catholic.work`):** Production is never deployed automatically from `main`. Release it on purpose with a `v*` tag or a manual **Run workflow** dispatch of [deploy-prod.yml](../.github/workflows/deploy-prod.yml); the run pauses at the `production` GitHub Environment for the required reviewer approval, runs `migrate --force`, probes `/api/v1/health`, and promotes traffic with automatic rollback on failure.

> **Automatic Holy See Reference Checks:** Every Monday at 13:00 UTC, [sync-holy-see.yml](../.github/workflows/sync-holy-see.yml) deterministically checks official `vatican.va`, `press.vatican.va`, `*.va`, and `nuntiususa.org` sources and opens a **Pull Request** only when a validated change is detected. Merging a reviewed PR runs `CI` on `main`; the updated `HolySeeSeeder` reaches production on the next deliberate production release (`v*` tag or manual dispatch of `deploy-prod.yml`).

---

## Step 1: Confirm Billing on Your Existing GCP Project

1. Open [Google Cloud Console](https://console.cloud.google.com/) and select your existing project.
2. Confirm a **Billing Account** is linked under **Billing** (Cloud Run's free tier requires billing enabled, even at $0 usage).
3. **Important privacy check:** If you ever enable optional AI in production, use an **Ollama Cloud** account whose terms match your Privacy Policy—Ollama states that cloud prompts and responses are never logged or used for training—and keep the default non-China-origin model (`gemma4:31b`).

---

## Step 2: Configure SendGrid & GoDaddy DNS for Email

1. In [SendGrid](https://app.sendgrid.com/), go to **Settings → Sender Authentication → Authenticate Your Domain**.
2. Choose **GoDaddy** as your DNS host and enter `catholic.work` (or `drm.catholic.work`).
3. Add the **3 CNAME records** SendGrid gives you into **GoDaddy → Domain Portfolio → `catholic.work` → DNS → Add New Record**, then click **Verify** in SendGrid.
4. Go to **Settings → API Keys → Create API Key**:
   - Name: `drm-catholic-production`
   - Permissions: **Restricted Access → Mail Send (Full Access)**
   - Copy the generated key (`SG....`) — you will paste it once into Cloud Shell in Step 3.

---

## Step 3: Run the One-Time Bootstrap Script in Google Cloud Shell

You do **not** need to install `gcloud` on Windows. Use the browser terminal:

1. In Google Cloud Console, click **Activate Cloud Shell** (`>_` icon in the top bar).
2. Run (with your Neon connection details):
   ```bash
   git clone https://github.com/schoedel-learn/drm-catholic.git
   cd drm-catholic
   export GCP_PROJECT_ID="YOUR-PROJECT-ID"
   export DB_HOST="YOUR-NEON-POOLER-HOST"
   export DB_DIRECT_HOST="YOUR-NEON-DIRECT-HOST"
   export DB_NAME="neondb"
   export DB_USER="neondb_owner"
   bash laravel/scripts/gcp-bootstrap-prod.sh
   ```
   *(The script also accepts `DB_PASSWORD` and `SENDGRID_API_KEY` from the environment for non-interactive runs; otherwise it prompts with hidden input.)*
3. When prompted, paste your **managed PostgreSQL password** and **SendGrid API Key** (`SG....`, input is hidden).
4. The script creates no Cloud SQL instance. When complete, it prints a table of exact values for **Step 4**.

> **Cost note:** Cloud Run scales to zero (2M requests, 180k vCPU-seconds, and 360k GiB-seconds per month free on request-based billing in us-central1), and Neon's free plan scales to zero with no overage billing. The production workflow caps Cloud Run at 2 instances. Keep an eye on Artifact Registry storage (0.5 GB free per month) by pruning old images.

---

## Step 4: Add GitHub `production` Environment Variables

1. On GitHub, open **`schoedel-learn/drm-catholic` → Settings → Environments → New environment**.
2. Name it **`production`**.
3. *(Recommended)* Check **Required reviewers** and add yourself so every production release gets your approval click.
4. Under **Environment variables**, paste every variable printed by `gcp-bootstrap-prod.sh`:
   - `GCP_PROJECT_ID`
   - `GCP_REGION`
   - `GCP_ARTIFACT_REPOSITORY`
   - `GCP_WIF_PROVIDER`
   - `GCP_DEPLOYER_SERVICE_ACCOUNT`
   - `GCS_PUBLIC_BUCKET`
   - `CLOUD_RUN_SERVICE`
   - `APP_URL` (`https://drm.catholic.work`)
   - `DB_HOST` (Neon pooler hostname)
   - `DB_DIRECT_HOST` (Neon direct hostname, used for migrations)
   - `DB_PORT` (`5432`)
   - `DB_DATABASE` (e.g., `neondb`)
   - `DB_USERNAME` (e.g., `neondb_owner`)
   - `DB_SSLMODE` (`require`)
   - `MAIL_FROM_ADDRESS` (e.g., `noreply@drm.catholic.work`)
   - `APP_KEY_SECRET_VERSION`
   - `DB_PASSWORD_SECRET_VERSION`
   - `SENDGRID_API_KEY_SECRET_VERSION`

*(Leave `OLLAMA_API_KEY_SECRET_VERSION` unset if you want production to stay 100% AI-free at the server level as well as per-diocese.)*

---

## Step 5: Run Your First Production Deploy

1. In GitHub, go to **Actions → Deploy DRM Production → Run workflow**.
2. Check **`seed_reference_data` = `true`** (for the initial launch only — seeds US dioceses, canonical roles, liturgical calendar, Holy See, and USCCB committees; never seeds demo users or fictional data).
3. Click **Run workflow**.

The workflow builds `laravel/Dockerfile.prod`, runs `drm-prod-migrate` (`migrate --force` + `ProductionReferenceSeeder`), updates `drm-prod-reminders`, deploys `drm-prod`, verifies `/api/v1/health`, and promotes traffic.

---

## Step 6: Point `drm.catholic.work` (GoDaddy) to Cloud Run

In **Google Cloud Shell**, create the custom domain mapping:

```bash
gcloud beta run domain-mappings create \
  --service drm-prod \
  --domain drm.catholic.work \
  --region us-central1 \
  --project "$GCP_PROJECT_ID"
```

1. If Google asks you to verify ownership of `catholic.work`, add the shown **TXT record** in **GoDaddy DNS** and wait ~5 minutes, then re-run the command.
2. The expected DNS record is already in place: `CNAME drm → ghs.googlehosted.com` (TTL 600) in GoDaddy for `catholic.work`. Remove any conflicting `A`/`CNAME` record for `drm`.
3. Google Cloud automatically provisions and renews the **HTTPS/SSL certificate** (usually 15–60 minutes after DNS propagates).

---

## Step 7: Provision Your First Real Diocesan Tenant (No SSH Needed)

Run this one-liner in **Google Cloud Shell** to create a real diocesan workspace bound to its jurisdiction:

```bash
gcloud run jobs execute drm-prod-migrate \
  --region us-central1 \
  --project "$GCP_PROJECT_ID" \
  --args="tenant:provision,--jurisdiction=Diocese of Example,--email=chancellor@example.org,--name=Jane Doe" \
  --wait
```

Inspect the execution logs in Cloud Console → **Cloud Run → Jobs → `drm-prod-migrate`** to retrieve the generated initial password (then ask the admin to change their password and enable 2FA right away).

---

## Step 8: Optional Ollama Cloud API Key (If Enabling Opt-In AI Later)

Even if you add a server key, every diocese still starts with **AI OFF by default (`Local Mode — No AI`)**. To make optional AI available only for dioceses that explicitly opt in via Team Settings:

```bash
printf '%s' "YOUR_OLLAMA_CLOUD_API_KEY" | gcloud secrets create drm-prod-ollama-api-key --replication-policy=automatic --data-file=- --project "$GCP_PROJECT_ID"
gcloud secrets add-iam-policy-binding drm-prod-ollama-api-key \
  --member="serviceAccount:drm-prod-runtime@${GCP_PROJECT_ID}.iam.gserviceaccount.com" \
  --role="roles/secretmanager.secretAccessor" \
  --project "$GCP_PROJECT_ID"
```

Then add these to the GitHub `production` environment and re-run **Deploy DRM Production**:

- `OLLAMA_API_KEY_SECRET_VERSION = 1` (pinned version of `drm-prod-ollama-api-key`)
- optionally `OLLAMA_MODEL` (default `gemma4:31b`, an actively maintained non-China-origin model) and `OLLAMA_BASE_URL` (default `https://ollama.com`)

Cloud Run cannot reach a laptop-local Ollama daemon, so production uses Ollama Cloud's pay-as-you-go API. While `OLLAMA_API_KEY_SECRET_VERSION` is unset, the workflow sets `AI_VERIFICATION_DRIVER=null` and no AI requests are made from production at all.

---

## Step 9: Configure Stripe Subscriptions & Webhooks

Diocesan subscriptions are attached at the **Team (Diocese)** level via Laravel Cashier under **Admin → Billing & Subscription** (`/billing`, restricted to diocese administrators / team owners).

1. In your [Stripe Dashboard](https://dashboard.stripe.com/):
   - Create recurring Products & Prices for **Diocesan Standard** (monthly & annual) and **Archdiocesan / Enterprise** (monthly & annual).
   - *(Optional)* Enable **US Bank Account (ACH Direct Debit)** in Payment Methods if diocesan finance offices prefer bank transfers over cards.
   - Enable the **Customer Billing Portal** under **Settings → Billing → Customer portal** so administrators can update payment methods, download invoices, and switch plans.
2. Add a webhook endpoint under **Developers → Webhooks**:
   - **Endpoint URL:** `https://drm.catholic.work/stripe/webhook`
   - **Events to listen for:**
     - `checkout.session.completed`
     - `customer.subscription.created`
     - `customer.subscription.updated`
     - `customer.subscription.deleted`
     - `invoice.payment_succeeded`
     - `invoice.payment_failed`
   - Copy the signing secret (`whsec_...`).
3. Store `STRIPE_KEY`, `STRIPE_SECRET`, and `STRIPE_WEBHOOK_SECRET` in **Google Cloud Secret Manager** and set your four `STRIPE_PRICE_*` IDs (see [`.env.example`](../laravel/.env.example)) in your production service configuration.

