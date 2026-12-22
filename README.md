# EVCS Licensee Dashboard

Public dashboard of Malaysia's EV Charging System (EVCS) licensees, built from the
Suruhanjaya Tenaga licence export. Scope, KPIs and cleaning rules: [docs/proposal.md](docs/proposal.md) (the original plan) and
[docs/implementation.md](docs/implementation.md) (what was built and what changed).

| Part | Stack | Deployed to |
| --- | --- | --- |
| `api/` | Laravel 13, PHP 8.4, `serversideup/php:8.4-fpm-nginx` | Railway (Docker) |
| `web/` | Nuxt 4 SPA (`ssr: false`), Nuxt UI, ECharts | Cloudflare Pages (static) |
| Database | Postgres 17 locally, Supabase Postgres in production | Supabase |
| `tests/k6/` | k6 load scripts | runs in CI |
| `infra/cloudrun/` | Terraform + manual deploy workflow for Google Cloud Run, a migration path off Railway, disabled by default ([steps](infra/cloudrun/README.md)) | - |

When something breaks, or before a demo: [docs/runbook.md](docs/runbook.md). The demo script: [docs/demo.md](docs/demo.md).

## Architecture

Two identical environments. **Staging** follows `main`; **production** follows the branch
`release`, which only `release.yml` moves when a `v*` tag is pushed. Each has its own frontend,
API and database; they share nothing but the code.

```mermaid
flowchart LR
  user([Visitor / admin<br/>browser])

  subgraph cf[Cloudflare Pages · static]
    webS[evcs-dashboard<br/>staging]
    webP[evcs-dashboard-prod<br/>production]
  end

  subgraph rw[Railway · Singapore · Docker]
    apiS[Laravel API<br/>staging]
    apiP[Laravel API<br/>production]
  end

  subgraph sb[Supabase · Singapore]
    dbS[(Postgres<br/>staging)]
    dbP[(Postgres<br/>production)]
  end

  user --> webS & webP
  webS -->|HTTPS JSON| apiS
  webP -->|HTTPS JSON| apiP
  apiS -->|SQL, Session pooler| dbS
  apiP -->|SQL, Session pooler| dbP

  uptime[UptimeRobot] -.->|/health every 30 min| apiS
  webS & webP & apiS & apiP -.-> sentry[Sentry<br/>unhandled errors]
```

How code gets there:

```mermaid
flowchart LR
  dev([Pull request]) --> pr[pr.yml<br/>lint · Pest · Vitest · Playwright<br/>Trivy · Gitleaks · k6 smoke]
  pr -->|merged by the owner| main[(main)]
  main --> mainyml[main.yml<br/>image → GHCR]
  main -->|Railway GitHub integration| apiS[API staging]
  main -->|Cloudflare Git integration| webS[Web staging]
  tag([git tag v*]) --> rel[release.yml<br/>check · promote · verify]
  rel -->|moves branch release| apiP[API production]
  rel -->|Wrangler upload| webP[Web production]
  nightly[nightly.yml<br/>k6 load · spike · scans · /health] --> ops[ops-report.yml]
  mainyml --> ops
  ops -->|POST /api/ops/reports| apiS & apiP
```

Inside the API, an upload is read in chunks, cleaned by one class per rule
(`api/app/Cleaning/Rules/`) and **staged** as a new import in `site_rows`; the admin confirms it
after seeing how it differs from the live data. Every public endpoint reads the view `sites`
(the latest confirmed import), aggregates in SQL; the statistics are cached per import and the responses for 5 minutes. The admin
signs in with a Sanctum token; CI posts its summaries with a separate `OPS_INGEST_TOKEN`.

If Railway stops being an option, the API moves to Google Cloud Run with the Terraform and
workflow in [`infra/cloudrun/`](infra/cloudrun/README.md); the database and the frontends stay
where they are.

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

## Import the licence data

The source is the ST Looker Studio export (`.xlsx`, Malay column names). It is not in the repo:
put it in `api/storage/app/private/imports/`, which is gitignored and mounted into the container.

```bash
docker compose exec api php artisan evcs:import storage/app/private/imports/EVCS_Full_Data_Export.xlsx
```

Each run reads the file in chunks (about 50 MB peak memory for 2,531 rows) and applies the
cleaning rules in `api/app/Cleaning/Rules/`. It records an `imports` batch with per-rule row
counts and a Data Health Score, keeps every finding in `import_issues`, and makes the new data
live. If the file is invalid (a column is missing, for example), the import is rolled back, the
batch is marked `failed` and the current data stays.

