# EVCS Licensee Dashboard

Public overview dashboard of Malaysia's EV Charging System (EVCS) licensees (2,531 licence rows from the Suruhanjaya Tenaga Looker Studio export). Solo project, company assessment, **demo on 2026-12-22, feature freeze 2026-12-18**.

`docs/proposal.md` is the original plan (v4) for scope, KPIs, cleaning rules and schedule. Never edit it. `docs/implementation.md` records what was built and every decision that departs from the proposal; where they differ, it wins. Read both before starting any task. If a request conflicts with them, point out the conflict before writing code. Record each new decision, with its date and reason, in `docs/implementation.md`, and keep its progress and measured numbers current.

## Scope rules

The proposal sorts work into three tiers. Respect them:

- **Must deliver**: Overview, Explorer, state-level Map, Data Quality, Admin upload; Excel import + cleaning; unit / functional / E2E / stress tests; CI/CD; Railway deploy.
- **Simplified**: security scans = Trivy, Gitleaks, Dependabot, `composer audit` only. Monitoring = `/health`, Sentry, UptimeRobot only. One main admin (owner, from `ADMIN_EMAIL`) who always has every page and whose account and pages no one can change; other admin accounts can be given any of the admin pages (Data management, Ops, Audit log, Users), and an admin with Users gives only the pages they have and never changes the main admin or their own account (user's choice, 2026-12-14 / 2026-12-15, widened 2026-12-17).
- **Bonus**: district map, weekly digest, audit logs, PDF export, Semgrep/CodeQL, Pulse, heatmap, geocoded map, i18n. **Do not build bonus items unless I ask for one explicitly.**

Prefer the smallest change that meets the task. Don't add packages, layers or abstractions the proposal doesn't call for. Ask first if you think one is needed.

## Stack

- `api/`: Laravel 13, PHP 8.4. Container image `serversideup/php:8.4-fpm-nginx`. Postgres (Supabase in prod) via the `pgsql` driver. Sanctum for admin auth only. Scramble for OpenAPI. `maatwebsite/excel` with chunk reading. spatie/laravel-health for `/health`.
- `web/`: Nuxt 4 + Vue 3 + TypeScript, `ssr: false`, built with `nuxt generate` and deployed as static files to Cloudflare Pages. Nuxt UI / Tailwind, ECharts via vue-echarts.
- `docker-compose.yml` at the root runs api + postgres (+ web dev server) locally and in CI.
- `tests/k6/`: k6 scripts. `infra/cloudrun/`: Terraform for Cloud Run plus `.github/workflows/cloudrun-deploy.yml` (manual, only when the variable `CLOUDRUN_ENABLED` is `true`), kept as a migration path and **disabled by default**.
- `docs/runbook.md`: what to do when something breaks, and the pre-demo checklist. Keep it current when operations change.
- `.github/workflows/`: `pr.yml`, `main.yml`, `release.yml`, `nightly.yml`, `st-check.yml`.

## Commands

Fill this in as the commands become real. Keep it accurate.

```bash
cp .env.example .env                 # first time: fill APP_KEY and POSTGRES_PASSWORD
docker compose up -d --wait          # local stack: postgres :5432, api :8080, web :3000
docker compose exec api php artisan test        # Pest (unit + feature) on Postgres evcs_test
docker compose exec api ./vendor/bin/pint --test
docker compose exec api ./vendor/bin/phpstan analyse
docker compose exec api composer install        # after composer.json changes (vendor is a volume)
docker compose exec api php artisan evcs:import storage/app/private/imports/EVCS_Full_Data_Export.xlsx   # imports and makes it live in one step
docker compose exec api php tests/Fixtures/make-evcs-fixture.php   # regenerate the test fixture workbook
docker compose exec api php artisan evcs:restore-original-rows --all   # read rows an admin corrected or left out again, as exported, from the kept Excel files (deploy does the live + pending import)
cd web && pnpm test                  # Vitest
cd web && pnpm lint && pnpm typecheck
cd web && pnpm test:e2e              # Playwright against the running compose stack
k6 run tests/k6/smoke.js             # from repo root, stack running
k6 run -e API_BASE_URL=https://vincent-poc-production.up.railway.app tests/k6/smoke.js   # staging
docker compose exec api php tests/Fixtures/make-load-dataset.php   # synthetic 2,600-row export for load tests (replaces data when imported)
docker compose exec api php -d memory_limit=1G tests/Fixtures/make-demo-export.php   # demo-next-export.xlsx for the upload demo (docs/demo.md); never confirm it
docker compose -f docker-compose.yml -f docker-compose.load.yml up -d --build --wait api   # api on the production image, for k6 load/spike
k6 run tests/k6/load.js && k6 run tests/k6/spike.js                 # then `docker compose up -d --wait api` to go back to dev
```

Staging is deployed by Railway's GitHub integration from `main` (root `/api`, Singapore, Supabase Session pooler in Singapore). Production env defaults live in the `production` stage of `api/Dockerfile`. Only `APP_KEY`, `DB_URL`, `CORS_ALLOWED_ORIGINS`, `ADMIN_EMAIL`, `ADMIN_PASSWORD`, `SENTRY_LARAVEL_DSN` and `OPS_INGEST_TOKEN` are set in Railway, plus `MAIL_PASSWORD` (the Resend API key) on production only, and optionally `GITHUB_ACTIONS_TOKEN` (starts load tests from the Ops page) and `AI_API_KEY` (the Ask page; `AI_MODEL`, `AI_DAILY_LIMIT`, `AI_BASE_URL` optional). Secrets stay in Railway, never editable from the admin pages (docs/implementation.md). Sentry is off wherever its DSN is empty (local, CI); the web reads `NUXT_PUBLIC_SENTRY_DSN` at build time on Cloudflare Pages. UptimeRobot polls `/health` every 30 minutes (README).
Production is a second Railway service and Supabase project, deployed from the branch `release`, which only `release.yml` moves; `release.yml` also builds the frontend and uploads it to the Cloudflare Pages project `evcs-dashboard-prod` with Wrangler (push a `v*` tag on `main`; rollback: run it with an older tag). Never push to `release` by hand. Setup is in the README. Production API: https://steadfast-creativity-production-5d1c91d0.up.railway.app, frontend: https://evcs-dashboard-prod.pages.dev.
The frontend is at https://evcs-dashboard.pages.dev. Cloudflare Pages builds it from `main` (root `web`, `pnpm generate`, output `.output/public`). It needs `NITRO_PRESET=static`, or Nuxt switches to the cloudflare-pages preset. Settings are in the README.
Test, performance and security results are on the admin-only CloudOps page `/admin/ops`: `ops-report.yml` (after each merge to `main` and each nightly run) builds a summary with `scripts/ops-summary.mjs` and posts it to `/api/ops/reports` on staging and production with the `OPS_INGEST_TOKEN` secret (same value as the Railway variable on both services; nothing is sent without it). The nightly also checks production `/health`, then asks production (`POST /api/ops/digest`) to email the daily report to `ADMIN_EMAIL`, and the weekly one on Mondays MYT (`App\Ops\OpsDigest`, sent with Resend's HTTPS API, `App\Mail\ResendApiTransport`, because Railway blocks outbound SMTP; nothing is sent without `MAIL_PASSWORD`). The public report site was retired.
The repo is `Vincent-PoC/vincent-poc`.

PHP and Composer are not installed on the host. Run every PHP command in the `api` container.
API endpoints: `GET /health` (spatie/laravel-health, 503 on failure), `GET /api/ping`, and the public stats under `GET /api/stats/{overview,states,operators,power-bands,trend,breakdown}` (`breakdown` is the Charts page's builder, `App\Stats\Breakdown`) (`App\Stats\DashboardStats`, SQL aggregations cached per import, `Cache-Control: public, max-age=300`), the Explorer under `GET /api/sites` (`?q,state,district,holder,band,sort,dir,page,per_page`), `/api/sites/filters` and `/api/sites/export` (streamed CSV, same filters; `App\Stats\SiteSearch`), and Data Quality under `GET /api/data-quality` and `/api/data-quality/issues?code=`. Ask the data: `GET /api/ask` (status) and `POST /api/ask` (`App\Ai\DataAssistant`: a chat model over an OpenAI-compatible API, Gemini by default, that may only call `get_overview` and `get_breakdown`; optional `history` of up to 6 earlier messages for a follow-up, kept by the page; per-IP throttle `ask`, daily cap in the cache, questions not stored). Every read endpoint serves the latest completed import (`App\Stats\CurrentImport`); `sites` is a view of that import's rows in `site_rows`, and writers use `site_rows`. Admin: `POST /api/admin/login` returns a Sanctum bearer token (8 h); `POST /api/admin/logout`, `GET /api/admin/me`, `POST /api/admin/me/password` (an admin other than the main admin changes their own password), `GET|POST /api/admin/imports` (upload stages the file with `LicenceImporter::stage` and returns its comparison with the live import; `mode=merge` keeps the live licences the file does not have, default `replace`), `GET /api/admin/imports/{id}`, `POST /api/admin/imports/{id}/confirm|discard`, `GET /api/admin/imports/{id}/rows`, `PATCH /api/admin/imports/{id}/rows/{row}`, `POST /api/admin/imports/{id}/rows/{row}/exclude`, `POST /api/admin/imports/{id}/rows` (correct, leave out or add rows of a pending import; `?show=all` lists every row, `?q=` finds any row), `POST /api/admin/imports/{id}/carried/apply` (`source_row`: apply an earlier fix that was not applied because the export changed the row, `CarriedFixes::applyAnyway`), `POST /api/admin/imports/edit` (a pending copy of the live import, to edit the live data), `GET /api/admin/imports/{id}/file` (the uploaded Excel, kept for the last 5 confirmed imports), `POST /api/admin/imports/rollback` (optional `to`: any kept earlier import), `GET /api/admin/ops` (CloudOps summary), `GET /api/admin/ops/digest?period=daily|weekly` and `POST /api/admin/ops/digest/send` (operations report), `GET|POST /api/admin/ops/load-test` (start `nightly.yml` with other k6 VUs through the GitHub API, `App\Ops\LoadTestRunner`), `GET /api/admin/st-check`, `POST /api/admin/st-check/run` (start `st-check.yml`, `App\Ops\StCheckRunner`) and `POST /api/admin/st-check/{id}/review` (stage what the daily check of ST's website found, `App\Import\StWebsiteCheck`) need it; import and st-check endpoints need the `imports` page, the Ops endpoints `ops` (`page:` middleware, 403 otherwise; the main admin has every page), and `GET /api/admin/audit-logs` (audit log, written by `App\Audit\Audit::record`; record every new admin action there) and `/api/admin/audit-logs/export` (CSV), `GET|POST /api/admin/users`, `PATCH /api/admin/users/{id}` (add, rename, new password, disable/enable an admin, change its `permissions` with `confirm: "CONFIRM"`) need the `audit` and `users` pages (an admin with `users` cannot change the main admin or their own account, and gives only pages they have: `User::canManage`, `User::grant`). A disabled account cannot log in and its tokens are deleted. A token unused for `SANCTUM_IDLE_TIMEOUT` minutes (default 30) is refused; the web warns at 28 minutes and logs out at 30. `st-check.yml` (daily 07:00 MYT) fetches ST's register with `web/scripts/fetch-st-export.mjs` and posts it, or why it failed, to `POST /api/ops/st-check` (compared in a rolled-back transaction, nothing changes; a failure is emailed). CI posts run summaries to `POST /api/ops/reports` and asks for the emailed report with `POST /api/ops/digest`, both with the `OPS_INGEST_TOKEN` bearer token (off while unset). The admin is (re)created on every start by `AdminSeeder` (`AUTORUN_LARAVEL_MIGRATION_SEED`), so seeders must be idempotent. The OpenAPI spec is at `/docs/api` (local only).

## Data rules (do not change without recording it in docs/implementation.md)

- Source columns are in Malay. Map them once, in the importer, to English snake_case columns. Never use Malay names past the import layer.
- Every cleaning rule is its own class under `api/app/Cleaning/Rules/`, with at least one Pest unit test. A rule writes a row to `import_issues` with a stable code: `duplicate_licence`, `exact_duplicate`, `spec_unparsed`, `kw_mismatch`, `validity_format_fixed`, `date_invalid`, `licence_prefix_fixed`, `name_alias_applied`. Three more codes record what an admin did in the import preview, not a rule: `manual_fix` (row corrected, the rules ran again), `row_excluded` (row left out, with a reason) and `row_added` (row not in the export, added with a reason; counts as a source row in the Health Score); all count as fixed (`App\Import\ImportRowEditor`). The next upload applies them again to rows whose source values are unchanged, and adds added rows again unless the new export brings their licence number (`App\Import\CarriedFixes`, result in `imports.carried_fixes`).
- KPI definitions:
  - **sites** = rows after removing exact duplicates
  - **licences** = distinct normalised licence numbers (in the `st` view: every row, user's choice 2026-12-18)
  - **units** = sum of the `AC` and `DC` columns
  - **installed MW** = sum of the `KAPASITI PEPASANGAN(kW)` column / 1000. Never use kW parsed from the spec text.
  - **power bands** come from the parsed spec text and exclude `spec_unparsed` rows
  - **trend** excludes `date_invalid` rows
  - These are the `cleaned` view, the API default. `?view=st` on the stats, `/api/sites`, its export and `POST /api/ask` counts every row of the export as ST's own report does, with the values as exported: the `exact_duplicate` rows and the rows an admin left out (`row_excluded`) count again, rows an admin corrected (`manual_fix`) count with their exported values, and rows an admin added (`row_added`) do not count (the changed rows are kept as exported in `original_site_rows` by `App\Import\OriginalRows`; user's choice 2026-12-22) (view `sites_as_reported`, `App\Stats\StatsView`, middleware `stats.view`). The web's **Totals** switch starts on `st`, labelled **Original data** under a **Data** label (user's choice, 2026-12-17; renamed 2026-12-18).
- Sabah and Sarawak are not in the data (outside ST's jurisdiction). The UI must say so rather than show them as zero.
- Every import creates an `imports` batch with per-rule counts. The Data Health Score is derived from those counts.
- Tests use a small fixture workbook in `api/tests/Fixtures/` with at least one row for every rule. Don't commit the full source Excel unless I ask.

## API rules

- Read endpoints are public, rate limited, and cached. Admin endpoints (upload, import history) sit behind `auth:sanctum`.
- Aggregations happen in SQL, not in PHP loops. Keep p95 < 500 ms under the k6 load profile.
- Every endpoint gets a Pest feature test covering status code, response shape and auth. The OpenAPI spec is generated, not hand-written.
- CORS allowlist only: the Cloudflare Pages domain and localhost.

## Constraints from hosting

- Railway gives 0.5 GB RAM and sleeps when idle. Import with chunk reading and keep memory well under the limit. No long-running workers or in-app schedulers: scheduled jobs run in GitHub Actions.
- Supabase free tier pauses after 7 days idle. The nightly workflow keeps it active.
- The frontend is static. No server routes in Nuxt.

## Security

- Never commit secrets. Keep `.env.example` with placeholder values only. Real values go in GitHub Secrets, Railway variables, or a local `.env` (gitignored).
- The main admin account (role `owner`) is created by a seeder from `ADMIN_EMAIL` / `ADMIN_PASSWORD` env vars. Other admin accounts are added on the Users page by the main admin; passwords at least 12 characters.
- Security headers (CSP, HSTS) and rate limiting are on from the start, not added at the end.

## Workflow

- One task per branch, merged through a PR with CI green. The repo is private for now, and a free org cannot protect branches on a private repo. So `main` is **not** technically protected: never push to it directly, and only the user merges, after every check is green. Branch protection and SARIF uploads are switched on when the repo goes public.
- Private repos get 2,000 Actions minutes a month. Keep workflows lean and don't add scheduled runs beyond what the proposal calls for.
- Conventional Commits (`feat:`, `fix:`, `test:`, `ci:`, `docs:`, `chore:`).
- Write or update tests in the same change as the code. A task is not done until its tests pass locally and in CI.
- When behaviour or commands change, update this file, the README, or `docs/` in the same PR.
- At the end of each task, tell me: what changed, how it was verified, what is left or unverified.
