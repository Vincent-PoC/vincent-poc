# Runbook

What to do when something goes wrong with the EVCS Licensee Dashboard, and what to check before a
demo. Setup and normal deploys are in the [README](../README.md); the decisions behind them are in
[implementation.md](implementation.md).

## Where to look

| What | Where |
| --- | --- |
| Production frontend / API | https://evcs-dashboard-prod.pages.dev · https://steadfast-creativity-production-5d1c91d0.up.railway.app |
| Staging frontend / API | https://evcs-dashboard.pages.dev · https://vincent-poc-production.up.railway.app |
| Is the API up, and can it reach the database? | `<api>/health`: 200 with `"status":"ok"` per check, 503 when one fails; `<api>/api/ping` answers without the database and gives the deployed commit |
| Test, load and security results | **Ops** page (log in, then Ops in the nav): last merge, last nightly, k6 trend |
| Who did what in the admin | **Audit log** page: logins, failed logins, uploads, confirms, discards, rollbacks |
| Errors | Sentry projects `evcs-api` and `evcs-web` (environment `staging` or `production`) |
| Uptime alerts | UptimeRobot (email to the admin), `/health` every 30 minutes, on staging and production |
| Deploy and runtime logs | Railway → service → Deployments (build and deploy logs) and Observability (runtime logs) |
| Database | Supabase → project → Table editor / Logs; staging and production are separate projects |
| CI runs | GitHub → Actions (`pr.yml`, `main.yml`, `release.yml`, `nightly.yml`, `ops-report.yml`) |

## Before a demo

Do this 15–30 minutes before, on production unless the demo uses staging.

1. **Wake the API.** Open `<api>/health` and wait for 200 (the first call after idle can take up
   to half a minute). Then open the frontend: the Overview should fill in without the
   "The server is waking up" notice.
2. **Check the data.** The footer says "Data as of <date>"; the Overview shows 2,513 sites and
   6,087 units for the current export; the Map has 13 states.
3. **Check the Ops page.** Log in → Ops: the last nightly is from the last night and every tile is
   ✓. The admin is logged out after 30 minutes without activity (warning at 28), so log in again
   just before showing the admin pages.
4. **Check Sentry** for new issues since the last release.
5. **Keep the Excel at hand** if the demo shows an upload: the preview, confirm and roll back
   steps leave the data as it was when you roll back.
6. **Open each page once** (Overview, Explorer, Map, Data Quality, Charts, Ask) so the browser has the
   code cached.
7. **Ask one question** on the Ask page: it answers with figures under it, and the Ops page's AI card
   shows enough requests left today (see "The Ask page does not answer" otherwise).

## The site shows an error or no data

**Symptoms:** "The data could not be loaded" on a page, "No data yet" where there was data,
UptimeRobot "down" email, `/health` 503 or no answer.

1. **Wait 30 seconds and reload.** Railway sleeps when idle; the first request wakes it. The web
   shows "The server is waking up" while it waits. If it then loads, nothing is wrong.