From the browser (Data management page) an upload is checked first: the file is staged (`pending`),
compared with the live data (headline numbers, units per state, licences added, removed and
changed, and warnings when it looks wrong), and only replaces the data once the admin confirms
it. Once there is live data the admin chooses how the file is used: **Merge into the live data**
(the default: licences in the file are added or replace the live entries of the same licence
number, live licences the file does not have are kept, with their fixes) or **Replace the live
data** (the file is the whole register; licences it does not have are removed). A file identical to the live import is refused. The last 5 confirmed imports are kept, with
their original Excel file (stored in the database, `import_files`): the admin can download each
file again and roll back to any of them. Each import's rows are in `site_rows`; `sites` is a view of the live
import (the latest `completed` one), so every read query sees only the live data. A column added
to `site_rows` must be added to that view too.

Tests use `api/tests/Fixtures/evcs-fixture.xlsx`, a 16-row sample with a row for every rule,
generated by `tests/Fixtures/make-evcs-fixture.php`.

## API

Public, read-only, rate limited. Responses are `{ "data": ..., "meta": { "import_id", "imported_at",
"states_not_covered" } }`, cached per import on the server and for 5 minutes in browsers.
Before the first import they return zeros and empty lists.

Every stats endpoint, `GET /api/sites`, `/api/sites/export` and `POST /api/ask` take `view`: `cleaned` (default) leaves out the rows that repeat another apart from BIL.; `st` counts every row of the export, as the Energy Commission's own report does, so the totals equal that report's; there `licences` counts rows too (each row is a licence entry), while `cleaned` counts distinct licence numbers. `meta.view` says which was used; anything else is a 422. The web's **Totals** switch (under the nav on Overview, Sites, Map, Charts, State and Ask) starts on **Original data** (`st`) and remembers the visitor's choice; `?view=cleaned` in a link opens on Cleaned.

| Endpoint | Returns |
| --- | --- |
| `GET /api/stats/overview` | sites, licences, units (AC/DC), DC share, charging bays (AC/DC), installed MW, holders, states |
| `GET /api/stats/states` | the same totals per state, largest first |
| `GET /api/stats/operators?by=units\|kw&limit=10` | top licence holders (units with AC/DC) plus "others" |
| `GET /api/stats/power-bands` | units in 8 power bands, plus units of rows whose spec could not be parsed |
| `GET /api/stats/trend` | new licences per month by validity start date |
| `GET /api/stats/breakdown?by=&measure=&state=&band=&limit=` | chart builder: `measure` (`units`, `units_ac`, `units_dc`, `bays`, `bays_ac`, `bays_dc`, `installed_mw`, `sites`, `licences`) grouped `by` `state`, `district`, `holder`, `band` or `month`, optionally for one state and/or sites with a charger in one band. District and holder: the top `limit` (3–30, default 15) and the rest in `other`. Bands allow unit measures only (422 otherwise) and leave out `spec_unparsed` rows; months leave out rows without a valid start date and fill empty months |
| `GET /api/sites?q=&state=&district=&holder=&band=&sort=&dir=&page=&per_page=` | Explorer: sites with their cleaning flags, paginated (25 per page, max 100). `q` matches every word in licence no., holder, address or district |
| `GET /api/sites/filters` | filter options: states, districts per state, holders with site counts, power bands |
| `GET /api/sites/export?…` | the same filters as a CSV download (UTF-8 with BOM, flags joined by `;`, formula cells prefixed with `'`) |
| `GET /api/data-quality` | Data Health Score and the rows each cleaning rule touched |
| `GET /api/data-quality/issues?code=&page=&per_page=` | issues of the latest import with the site they belong to |
| `GET /api/ask` | Ask the data: `enabled` (`AI_API_KEY` is set), `model`, `daily_limit`, `used_today`, `remaining_today`; not cached |
| `POST /api/ask` `{question, history?}` (3–300 characters; `history`: the conversation so far for a follow-up, at most 6 `{role: user\|assistant, content}` messages of up to 1,000 characters, oldest first) | an AI answer from the dashboard's own figures: `answer` (plain text), `generated: true`, `model`, `cached`, and `queries`, the tool calls it made (`get_overview`, or `get_breakdown` with the breakdown's arguments) with their results. 5 questions a minute per IP; 429 with `reason` `limit` (today's `AI_DAILY_LIMIT` model requests used up) or `busy` (the provider's rate limit), 503 with `off` (no key) or `unavailable`. Questions are not stored |

### Admin

