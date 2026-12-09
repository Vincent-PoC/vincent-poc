# EVCS Licensee Dashboard

Public dashboard of Malaysia's EV Charging System (EVCS) licensees, built from the
Suruhanjaya Tenaga licence export. Scope, KPIs and cleaning rules: [docs/proposal.md](docs/proposal.md).

| Part | Stack | Deployed to |
| --- | --- | --- |
| `api/` | Laravel 13, PHP 8.4, `serversideup/php:8.4-fpm-nginx` | Railway (Docker) |
| `web/` | Nuxt 4 SPA (`ssr: false`), Nuxt UI, ECharts | Cloudflare Pages (static) |
| Database | Postgres 17 locally, Supabase Postgres in production | Supabase |
| `tests/k6/` | k6 load scripts | runs in CI |
| `infra/cloudrun/` | Cloud Run migration path, disabled by default | - |

## Prerequisites

- Docker Desktop (running)
- Node 22.22.3+ and pnpm (only for running web lint, unit and E2E tests on the host)
- k6 (only for the load tests)

PHP and Composer are **not** needed on the host: every PHP command runs inside the `api` container.

## Run locally

```bash
cp .env.example .env
# Fill in APP_KEY and POSTGRES_PASSWORD. To generate an APP_KEY:
docker run --rm serversideup/php:8.4-cli php -r "echo 'base64:'.base64_encode(random_bytes(32)).PHP_EOL;"

docker compose up -d --wait
```

| URL | What |
| --- | --- |
| http://localhost:3000 | Nuxt dev server |
| http://localhost:8080/api/ping | API ping |
| http://localhost:8080/health | Health checks (database, disk); 503 if one fails |
| http://localhost:8080/docs/api | Generated OpenAPI docs (local environment only) |

Notes:

- `vendor/` (api) and `node_modules/` + `.nuxt/` (web) live in Docker volumes, not in your folder.
  After changing `composer.json`, run `docker compose exec api composer install`.
  After changing `web/package.json`, run `docker compose restart web`.
- On Windows, API requests in the dev stack take 150–350 ms because PHP reads the code through
  the Windows bind mount. The same request takes ~20 ms in the production image. CI runs on Linux
  and is not affected.
- `/health` checks the disk of the machine running Docker and fails above 90 % used.

## Tests and checks

```bash
# API (inside the container)
docker compose exec api php artisan test
docker compose exec api ./vendor/bin/pint --test
docker compose exec api ./vendor/bin/phpstan analyse

# Web (on the host)
cd web
pnpm install
pnpm lint
pnpm typecheck
pnpm test                 # Vitest
pnpm exec playwright install chromium   # first time only
pnpm test:e2e             # Playwright, needs `docker compose up -d --wait` first

# Load (from the repo root, stack running)
k6 run tests/k6/smoke.js
```

API tests run against the `evcs_test` Postgres database, which the postgres container creates on first start.

## CI/CD

| Workflow | Trigger | What it does |
| --- | --- | --- |
| `pr.yml` | pull request | Pint, Larastan, `composer audit`; Pest on Postgres (coverage ≥ 75 %); ESLint, `vue-tsc`, Vitest; production image + Trivy; compose stack + Playwright + k6 smoke; Gitleaks |
| `main.yml` | push to `main` | Build production image → GHCR (`sha-<commit>`, `main`) |
| Railway | push to `main`, after CI | Builds `api/Dockerfile` and deploys staging |
| `staging-smoke.yml` | Railway deployment succeeds | k6 smoke on staging |
| Dependabot | weekly | composer, npm, GitHub Actions, Docker base image |

`release.yml` (production) and `nightly.yml` (k6 load + security scans) come later.

### Staging (Railway + Supabase)

Staging API: <https://vincent-poc-production.up.railway.app> (`/health`, `/api/ping`).

Railway deploys `main` through its GitHub integration; no GitHub secrets are needed.
Railway calls its environment "production", but in this project it is staging.

Railway service settings:

- Source: root directory `/api`, branch `main`, **Wait for CI** on.
  Railway builds `api/Dockerfile`; its last stage, `production`, is the one used.
- Region: Southeast Asia (Singapore), the same region as the Supabase project.
  Keep them together: across regions each request took ~4 s instead of ~0.1 s.
- Networking: public domain on port `8080`. Deploy: healthcheck path `/health`.
- Variables: `APP_KEY`, `DB_URL`, `CORS_ALLOWED_ORIGINS` (the Cloudflare Pages domain
  and `http://localhost:3000`). Every other production default is set in the Dockerfile.

`DB_URL` is the Supabase **Session pooler** URI (port 5432) with `?sslmode=require`
appended. The direct connection is IPv6-only and Railway cannot reach it.
Percent-encode special characters in the password (`@` → `%40`).

`staging-smoke.yml` runs the k6 smoke test against staging when Railway reports a
successful deployment. You can also start it by hand from the Actions tab.

### Frontend (Cloudflare Pages)

Frontend: <https://evcs-dashboard.pages.dev>. Cloudflare Pages deploys `main` through its
GitHub integration. Other branches get preview URLs.

New Cloudflare dashboards open the Workers flow by default. Create the project from
`https://dash.cloudflare.com/?to=/:account/pages/new/provider/github` instead.

| Setting | Value |
| --- | --- |
| Framework preset | None |
| Root directory | `web` |
| Build command | `pnpm generate` |
| Build output directory | `.output/public` |
| Variables | `NODE_VERSION=22.23.5`, `PNPM_VERSION=12.26.0`, `NITRO_PRESET=static`, `NUXT_PUBLIC_API_BASE=https://vincent-poc-production.up.railway.app` |

`NITRO_PRESET=static` is required. Without it Nuxt detects Cloudflare Pages, switches to
the `cloudflare-pages` preset, writes to `dist/` and adds a server worker. The site must
stay static. Set it in both the Production and Preview environments, and enter the value
without a trailing newline: a value of `static` plus a newline fails with "Nitro entry is missing".

The API's `CORS_ALLOWED_ORIGINS` on Railway must include `https://evcs-dashboard.pages.dev`.
Per-deployment URLs (`<hash>.evcs-dashboard.pages.dev`) are not on the allowlist.

### Repository visibility

The repo is private for now. A free organization cannot protect branches on a private
repo, so `main` relies on the workflow rule: no direct pushes, and merge only through a
PR once every check is green. Private repos also get 2,000 Actions minutes a month.

When the repo goes public, apply the prepared rules (PR required, all CI checks and
Cloudflare Pages green, admins included, no force pushes or deletion):

```bash
gh api -X PUT repos/Vincent-PoC/vincent-poc/branches/main/protection --input .github/branch-protection.json
```

If a job is renamed in `pr.yml`, update the check names in that file to match.

## Secrets

Never commit secrets. `.env.example` holds placeholders only; `.env` is gitignored.
