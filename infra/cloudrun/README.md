# Moving the API to Google Cloud Run

The API runs on Railway (README, "Production"). This folder is the way off Railway, kept ready
but **off by default**: nothing here is applied or run by CI until someone does the steps below.

**When to use it:** the Railway credit runs out, Railway is down for a long time, or a Google
Cloud account with billing becomes available and the API should live there.

**What moves:** only the API container. The database stays on Supabase (same `DB_URL`, same data)
and the frontend stays on Cloudflare Pages. The image is the one `main.yml` already pushes to GHCR,
so nothing is rebuilt.

| Here | Does |
| --- | --- |
| `main.tf` | Cloud Run service (0.5 GB, 1 vCPU, scales 0–2, Singapore), Artifact Registry repository, runtime service account, Secret Manager secrets, and Workload Identity Federation so GitHub Actions can deploy without a stored Google key |
| `variables.tf`, `terraform.tfvars.example` | project, region, service name, CORS origins |
| `outputs.tf` | the service URL and the GitHub variables the deploy workflow needs |
| `../../.github/workflows/cloudrun-deploy.yml` | manual deploy of a `v*` tag: copies the GHCR image to Artifact Registry, updates the service, waits for `/api/ping` to report the commit, checks `/health`. Skipped unless `CLOUDRUN_ENABLED` is `true` |

**Cost.** Cloud Run bills per request and has a monthly free tier; at this dashboard's traffic it
should stay inside it, but check the current Cloud Run pricing page before switching. Images in
Artifact Registry are trimmed to the 5 most recent.

## Steps

Needs: a Google Cloud project with billing, the `gcloud` CLI (logged in as an owner of the
project) and Terraform 1.6 or later. Run from this folder.

**1. Create the resources.**

```bash
cp terraform.tfvars.example terraform.tfvars    # fill project_id and cors_allowed_origins
terraform init
terraform apply
```

The service starts with Google's placeholder image; the real one comes in step 4.

**2. Fill the secrets.** The same values as the Railway production service. Each command asks for
the value, so it does not end up in the shell history:

```bash
for s in app-key db-url admin-email admin-password sentry-laravel-dsn ops-ingest-token; do
  read -r -s -p "evcs-$s: " v; echo
  printf %s "$v" | gcloud secrets versions add "evcs-$s" --data-file=-
done
```

`DB_URL` is the Supabase Session pooler URI. `APP_KEY` may also be a new one: the API stores
nothing encrypted with it, and admin tokens live in the database.

**3. Set the GitHub repository variables** (Settings → Secrets and variables → Actions →
Variables) from:

```bash
terraform output github_variables
```

`CLOUDRUN_ENABLED`, `GCP_PROJECT_ID`, `GCP_REGION`, `CLOUDRUN_SERVICE`,
`GCP_WORKLOAD_IDENTITY_PROVIDER`, `GCP_DEPLOY_SERVICE_ACCOUNT`. None of them is a secret.

**4. Deploy the current production version.** Actions → **Cloud Run deploy** → Run workflow →
the tag production runs now (the latest `v*`). On the first start the image runs the migrations and
the admin seeder, as on Railway; with the same `DB_URL` there is nothing to migrate.

**5. Check it.** `terraform output api_url`, then open `<url>/health` (both checks `ok`) and
`<url>/api/stats/overview` (the same numbers as production).

**6. Switch production to it.**

1. Set the repository variable `PRODUCTION_API_URL` to the Cloud Run URL (no trailing `/`).
   `release.yml`, `nightly.yml` and `ops-report.yml` read it.
2. Actions → **Release** → Run workflow → the same tag. This rebuilds the production frontend
   against the new API and runs the release checks and k6 smoke against it.
3. Point the UptimeRobot production monitor at `<url>/health`.
4. Once the frontend works against Cloud Run, stop the Railway production service.

**Rolling back the switch:** set `PRODUCTION_API_URL` back to the Railway URL, start the Railway
service again and re-run the Release workflow with the same tag.

## After the switch

- **Each release** still moves the `release` branch and uploads the frontend; the API is not on
  Railway any more, so after every release run **Cloud Run deploy** with the same tag. Folding that
  into `release.yml` is a small change once Cloud Run is the real target.
- **Environment variables** other than the image and the commit: change them with
  `gcloud run services update evcs-api --region asia-southeast1 --update-env-vars KEY=value`
  (Terraform sets them only when it creates the service).
- **Cold starts** behave like Railway's sleep: the first request after a quiet spell waits a few
  seconds, and the web shows "The server is waking up".
- **Staging** stays on Railway. This configuration holds one service; for a Cloud Run staging,
  use a second Google Cloud project with `environment = "staging"`.

## Other option: Back4app Containers

The proposal's fallback without a card. It has 256 MB of memory, half of Railway's 0.5 GB; the
API idles at about 60 MB, but an import of the full export has not been measured under that limit.
It is not set up here. If it is ever needed: deploy `api/` with its Dockerfile (target
`production`), set the same variables as Railway, and test an import before switching
`PRODUCTION_API_URL`.