The main admin account (role `owner`) is created or updated on every API start by `AdminSeeder`
from `ADMIN_EMAIL` and `ADMIN_PASSWORD` (set them in `.env` locally, in Railway variables on
staging and production). Without them there is no admin. The main admin adds other admin
accounts on the **Users** page (initial password of at least 12 characters, handed over by the
main admin), chooses which admin pages each can open (**Data management**, **Ops**, **Audit log**,
**Users**; a new admin gets Data management unless chosen otherwise), sets new passwords and disables or
enables them. Changing an admin's pages only saves after typing `CONFIRM`. The API enforces the
pages (403 otherwise). The main admin always has every page, and no one can change its account
or pages; an admin given **Users** can manage the other admins but not their own account, and
can only give or take away pages they have. Disabling an account or setting a new password signs it out
everywhere; a disabled account cannot log in. Login returns a Sanctum bearer token, valid for 8 hours
(`SANCTUM_EXPIRATION`, minutes); send it as `Authorization: Bearer <token>`. A token not used for
30 minutes (`SANCTUM_IDLE_TIMEOUT`, minutes; 0 turns it off) is refused: the web warns after 28
minutes without activity and logs out at 30.

| Endpoint | Returns |
| --- | --- |
| `POST /api/admin/login` `{email, password}` | `{ token, expires_at, user }`; 422 on wrong credentials, 5 tries a minute |
| `POST /api/admin/logout` | 204, revokes the token |
| `GET /api/admin/me` | the signed-in admin (to check a stored token) |
| `POST /api/admin/me/password` | an admin (not the main admin) changes their own password with `current_password`, `password`, `password_confirmation` (12+ characters); their other sessions are signed out; 5 tries per 10 minutes |
| `POST /api/admin/imports` (multipart `file`, `.xlsx` or `.csv` (delimiter detected, UTF-8), max 20 MB; the content has to match the extension) | 201 with the staged (`pending`) batch and its `comparison` with the live import; reads and checks the file within the request (~6 s for the full export); nothing public changes yet. 422 for a wrong file or one identical to the live import, 409 while another import action runs |
| `GET /api/admin/imports` | the last 50 imports, newest first, failed ones included; `meta`: `live_id`, `pending_id`, `roll_back_to_id` |
| `GET /api/admin/imports/{id}` | one import with its `comparison` |
| `POST /api/admin/imports/{id}/confirm` | makes a pending import live (keeps the one it replaces); 409 unless pending |
| `POST /api/admin/imports/{id}/discard` | drops a pending import; 409 unless pending |
| `POST /api/admin/imports/rollback` | makes an earlier import live again: `to` (any of the kept imports in `meta.roll_back_ids` of the history), or the previous one without it; later imports are marked rolled back; 409 when there is none, `to` is not kept, or an import is pending |
| `GET /api/admin/imports/{id}/file` | the uploaded Excel of one of the last 5 confirmed imports (or a pending one); 404 when no longer kept; recorded in the audit log |
| `POST /api/admin/imports/edit` | edits the live data: copies the live import's rows, corrections, left-out and added rows to a new pending import (`edit_of`), to change and confirm like an upload; 409 when there is no live import |
| `GET /api/admin/imports/{id}/rows?code=&q=&page=` | rows of an import with issues (default: still flagged), or with `q` any row whose licence number or holder contains it; each with all its issues and the source values that can be corrected; `meta.editable` is true for a pending import |
| `PATCH /api/admin/imports/{id}/rows/{row}` | corrects source values of a row of a pending import (`licence_no`, `holder_name`, `address`, `state`, `district`, `charger_spec`, `units_ac`, `units_dc`, `capacity_kw`, `validity`); the cleaning rules run again and the import is recounted (`data.import`); 409 unless pending, 404 for a row not in the import |
| `POST /api/admin/imports/{id}/rows/{row}/exclude` | leaves a row of a pending import out, with a `reason`; recounted the same way (a row an admin added is removed) |
| `POST /api/admin/imports/{id}/rows` | adds a row that is not in the export to a pending import: every source value above plus a `reason`; cleaned like the others and marked `row_added`; 409 unless pending |
| `GET /api/admin/audit-logs?action=&page=&per_page=` | main admin only: the audit log, newest first: log-ins (failed ones too), log-outs and every import action, with who, what, when, IP and browser; `meta.actions` lists the action codes |
| `GET /api/admin/audit-logs/export?action=` | main admin only: the whole log (same filter) as CSV, details as JSON; the download is recorded as `audit.exported` |
| `GET /api/admin/ops` | CloudOps: the latest `main` and nightly CI reports, and the last 30 nightly k6 results (`trend`, oldest first) |
| `GET /api/admin/ops/digest?period=daily\|weekly` | the operations report for the last 24 hours or 7 days: what needs attention, CI runs, tests, k6, every scan and health check, imports and admin log-ins, the same report as Markdown, and `mail_configured` |
| `GET /api/admin/users` | main admin only: the admin accounts (name, email, `role` owner/admin, `disabled_at`) |
| `POST /api/admin/users` | main admin only: add an admin (`name`, `email`, `password` ≥ 12 characters, optional `permissions`: any of `imports`, `audit`, `ops`; default `imports`, `audit`) |
| `PATCH /api/admin/users/{id}` | main admin only: `name`, a new `password`, `disabled` true/false, or `permissions` (needs `"confirm": "CONFIRM"`); not for the main admin's own account (422) |
| `POST /api/admin/ops/digest/send` | emails that report to `ADMIN_EMAIL` now (body `{"period": "daily"}`); 503 while email is not set up; 5 per 10 minutes |
| `GET /api/admin/ops/load-test` | whether load tests can be started here (`configured`: `GITHUB_ACTIONS_TOKEN` is set), the VU limits (10–200) and nightly defaults, and the latest 5 nightly runs on GitHub Actions |
| `GET /api/admin/st-check` | the daily check of ST's website: `latest` check (`status` changed / unchanged / failed, licence counts, `error`, `run_url`), `reviewable` (the latest check with changes whose data is not live yet) and `can_run` |
| `POST /api/admin/st-check/run` | "Check ST now": starts `st-check.yml` on `main`; 202, 409 while a check runs, 503 without `GITHUB_ACTIONS_TOKEN`; recorded as `import.st_check_started`; at most 3 per 10 minutes |
| `POST /api/admin/st-check/{id}/review` | stages that check's data like an upload that replaces the live data, for review and confirmation; 409 when it has nothing to review or an import action runs |
| `POST /api/admin/ops/load-test` | starts `nightly.yml` on `main` now with `load_vus` and `spike_vus` (10–200 each); 202, 409 while a nightly run is queued or running, 503 when the token is not set or GitHub refuses; recorded as `ops.load_test_started`; at most 3 per 10 minutes |