2. **Read `<api>/health`.**
   - `Database` failed → the database is unreachable: see
     [Supabase is paused or unreachable](#supabase-is-paused-or-unreachable).
   - `UsedDiskSpace` failed → the container disk is nearly full (file cache, temp files);
     redeploy the service in Railway, which starts it on a clean disk.
   - No answer at all → step 3.
   - "No data yet" while `/health` is fine → no completed import is live (for example the
     database was replaced). Upload the export on the Data management page.
3. **Railway → the service → Deployments.**
   - The latest deploy **failed**: open its logs. A failed migration or a missing variable
     (`APP_KEY`, `DB_URL`) stops the start. Fix the variable, or roll back the release (below).
     Railway keeps the previous deploy running when a new one fails to start, so the site
     usually keeps working meanwhile.
   - The service is **stopped** or the project shows a usage warning: the Railway credit may be
     used up. See [Railway credit runs out](#railway-credit-runs-out).
4. **Check Sentry `evcs-api`** for a new error that started with the last deploy.
5. **If the frontend loads but every request fails with a CORS error** in the browser console:
   Railway's `CORS_ALLOWED_ORIGINS` must contain the frontend's exact origin
   (`https://evcs-dashboard-prod.pages.dev` on production), comma-separated, no trailing `/`.

## Supabase is paused or unreachable

Free Supabase projects pause after 7 days without database activity. The nightly `/health` check
and UptimeRobot keep them active, so a pause means both stopped for a week.

1. Supabase → the project. A paused project shows **Restore project**: click it and wait a few
   minutes.
2. Reload `<api>/health` until `Database` is `ok`. No redeploy is needed.
3. If the project is up but the API still cannot connect: the database password or pooler
   address changed. Copy the **Session pooler** URI again (Connect → Session pooler), put the
   password in, add `?sslmode=require`, and set it as `DB_URL` in Railway. Railway redeploys.
4. Find out why the keep-alive stopped: see [The nightly did not run](#the-nightly-did-not-run).

## An import went wrong

Uploading never changes the live data by itself: the file is checked, cleaned and **staged**, and
the Data management page shows how it differs from the live data. Only **Import this file** makes it live.

| What you see | What it means | What to do |
| --- | --- | --- |
| Upload refused: missing columns / no data rows | Not the licence export, or its columns changed | Check it is the Looker Studio export. If the source renamed columns, the importer's column map (`api/app/Import/`) needs a change |
| Upload refused: same file as the live import | Nothing new to import | Nothing |
| A licence ST withdrew is still on the pages after an upload | The upload was merged (the default): live licences the file does not have are kept | Upload the full export again with **Replace the live data**, or **Leave out** the licence in the review |
| Warnings in the review (rows, units or MW down more than 10 %, more than 5 % of licences gone, a state at 0 units, health score down 5+ points) | The export may be partial or wrong | Compare with the source. **Discard** if it is wrong; **Import anyway** only if the drop is real |
| Licences with issues in the review (filter **Needs attention**) (spec unreadable, kW mismatch, invalid period, shared licence no.) | The rules flagged them | Optional: **Correct** the values as they should read, or **Leave out** with a reason. Only for this import; tell ST if the source is wrong |
| "Another import action is running" (409) | Someone else, or another tab, is importing or confirming | Wait a minute and reload the Data management page |
| The new data is live and wrong | — | Data management page → **Roll back to import #N** (the previous one), or **Roll back here** on any of the last 5 confirmed imports in the history. The rolled-back imports stay in the history |
| Visitors still see the old numbers after a confirm or rollback | The public API is cached for up to 5 minutes | Wait 5 minutes |

The Audit log records every upload, rejection, row correction, row left out, confirm, discard and rollback, with who and when.
A rollback goes back to any of the last 5 confirmed imports; each keeps its Excel file (**Excel** in the history), so an older one can also be downloaded and uploaded again.

## A release went wrong

Production moves only through `release.yml` (push a `v*` tag on a green merge commit of `main`).

- **The release is live and broken → roll back.** Actions → **Release** → Run workflow → the
  previous good tag (for example `v1.2.0`). It moves `release` back, Railway redeploys the old
  API, the old frontend is uploaded, and the same checks run. Database migrations are **not**
  undone. Reading works on the newer schema, but v1.3.0 turned `sites` into a view over
  `site_rows`: after rolling back to a version before it, do not upload an export until production
  is on v1.3.0 or later again.
- **`check` failed** ("PR CI not green" or "not on main"): the tag is on a commit whose PR checks
  were red, or not on `main`. Fix it on `main` through a PR, then tag the next version
  (`v1.3.1`). Tags are never reused.
- **`verify` timed out waiting for `/api/ping`**: Railway was still building, or the deploy
  failed. Check Railway → Deployments; when it is up, re-run the failed job.
- **`verify` k6 smoke failed on p95 with 0 % errors**: the API had just started. Re-run the failed
  job. The smoke test warms up before measuring, so this should be rare.

## The Ops page shows nothing new

The Ops page shows what CI posts to `/api/ops/reports` with the `OPS_INGEST_TOKEN`.

1. Actions → the last `main.yml` or `nightly.yml` run → job **Send the run summary**. A target
   that did not answer is only a warning there.
2. **401 from one API:** the token differs between GitHub and that Railway service. Make a new one
   (`openssl rand -hex 32`) and put the same value in GitHub Secrets and both Railway services
   (staging and production), then re-run the job.
3. **404 from production:** production runs a version from before the Ops page (before
   `v1.1.0`). Release a newer tag.
4. **No run at all:** see the next section.

## The daily report email did not arrive

After each scheduled nightly, `ops-report.yml` asks production to email the report to
`ADMIN_EMAIL` (and the weekly one on Mondays, Malaysia time).

1. Actions → the last scheduled `nightly.yml` run → job **Send the run summary** → step
   **Email the daily and weekly operations report**. `"sent":true` means production handed it to
   Resend; then look in spam, and in Resend → Emails for the delivery status.
2. **`answered 000` / `Operation timed out`:** production could not reach the mail service. Railway
   blocks outbound SMTP below its Pro plan, so mail goes through Resend's HTTPS API
   (`MAIL_MAILER=resend_api` in `api/Dockerfile`). Check that production runs `v1.8.4` or later and
   that `MAIL_MAILER` is not overridden to `smtp` in Railway.
3. **`"sent":false`:** `MAIL_PASSWORD` is not set on the production Railway service. Set it to a
   Resend API key (README, "Daily and weekly report by email").
4. **Step skipped:** the run was not scheduled or manual, or `OPS_INGEST_TOKEN` /
   `PRODUCTION_API_URL` is missing in GitHub.
5. **Resend rejects the recipient:** without a domain, Resend only sends to the email its account was
   opened with. It must be the same as `ADMIN_EMAIL`.
6. The same report is on the Ops page any time, with **Email this report** to retry.

## The ST website check failed

The admin gets an email "EVCS: the ST website check failed", and Data management shows the reason in
red. The live data is never changed by the check.

1. Press **Check ST now** on Data management, or run Actions → **ST website check** → **Run workflow**.
   A one-off failure (the report loaded slowly) usually passes the second time.
2. If it fails again with "columns" or "licence numbers" in the reason, ST changed its report. Fix
   `web/scripts/fetch-st-export.mjs` (the report URL or the column order) in a PR; the PR runs the
   fetch once to prove it. Until then, download the export and upload it by hand as before.
3. "Another import action was running" (409): an admin was importing at that moment. Check again.

## The nightly did not run

GitHub runs scheduled workflows "best effort": they start late (the 02:00 MYT nightly often starts
hours later) and are occasionally skipped. Once the repository is public, GitHub also disables the
schedule after 60 days without repository activity.

1. Actions → **Nightly** → **Run workflow** on `main` to run it now (about 16 runner minutes).
2. If Actions shows the schedule as disabled, enable the workflow again.
3. Supabase does not depend on the nightly alone: UptimeRobot's `/health` check queries the
   database every 30 minutes. Make sure both staging and production have a monitor.

## The Ask page does not answer

- **"not switched on"**: `AI_API_KEY` is not set on that Railway service. The rest of the site is unaffected.
- **"used up" (429, `limit`)**: today's `AI_DAILY_LIMIT` model requests are spent; it resets at midnight Malaysia time (and on a redeploy). Raise `AI_DAILY_LIMIT` only while it stays below the model's daily limit in AI Studio.
- **"busy" (429, `busy`)**: the provider's own rate limit. Wait a minute; if it lasts, check the quota in AI Studio, or set `AI_MODEL` to another free model.
- **"could not answer" (503, `unavailable`)**: the provider failed or refused the request; Sentry and the Railway logs have its status code and its own error message (`AI provider returned …`). Check the key in AI Studio and rotate it if needed (see Rotating secrets).
- A wrong answer: the figures under it come from the dashboard's own SQL, so check them; the answer text is the model's and is marked AI generated.

## A security scan fails

Trivy (image), `composer audit` (PHP dependencies) and Gitleaks (secrets) run on every PR and
every night.

- **Trivy or `composer audit`:** a dependency has a new advisory. Update it in its own PR
  (`docker compose exec api composer update <package>` for PHP, or merge the Dependabot PR).
  Every open PR fails the same check until that is merged, so merge the fix first.
- **Gitleaks:** a secret was committed. Treat it as leaked: change it where it is used (Railway,
  Cloudflare, GitHub, Sentry, UptimeRobot) first, then remove it from the code. Rewriting history
  does not un-leak it.

## Admin access

- **Forgot the password, or need to change it:** set `ADMIN_PASSWORD` (and `ADMIN_EMAIL` if
  needed) in the Railway service. Railway redeploys, and the seeder updates the account on start.
- **Another admin forgot the password, or left:** the main admin opens **Users** and sets a new
  password, or disables the account (it is signed out at once and cannot log in). Every change
  is in the Audit log.
- **Another admin wants a new password:** they can change it themselves: **Change password** on
  the `/admin` page, with their current password. Their other sessions are signed out.
- **An admin cannot see a page (Import or Ops):** the main admin has not given it. On **Users**, press **Pages** for that admin, tick the page, type `CONFIRM` and save; it shows on their next page load. **Users** and **Audit log** are for the main admin (`ADMIN_EMAIL`) only and cannot be given.
- **"Too many attempts":** 5 login tries a minute per email and IP. Wait a minute.
- **Logged out unexpectedly:** after 30 minutes without activity the admin is logged out (the
  login page says so; `SANCTUM_IDLE_TIMEOUT` on Railway changes it, 0 turns it off). The token
  also ends after 8 hours, and is kept per browser tab, so closing the tab ends the session. Log
  in again.
- **Rate limit on the public API (429):** 120 requests a minute per IP. A visitor will not reach
  it; a script or load test against staging or production can.

## Rotating secrets

| Secret | Where it lives | After changing it |
| --- | --- | --- |
| `APP_KEY` | Railway (each service its own) | Redeploy (automatic). Nothing stored depends on it |
| `DB_URL` / database password | Supabase, then Railway | Railway redeploys |
| `ADMIN_PASSWORD` | Railway | Railway redeploys; the seeder updates the account |
| `OPS_INGEST_TOKEN` | GitHub Secrets + both Railway services, same value | Re-run **Send the run summary** to check |
| `GITHUB_ACTIONS_TOKEN` (optional) | GitHub fine-grained token (the current one expires on 2027-01-15), then Railway (staging and production) | Railway redeploys; the Ops page's **Run a load test** card lists the latest runs when it works. Revoke the old token on GitHub |
| `AI_API_KEY` (optional) | Google AI Studio, then Railway (each service) | Railway redeploys; the Ops page's **Ask the data (AI)** card shows the model when it is on. Delete the old key in AI Studio |
| `MAIL_PASSWORD` (Resend API key) | Resend, then Railway production | Railway redeploys; press **Email this report** on the Ops page to check. Delete the old key in Resend |
| `CLOUDFLARE_API_TOKEN` | Cloudflare (Account → Cloudflare Pages → Edit), GitHub Secrets | The next release uses it |
| Sentry DSNs | Railway `SENTRY_LARAVEL_DSN`; Cloudflare Pages `NUXT_PUBLIC_SENTRY_DSN` and GitHub variable `PRODUCTION_WEB_SENTRY_DSN` | Redeploy the frontend (it is read at build time) |

Never paste a secret into a chat, an issue or a commit.

## Railway credit runs out

The free plan has $5 of usage a month; the two API services use about $1–2. Railway → Usage shows
the month's estimate.

- **Close to the limit:** fewer wake-ups help (UptimeRobot every 30 minutes, not more often).
  Staging can be paused for a while; production cannot.
- **Used up, or Railway is gone:** move the API to Google Cloud Run with the configuration kept in
  [`infra/cloudrun/`](../infra/cloudrun/README.md): Terraform for the service, a manual deploy
  workflow, and the steps to switch `PRODUCTION_API_URL`. The database and the frontend stay
  where they are.
