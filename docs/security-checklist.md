# Security Checklist for schoedel-learn/drm-catholic

**Last Verified:** 2027-01-01
**Reviewer:** Barry Schoedel

## Branch Protection (`main` Ruleset)
- [x] `Branch Protection` ruleset active on `refs/heads/main`
- [x] Pull Request + 5 required status checks enforced
- [x] Force-push disabled (`non_fast_forward`)
- [x] Branch deletion disabled (`deletion`)
- [x] Merged branches auto-deleted (`delete_branch_on_merge`)

## Dependabot & Dependency Security
- [x] Dependabot alerts enabled (0 open alerts)
- [x] Dependabot security updates enabled
- [x] `.github/dependabot.yml` configured for Composer & GitHub Actions

## Secret Scanning
- [x] Secret scanning enabled
- [x] Push protection enabled
- [ ] Non-provider secret patterns (unavailable / stays disabled on current GitHub plan)

## Code Scanning
- [x] CodeQL workflow active (`.github/workflows/codeql.yml`, 0 open alerts)
- [x] Weekly scans scheduled

## Actions & Deployment Environments
- [x] Default `GITHUB_TOKEN` permissions set to `read`
- [x] Zero `pull_request_target` triggers across all workflows
- [x] Actions allowed to open review Pull Requests (for weekly `sync-holy-see.yml`)
- [x] `demo` environment restricted to `main` branch
- [x] `production` environment created with `schoedel-learn` required reviewer and restricted to `main` branch & `v*` tags
- [x] GCP Workload Identity Federation scoped to repository **and** `production` environment (in `laravel/scripts/gcp-bootstrap-prod.sh`)

## Access & Auth
- [x] Single admin collaborator (`schoedel-learn`)
- [x] Private vulnerability reporting enabled
- [ ] Verify **Fork pull request workflows** is set to *Require approval for all outside collaborators* (`https://github.com/schoedel-learn/drm-catholic/settings/actions`)
- [ ] Confirm 2FA is active on your GitHub account

## Secrets Management
- [x] No real secrets in current `HEAD` (verified via regex scan)
- [ ] Review/resolve historical Secret Scanning Alert #1 (`google_api_key` in historical Velzon template commit `92cb6d74` — `laravel/resources/views/velzon/maps-google.blade.php`)
- [x] Production secrets stored in Google Cloud Secret Manager (pinned versions only)