Without a valid token these return 401. The uploaded file itself is not kept.

CI reports to the CloudOps dashboard with `POST /api/ops/reports` (JSON run summary, see `App\Http\Requests\OpsReportRequest`), authenticated by the bearer token in `OPS_INGEST_TOKEN`, not by an admin session: 201 for a new run, 200 when the same run reports again, 401 for a wrong token, 503 while `OPS_INGEST_TOKEN` is unset (local and CI). Reports older than 90 days are pruned. After a scheduled nightly, CI also calls `POST /api/ops/digest` (`{"period": "daily"}` or `"weekly"`, same token) on production, which emails the report to the admin; it answers `sent: false` while email is not set up.

The full OpenAPI spec is generated by Scramble at <http://localhost:8080/docs/api> (local only).

## Frontend

A static Nuxt SPA (`web/`) that reads the public API.

| Page | Shows |
| --- | --- |
| `/` Overview | key figures (incl. charging bays); key findings (five sentences worked out from the data, each with a link); market concentration (top 5 licence holders' share of units); units per state (AC/DC), top 10 licence holders (AC/DC), units per power band, new licences per month |
| `/explorer` Sites (was Explorer) | every site: search, filters (state, district, holder, power band), server-side sort and paging, cleaning flags per row, row details, CSV export of the filtered rows |
| `/map` Map | Peninsular Malaysia coloured by units, AC units, DC units, bays, capacity or sites per state (one colour per metric), zoomable with a Reset view, with a ranked list; a click on a state (or its name) opens the Sites page filtered to it; below it, why Sabah and Sarawak are not in the data and who licenses chargers there |
| `/data-quality` Data Quality | Data Health Score, rows read and imported, rows per cleaning rule (still flagged / fixed during import), and the issue records, filterable by rule (`?code=`), each linked to its site on the Sites page; a table reconciles the units with the Energy Commission's own report (the exact duplicates it counts twice) |
| `/charts` Charts | the chart builder: pick a measure, a grouping, optionally a state, a power band and how many groups to show; a chart type (bars, columns, line, cumulative line, share of total; types that do not suit the data are disabled with the reason), table view, expand, CSV download and PNG download. The choices are in the URL (`?by=holder&measure=sites&limit=10&chart=share`), so a chart can be shared as a link |
| `/ask` Ask | ask about the data in plain language (English or Malay), or pick an example; an AI looks up the figures through the same statistics as the Charts page and answers in a few sentences, marked **AI generated**, with the figures it used as tables and an **Open in Charts** link for each. Follow-up questions build a conversation (the last 3 questions and answers go with each one, kept in the page only); **New conversation** clears it. Says so when the AI is not switched on |
| `/state?name=PERAK&compare=JOHOR` State | one state or federal territory: its key figures against the country, a few sentences worked out from the data (share and rank, DC share, licence holders, largest district, growth, units per site), and its holders, districts, power bands and new licences; **vs** picks a second state for a side-by-side table (with Malaysia), the power mix as shares and growth in sites licensed so far. Clicking a state on the Map, its ranking or its table opens it; the choices are in the URL |
| `/about` About | where the data comes from and when it was last updated, what each figure counts, the cleaning rules in plain words, why Sabah and Sarawak are not covered, and common questions (it is not an official Energy Commission site, it is not live, how to reuse the data). The footer links to it from every page |
| `/admin` Data management (**Log in** button in the header, and the log-in page while logged out; once logged in, the admin pages the account may open follow the public pages in the main nav, after a divider, and an avatar menu in place of Log in holds who is logged in, **Change password** for admins other than the main admin, and **Log out**) | log in with the seeded admin account, upload an `.xlsx` or `.csv` export, review how it compares with the live data; the review lists every licence (filter by issue, corrected, left out or added), and you can correct or leave out a licence (the cleaning rules run again; recorded as `manual_fix` / `row_excluded` and in the audit log; the next upload applies them again to rows whose source values have not changed and lists what it applied and what it could not, as `carried_fixes`; a correction or left-out licence it could not apply, because the Energy Commission changed the row, has a button to apply it anyway); **Update the live data** (button **Start an update**) opens a copy of the live import in the same review, to find any licence by number or holder and correct it, leave it out, or add a licence (chargers entered as kW, AC/DC and units; the AC and DC units and capacity are filled in from them); the next upload adds added rows again until the export has their licence number, then import or discard it; import history with the live import marked, and roll back to the previous import. The token is kept in `sessionStorage` and is gone when the tab closes |
| `/admin/users` Users (main admin, and admins given Users) | the admin accounts and the pages each can open; add an admin, change their pages (type `CONFIRM` to save), set a new password, disable or enable. Other admins see only their pages in the nav |
| `/admin/audit` Audit log (main admin, and admins given Audit log) | who logged in (or failed to), logged out, uploaded, confirmed, discarded or rolled back an import, corrected or left out a row, and every emailed operations report, when and from which IP; filter by action, and **Download CSV** for the filtered log. Entries cannot be changed and are kept for a year |
| `/admin/ops` Ops (main admin, and admins given Ops; **Ops** in the nav) | the CloudOps status page: test counts, API coverage, k6 p95 and error rates, Trivy / composer audit / Gitleaks, staging and production `/health`, as CI last reported them, and the nightly k6 p95 trend against the 500 ms target; below them the daily / weekly operations report, as a Markdown or PDF download (the browser's Save as PDF, on a print layout of the report alone) or an email to the admin; **Run a load test**; and whether **Ask the data** is on, with today's AI requests. Empty until `OPS_INGEST_TOKEN` is set (see CloudOps below) |

Every chart has a **Table** view with the same numbers, an expand button and a download button, in the card and in the expanded dialog: **PNG** in the chart view (the image carries the title, description, source and data date, in the current light or dark mode) and **CSV** in the table view (UTF-8 with BOM, plain numbers, opens in Excel). Chart colours (AC blue, DC orange) come from
`web/app/utils/chartTheme.ts`; they were checked for colour-blind separation in light and dark mode.
The footer gives the data source, the import date, and the Sabah / Sarawak note. Before the first
import the page says there is no data yet.
While the JavaScript loads, a loading screen shows the logo; when an API read takes longer than
3 seconds (Railway waking from idle), a "The server is waking up" notice appears under the header
until every pending read has answered.

The Sites page keeps its filters in the URL (`/explorer?state=SELANGOR&band=dc_over_180&sort=units&dir=desc`),
so a view can be shared, and the Map links into it.

The state outlines (`web/public/maps/peninsular-malaysia.json`, 21 KB) come from Natural Earth's
1:10m admin-1 boundaries (public domain), simplified by `web/scripts/make-malaysia-map.py`.
The source lists Kuala Lumpur and Putrajaya together as WILAYAH PERSEKUTUAN; the importer splits
them by district (`App\Import\StateName`), and the map draws them separately. To rebuild:
download `ne_10m_admin_1_states_provinces.geojson` from the natural-earth-vector repo and run
`python web/scripts/make-malaysia-map.py <that file>`.

The E2E tests need data: run the import (above) on a fresh stack. CI imports the test fixture.
The Admin E2E test signs in with `E2E_ADMIN_EMAIL` / `E2E_ADMIN_PASSWORD` and is skipped when they
are not set. CI writes a random `ADMIN_PASSWORD` into the stack's `.env` for every run and passes it on.
The test uploads the fixture, so the stack holds the fixture data afterwards.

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

### Load and spike tests

`nightly.yml` runs these on the runner; locally (they replace the site data, so re-import afterwards):

```bash
docker compose exec api php tests/Fixtures/make-load-dataset.php       # synthetic 2,600-row export
docker compose exec api php artisan evcs:import storage/app/private/imports/load-dataset.xlsx
docker compose -f docker-compose.yml -f docker-compose.load.yml up -d --build --wait api   # production image
k6 run tests/k6/load.js     # 200 VUs: p95 < 500 ms (all, stats, Explorer), errors < 1 %
k6 run tests/k6/spike.js    # 20 -> 300 VUs in 10 s: errors < 1 %, p95 < 2 s in the spike, < 500 ms after it
docker compose up -d --wait api                                         # back to the dev image
```

Each virtual user views a dashboard page (the API calls it makes, in parallel) and pauses 1–3 s:
45 % Overview, 35 % Explorer (random search, state, band, sort and page), 10 % Map, 10 % Data Quality.
`nightly.yml` runs them at 80 VUs (load) and 120 VUs (spike) with `-e LOAD_VUS` / `-e SPIKE_VUS`: the
runner of a private repo has 2 vCPUs shared by k6, the API and Postgres, and tops out at about 143 req/s,
while 200 VUs need about 240. The full 200 / 300-VU runs are done locally (results in
`docs/implementation.md`). `docker-compose.load.yml` runs the production image and lifts the rate limit, since all virtual
users share one IP. Summaries go to `reports/k6-{load,spike}-summary.{txt,json}`.

API tests run against the `evcs_test` Postgres database, which the postgres container creates on first start.

## CI/CD

| Workflow | Trigger | What it does |
| --- | --- | --- |
| `pr.yml` | pull request | Pint, Larastan, `composer audit`; Pest on Postgres (coverage ≥ 75 %); ESLint, `vue-tsc`, Vitest; production image + Trivy; compose stack + Playwright + k6 smoke; Gitleaks |
| `main.yml` | push to `main` | Build production image → GHCR (`sha-<commit>`, `main`); send the merged PR's test results to the Ops page |
| Railway | push to `main`, after CI | Builds `api/Dockerfile` and deploys staging |
| `staging-smoke.yml` | Railway deployment succeeds | k6 smoke on staging |
| `nightly.yml` | daily 02:00 MYT, manual, PRs that change the load setup | k6 load + spike on the production image; Trivy, `composer audit`, Gitleaks (full history); staging and production `/health` (keeps both Supabase projects active) + k6 smoke on staging; then send the results to the Ops page |
| `st-check.yml` | daily 07:00 MYT, "Check ST now" on Data management, PRs that change it | Fetch the licence register from ST's Looker Studio report (`web/scripts/fetch-st-export.mjs`) and post it to `/api/ops/st-check` on staging and production, which compare it with the live data without changing it; a failed fetch is posted too and emailed to the admin |
| `ops-report.yml` | called by `main.yml` and `nightly.yml`; PRs that change it | Build the run summary from its artifacts (`scripts/ops-summary.mjs`) and post it to `/api/ops/reports` on staging and production |
| `release.yml` | push of a `v*` tag; manual with a tag (rollback) | Check the tag is on `main` and its PR passed → environment `production` → move branch `release` to the tag → wait for production `/api/ping` to report the commit, check `/health` and the frontend, k6 smoke |
| `cloudrun-deploy.yml` | manual, only when the variable `CLOUDRUN_ENABLED` is `true` | Migration path: copy a tag's GHCR image to Artifact Registry and deploy it to Cloud Run ([infra/cloudrun](infra/cloudrun/README.md)) |
| Dependabot | weekly | composer, npm, GitHub Actions, Docker base image |

### Production

Production is a separate copy of staging. The API is deployed by Railway from the branch
`release`, which only `release.yml` moves; the frontend is built by `release.yml` and
uploaded to the Cloudflare Pages project `evcs-dashboard-prod` with Wrangler (Cloudflare
allows one Git-connected Pages project per repo, and staging uses it). To release, tag a
commit of `main`:

```bash
git checkout main && git pull
git tag v1.0.0 && git push origin v1.0.0
```

Tag the merge commit of a PR whose CI passed: `release.yml` refuses a commit whose PR
had a failing `pr.yml` run. Tags are never reused; if a release fails, fix it and tag the
next version.

To roll back, run **Actions → Release → Run workflow** with an older tag.
While the repo is private the GitHub plan has no required reviewers, so pushing the tag
is the approval. Once it is public, add yourself as a required reviewer of the
`production` environment (Settings → Environments) and the deploy waits for you.

One-time setup:

1. **Supabase**: a second project in Singapore. Copy its Session pooler URI, as for staging.
2. **Railway**: a new service in the same project, from the same repo, root directory
   `/api`, branch **`release`**, Wait for CI **off** (there is no CI on `release`; the tag
   was checked already), region Singapore, public domain on port 8080, healthcheck `/health`.
   Variables: a new `APP_KEY`, the production `DB_URL`, `CORS_ALLOWED_ORIGINS` (the
   production Pages domain), `ADMIN_EMAIL`, `ADMIN_PASSWORD`, `SENTRY_LARAVEL_DSN`, and
   `SENTRY_ENVIRONMENT=production`.
3. **Cloudflare Pages**: nothing to create. The first release creates `evcs-dashboard-prod`
   (https://evcs-dashboard-prod.pages.dev) with the `CLOUDFLARE_*` secrets (see CloudOps below).
4. **GitHub**: repository variables (Settings → Secrets and variables → Actions → Variables)
   `PRODUCTION_API_URL` (the Railway domain), `PRODUCTION_WEB_URL`
   (`https://evcs-dashboard-prod.pages.dev`), both without a trailing slash, and
   `PRODUCTION_WEB_SENTRY_DSN` (the `evcs-web` DSN; it ends up in the browser anyway).
   Then set the Railway `CORS_ALLOWED_ORIGINS` to `https://evcs-dashboard-prod.pages.dev`.
5. After the first release, log in on production and upload the Excel on the Data management page.

`/api/ping` returns `commit`, the git commit of the running deploy (Railway sets
`RAILWAY_GIT_COMMIT_SHA`); `release.yml` waits for it to match the tag.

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
  and `http://localhost:3000`), `ADMIN_EMAIL`, `ADMIN_PASSWORD`, `SENTRY_LARAVEL_DSN`. Every other production default is set in the Dockerfile.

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
| Variables | `NODE_VERSION=22.23.5`, `PNPM_VERSION=12.26.0`, `NITRO_PRESET=static`, `NUXT_PUBLIC_API_BASE=https://vincent-poc-production.up.railway.app`, `NUXT_PUBLIC_SENTRY_DSN` |

`NITRO_PRESET=static` is required. Without it Nuxt detects Cloudflare Pages, switches to
the `cloudflare-pages` preset, writes to `dist/` and adds a server worker. The site must
stay static. Set it in both the Production and Preview environments, and enter the value
without a trailing newline: a value of `static` plus a newline fails with "Nitro entry is missing".

The API's `CORS_ALLOWED_ORIGINS` on Railway must include `https://evcs-dashboard.pages.dev`.
Per-deployment URLs (`<hash>.evcs-dashboard.pages.dev`) are not on the allowlist.

### Monitoring (Sentry + UptimeRobot)

**Sentry** (sentry.io, US region, free plan, error monitoring only). Two projects:

| Project | Platform | DSN goes in |
| --- | --- | --- |
| `evcs-api` | Laravel | Railway variable `SENTRY_LARAVEL_DSN` |
| `evcs-web` | Nuxt / Vue | Cloudflare Pages variable `NUXT_PUBLIC_SENTRY_DSN` (Production; it is read at build time, so redeploy after setting it) |

The DSN is in each project's Settings → Client Keys (DSN). With no DSN, nothing is
sent and the browser SDK is not even downloaded, so local runs and CI stay silent.
Only unhandled errors are reported: no tracing, no profiling, no personal data.
Laravel's usual non-errors (404, 401, 422, 429) are not reported. The API's environment
is `staging` (`SENTRY_ENVIRONMENT` in the Dockerfile), the web's too
(`NUXT_PUBLIC_SENTRY_ENVIRONMENT`).

**UptimeRobot** (free plan), one HTTP(s) monitor per environment:

| Setting | Staging | Production |
| --- | --- | --- |
| URL | `https://vincent-poc-production.up.railway.app/health` | `https://steadfast-creativity-production-5d1c91d0.up.railway.app/health` |
| Interval | 30 minutes | 30 minutes |
| Alert contact | the admin's email | the admin's email |

`/health` returns 503 when the database or disk check fails. A shorter interval would
keep Railway from ever sleeping and use more of its credit.

### CloudOps page and CI secrets

Test, performance and security results are on the admin-only page `/admin/ops`
(the public report site `evcs-dashboard-reports` was retired on 2026-12-11).
`ops-report.yml` runs after every merge to `main` (the `pr.yml` results of the merged PR)
and every nightly run (load, spike, scans, health), builds a JSON summary with
`scripts/ops-summary.mjs` and posts it to `POST /api/ops/reports` on staging and on
production. Full Playwright reports and raw scan output stay as GitHub Actions artifacts.

Secrets (Settings → Secrets and variables → Actions):

| Secret | Value |
| --- | --- |
| `OPS_INGEST_TOKEN` | A random token, e.g. `openssl rand -hex 32`. Set the **same value** as the Railway variable `OPS_INGEST_TOKEN` on the staging and the production service. Without it nothing is sent and the Ops page stays empty |
| `CLOUDFLARE_API_TOKEN` | For `release.yml` (production frontend). Cloudflare → My Profile → API Tokens → Create token → Custom token, permission **Account · Cloudflare Pages · Edit** |
| `CLOUDFLARE_ACCOUNT_ID` | The Account ID on the Cloudflare dashboard (Workers & Pages overview, right-hand side) |

**Load tests from the Ops page** (optional). Create a fine-grained token on GitHub (Settings → Developer
settings → Fine-grained tokens): resource owner `Vincent-PoC`, only the `vincent-poc` repository, permission
**Actions: Read and write** (nothing else). Set it as the Railway variable `GITHUB_ACTIONS_TOKEN` on the services
whose Ops page should have the **Run load test** button. The button starts `nightly.yml` with the chosen VUs; the
run's results reach the Ops page like any nightly's, and it does not email the daily report.

**Ask the data (AI)** (optional). In Google AI Studio (aistudio.google.com) → **Get API key** → create a key
(free tier). Set it as the Railway variable `AI_API_KEY` on each service whose Ask page should answer; paste it
only there, never in a commit or chat. Optional: `AI_MODEL` (default `gemini-3.5-flash-lite`), `AI_DAILY_LIMIT`
(model requests a day for all visitors together, default 200; keep it below the model's requests-per-day limit
shown in AI Studio, as each question uses up to 3), and `AI_BASE_URL` for another OpenAI-compatible provider.
The Ops page shows whether it is on and today's count. Locally, put a key in `.env` as `AI_API_KEY` and run `docker compose up -d api` (the Ask E2E test expects it off, so leave it empty when running E2E). On Gemini's free tier Google may use the questions to
improve its products, so the Ask page asks visitors not to type personal information.

#### Daily and weekly report by email (Resend)

After each scheduled nightly, `ops-report.yml` asks production to email the daily report to
`ADMIN_EMAIL`, and on Mondays (Malaysia time) the weekly one too. The admin can also send either
from the Ops page. Mail goes through Resend's HTTPS API (`App\Mail\ResendApiTransport`, mailer
`resend_api`): Railway blocks outbound SMTP below its Pro plan, so SMTP sends only timed out. The
other settings (`MAIL_MAILER=resend_api`, from `onboarding@resend.dev`) are in the production stage
of `api/Dockerfile`.

1. Sign up at <https://resend.com> **with the same email as `ADMIN_EMAIL`**. Without a domain of
   your own, Resend only delivers to the address the account was opened with.
2. Resend → API Keys → Create API key, permission **Sending access**.
3. Railway → the **production** service → Variables → `MAIL_PASSWORD` = that key. Paste it there
   only, never in a chat or a commit. Railway redeploys.
4. Log in on the production site → Ops → **Email this report**. The email should arrive within a
   minute (check spam the first time). Staging has no `MAIL_PASSWORD`, so its button stays off.

To build a summary locally from downloaded artifacts:

```bash
gh run download <pr-run-id> -D in; gh run view <pr-run-id> --json databaseId,url,headSha,createdAt,conclusion,jobs > in/run.json
node scripts/ops-summary.mjs main in <run-id> <run-url> <commit>    # or: nightly <dir>
```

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
