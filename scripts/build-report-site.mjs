#!/usr/bin/env node
// Builds the static test-report site (published to Cloudflare Pages by
// .github/workflows/publish-reports.yml) from CI artifacts. No dependencies.
//
//   node scripts/build-report-site.mjs <pr-dir> <nightly-dir> <out-dir>
//
// <pr-dir>      artifacts of a pr.yml run (api-test-reports/, web-test-reports/,
//               e2e-reports/, trivy-report/) plus run.json from `gh run view --json`
// <nightly-dir> artifacts of a nightly.yml run (k6-load-reports/,
//               security-reports/, k6-staging-smoke/) plus run.json; may be empty
// Coverage HTML is not copied: it contains the API source, and the repo is private.

import { cpSync, existsSync, mkdirSync, readFileSync, writeFileSync } from 'node:fs'
import { join } from 'node:path'

const [prDir, nightlyDir, outDir] = process.argv.slice(2)
if (!prDir || !nightlyDir || !outDir) {
  console.error('usage: build-report-site.mjs <pr-dir> <nightly-dir> <out-dir>')
  process.exit(2)
}

const read = path => (existsSync(path) ? readFileSync(path, 'utf8') : null)
const readJson = (path) => {
  const text = read(path)
  return text ? JSON.parse(text) : null
}
const esc = value => String(value ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', '\'': '&#39;' })[c])

// First <testsuites> or <testsuite> element's counts.
function junit(path) {
  const xml = read(path)
  const tag = xml?.match(/<testsuites?\b[^>]*\btests="\d+"[^>]*>/)?.[0]
  if (!tag) return null
  const attr = name => Number(tag.match(new RegExp(`\\b${name}="([\\d.]+)"`))?.[1] ?? 0)
  const failed = attr('failures') + attr('errors')
  return { tests: attr('tests'), failed, skipped: attr('skipped'), seconds: attr('time'), ok: failed === 0 }
}

// Clover project totals (the <metrics> element that carries files="").
function coverage(path) {
  const tag = read(path)?.match(/<metrics files="[^"]*"[^>]*>/)?.[0]
  if (!tag) return null
  const attr = name => Number(tag.match(new RegExp(`\\b${name}="(\\d+)"`))[1])
  return { covered: attr('coveredstatements'), total: attr('statements') }
}

// k6 --summary-export / handleSummary JSON.
function k6(path) {
  const summary = readJson(path)
  if (!summary) return null
  const m = summary.metrics
  const p95 = key => m[key]?.values?.['p(95)']
  const thresholds = Object.values(m).flatMap(metric => Object.values(metric.thresholds ?? {}))
  return {
    p95: p95('http_req_duration'),
    spikeP95: p95('http_req_duration{phase:spike}'),
    recoveryP95: p95('http_req_duration{phase:recovery}'),
    requests: m.http_reqs?.values?.count,
    rps: m.http_reqs?.values?.rate,
    errorRate: m.http_req_failed?.values?.rate,
    maxVus: m.vus_max?.values?.max ?? m.vus_max?.values?.value,
    ok: thresholds.length > 0 && thresholds.every(t => t.ok),
  }
}

function stepConclusion(run, stepPrefix) {
  for (const job of run?.jobs ?? []) {
    const step = job.steps?.find(s => s.name.startsWith(stepPrefix))
    if (step) return step.conclusion
  }
  return null
}
function jobConclusion(run, namePrefix) {
  return run?.jobs?.find(j => j.name.startsWith(namePrefix))?.conclusion ?? null
}

// Status always carries an icon and a word, never colour alone.
function badge(state) {
  const map = {
    pass: ['✓', 'Passed', 'pass'],
    fail: ['✗', 'Failed', 'fail'],
    skip: ['–', 'Not run', 'none'],
  }
  const [icon, label, cls] = map[state] ?? map.skip
  return `<span class="badge ${cls}"><span aria-hidden="true">${icon}</span> ${label}</span>`
}
const fromConclusion = c => (c === 'success' ? 'pass' : c === 'failure' || c === 'cancelled' ? 'fail' : 'skip')
const fromOk = r => (r == null ? 'skip' : r.ok ? 'pass' : 'fail')

const ms = v => (v == null ? '—' : `${Math.round(v).toLocaleString('en')} ms`)
const pct = (v, digits = 2) => (v == null ? '—' : `${(v * 100).toFixed(digits)} %`)
const int = v => (v == null ? '—' : Math.round(v).toLocaleString('en'))
const when = iso => (iso ? new Date(iso).toLocaleString('en-GB', { timeZone: 'Asia/Kuala_Lumpur', dateStyle: 'medium', timeStyle: 'short' }) + ' MYT' : '—')

mkdirSync(outDir, { recursive: true })
const copied = new Set()
function copy(from, to) {
  if (!existsSync(from)) return null
  cpSync(from, join(outDir, to), { recursive: true })
  copied.add(to)
  return to
}
const link = (href, text) => (href ? `<a href="${esc(href)}">${esc(text)}</a>` : '')

// ---- PR run (the commit on main) ----
const prRun = readJson(join(prDir, 'run.json'))
const pest = junit(join(prDir, 'api-test-reports/pest-junit.xml'))
const vitest = junit(join(prDir, 'web-test-reports/vitest-junit.xml'))
const playwright = junit(join(prDir, 'e2e-reports/web/reports/playwright-junit.xml'))
const cov = coverage(join(prDir, 'api-test-reports/coverage.xml'))
const smoke = k6(join(prDir, 'e2e-reports/reports/k6-smoke-summary.json'))
const playwrightHtml = copy(join(prDir, 'e2e-reports/web/reports/playwright'), 'playwright')
const prTrivy = copy(join(prDir, 'trivy-report/trivy.txt'), 'pr-trivy.txt')

// ---- Nightly run ----
const nRun = readJson(join(nightlyDir, 'run.json'))
const load = k6(join(nightlyDir, 'k6-load-reports/k6-load-summary.json'))
const spike = k6(join(nightlyDir, 'k6-load-reports/k6-spike-summary.json'))
const stagingSmoke = k6(join(nightlyDir, 'k6-staging-smoke/k6-smoke-summary.json'))
const loadTxt = copy(join(nightlyDir, 'k6-load-reports/k6-load-summary.txt'), 'k6-load.txt')
const spikeTxt = copy(join(nightlyDir, 'k6-load-reports/k6-spike-summary.txt'), 'k6-spike.txt')
const nTrivy = copy(join(nightlyDir, 'security-reports/trivy.txt'), 'nightly-trivy.txt')
const audit = copy(join(nightlyDir, 'security-reports/composer-audit.txt'), 'composer-audit.txt')
const gitleaks = readJson(join(nightlyDir, 'security-reports/gitleaks.json'))

const testRow = (name, r, extra = '') => `<tr><th scope="row">${name}</th><td>${badge(fromOk(r))}</td>
  <td class="num">${int(r?.tests)}</td><td class="num">${int(r?.failed)}</td><td class="num">${int(r?.skipped)}</td><td>${extra}</td></tr>`

const k6Row = (name, r, profile, target, files = '') => `<tr><th scope="row">${name}</th><td>${badge(fromOk(r))}</td>
  <td>${profile}</td><td class="num">${ms(r?.p95)}</td><td class="num">${pct(r?.errorRate)}</td>
  <td class="num">${int(r?.requests)}</td><td>${target}${files ? ` · ${files}` : ''}</td></tr>`

const scanRow = (name, conclusion, what, files = '') => `<tr><th scope="row">${name}</th><td>${badge(fromConclusion(conclusion))}</td>
  <td>${what}</td><td>${files}</td></tr>`

const coverageText = cov ? `${((cov.covered / cov.total) * 100).toFixed(1)} % of statements (${int(cov.covered)} / ${int(cov.total)})` : '—'
const spikeDetail = spike ? `During spike ${ms(spike.spikeP95)}, after ${ms(spike.recoveryP95)}` : ''
const gitleaksText = gitleaks ? `${gitleaks.length} finding${gitleaks.length === 1 ? '' : 's'} (secrets redacted)` : ''

const runLine = (label, run) => run
  ? `${label}: ${when(run.createdAt)} · commit <code>${esc(run.headSha?.slice(0, 7))}</code> · ${link(run.url, `run #${run.databaseId}`)} (GitHub sign-in needed while the repo is private)`
  : `${label}: no run yet.`

const html = `<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>EVCS Dashboard · Test reports</title>
<style>
  :root { color-scheme: light dark; --bg:#fff; --fg:#111827; --muted:#4b5563; --line:#e5e7eb; --card:#f9fafb;
    --pass:#166534; --pass-bg:#dcfce7; --fail:#991b1b; --fail-bg:#fee2e2; --none:#374151; --none-bg:#e5e7eb; --link:#1d4ed8; }
  @media (prefers-color-scheme: dark) { :root { --bg:#0b1120; --fg:#e5e7eb; --muted:#9ca3af; --line:#1f2937; --card:#111827;
    --pass:#86efac; --pass-bg:#14532d; --fail:#fca5a5; --fail-bg:#7f1d1d; --none:#d1d5db; --none-bg:#374151; --link:#93c5fd; } }
  body { margin:0; background:var(--bg); color:var(--fg); font:15px/1.5 system-ui, -apple-system, "Segoe UI", sans-serif; }
  main { max-width:1080px; margin:0 auto; padding:24px 16px 48px; }
  h1 { font-size:1.5rem; margin:0 0 4px; } h2 { font-size:1.15rem; margin:32px 0 4px; }
  p { margin:4px 0; } .muted { color:var(--muted); font-size:.875rem; }
  a { color:var(--link); }
  .table { overflow-x:auto; margin-top:8px; border:1px solid var(--line); border-radius:8px; background:var(--card); }
  table { border-collapse:collapse; width:100%; font-size:.875rem; }
  th, td { padding:8px 12px; border-bottom:1px solid var(--line); text-align:left; vertical-align:top; }
  tr:last-child th, tr:last-child td { border-bottom:0; }
  thead th { color:var(--muted); font-weight:600; white-space:nowrap; }
  tbody th { font-weight:600; white-space:nowrap; }
  .num { text-align:right; font-variant-numeric:tabular-nums; white-space:nowrap; }
  .badge { display:inline-block; padding:1px 8px; border-radius:999px; font-weight:600; white-space:nowrap; }
  .pass { color:var(--pass); background:var(--pass-bg); } .fail { color:var(--fail); background:var(--fail-bg); }
  .none { color:var(--none); background:var(--none-bg); }
  code { font-size:.85em; }
</style>
</head>
<body>
<main>
  <h1>EVCS Licensee Dashboard · Test reports</h1>
  <p class="muted">Published by CI after every merge to <code>main</code> and every nightly run. ${link('https://evcs-dashboard.pages.dev', 'Back to the dashboard')}</p>
  <p class="muted">${runLine('Tests', prRun)}</p>
  <p class="muted">${runLine('Nightly', nRun)}</p>

  <h2>Tests</h2>
  <p class="muted">Run on the pull request that was merged into this commit of <code>main</code>.</p>
  <div class="table"><table>
    <thead><tr><th scope="col">Suite</th><th scope="col">Result</th><th scope="col" class="num">Tests</th><th scope="col" class="num">Failed</th><th scope="col" class="num">Skipped</th><th scope="col">Details</th></tr></thead>
    <tbody>
      ${testRow('API: Pest (unit + feature)', pest, `Line coverage ${coverageText}`)}
      ${testRow('Web: Vitest (unit)', vitest)}
      ${testRow('E2E: Playwright', playwright, playwrightHtml ? link('playwright/index.html', 'Full Playwright report') : '')}
    </tbody>
  </table></div>

  <h2>Performance (k6)</h2>
  <p class="muted">Pass means every threshold held: p95 under 500 ms and under 1 % errors; the spike allows 2 s while it lasts.
  The nightly load runs on a 2-vCPU GitHub runner, sized at 80 / 120 VUs; the 200-VU target was measured locally (p95 37 ms).</p>
  <div class="table"><table>
    <thead><tr><th scope="col">Test</th><th scope="col">Result</th><th scope="col">Profile</th><th scope="col" class="num">p95</th><th scope="col" class="num">Errors</th><th scope="col" class="num">Requests</th><th scope="col">Target</th></tr></thead>
    <tbody>
      ${k6Row('Smoke (PR)', smoke, '2 VUs, 30 s', 'Compose stack in CI')}
      ${k6Row('Load (nightly)', load, `ramp to ${int(load?.maxVus ?? 80)} VUs`, 'Production image on the runner', link(loadTxt, 'summary'))}
      ${k6Row('Spike (nightly)', spike, `20 → ${int(spike?.maxVus ?? 120)} VUs${spikeDetail ? `. ${spikeDetail}` : ""}`, 'Production image on the runner', link(spikeTxt, 'summary'))}
      ${k6Row('Smoke (staging, nightly)', stagingSmoke, '2 VUs, 30 s', 'Railway staging')}
    </tbody>
  </table></div>

  <h2>Security scans</h2>
  <div class="table"><table>
    <thead><tr><th scope="col">Scan</th><th scope="col">Result</th><th scope="col">What it checks</th><th scope="col">Report</th></tr></thead>
    <tbody>
      ${scanRow('Trivy (PR)', jobConclusion(prRun, 'API image'), 'API image: fixable HIGH / CRITICAL CVEs', link(prTrivy, 'trivy.txt'))}
      ${scanRow('Gitleaks (PR)', jobConclusion(prRun, 'Gitleaks'), 'Secrets in the PR commits')}
      ${scanRow('Trivy (nightly)', stepConclusion(nRun, 'Trivy'), 'API image of main, with tonight’s CVE database', link(nTrivy, 'trivy.txt'))}
      ${scanRow('composer audit (nightly)', stepConclusion(nRun, 'composer audit'), 'PHP dependencies against known advisories', link(audit, 'composer-audit.txt'))}
      ${scanRow('Gitleaks (nightly)', stepConclusion(nRun, 'Gitleaks'), 'Secrets anywhere in the git history', esc(gitleaksText))}
      ${scanRow('Staging /health (nightly)', stepConclusion(nRun, 'Wait for /health'), 'Database connection and disk space on Railway')}
    </tbody>
  </table></div>
  <p class="muted">Dependabot alerts are on GitHub only. Built ${when(new Date().toISOString())}.</p>
</main>
</body>
</html>
`

writeFileSync(join(outDir, 'index.html'), html)
console.log(`Wrote ${join(outDir, 'index.html')} (+ ${[...copied].join(', ') || 'no extra files'})`)
