#!/usr/bin/env node
// Builds the run summary CI posts to the CloudOps dashboard
// (POST /api/ops/reports, validated by App\Http\Requests\OpsReportRequest)
// from CI artifacts. No dependencies.
//
//   node scripts/ops-summary.mjs main    <pr-dir>      <run-id> <run-url> <commit> > summary.json
//   node scripts/ops-summary.mjs nightly <nightly-dir>                            > summary.json
//
// main:    <pr-dir> holds the artifacts of the pr.yml run merged into this
//          commit (api-test-reports/, web-test-reports/, e2e-reports/) and its
//          run.json (`gh run view --json`). The run is the main.yml run.
// nightly: <nightly-dir> holds k6-load-reports/, security-reports/,
//          k6-staging-smoke/ and the nightly run's run.json.
// Missing artifacts give null values, never a failure.

import { existsSync, readFileSync } from 'node:fs'
import { join } from 'node:path'

const [source, dir, ...rest] = process.argv.slice(2)
if (!['main', 'nightly'].includes(source) || !dir) {
  console.error('usage: ops-summary.mjs main <pr-dir> <run-id> <run-url> <commit> | nightly <nightly-dir>')
  process.exit(2)
}

const read = path => (existsSync(path) ? readFileSync(path, 'utf8') : null)
const readJson = (path) => {
  const text = read(path)
  return text ? JSON.parse(text) : null
}

// First <testsuites> or <testsuite> element's counts.
export function junit(xml) {
  const tag = xml?.match(/<testsuites?\b[^>]*\btests="\d+"[^>]*>/)?.[0]
  if (!tag) return null
  const attr = name => Number(tag.match(new RegExp(`\\b${name}="([\\d.]+)"`))?.[1] ?? 0)
  return { tests: attr('tests'), failed: attr('failures') + attr('errors'), skipped: attr('skipped'), seconds: attr('time') }
}

// Clover project totals: statement coverage in percent, one decimal.
export function coverage(xml) {
  const tag = xml?.match(/<metrics files="[^"]*"[^>]*>/)?.[0]
  if (!tag) return null
  const attr = name => Number(tag.match(new RegExp(`\\b${name}="(\\d+)"`))[1])
  const total = attr('statements')
  return total ? Math.round((attr('coveredstatements') / total) * 1000) / 10 : null
}

// k6 summary JSON (handleSummary / --summary-export).
export function k6(summary) {
  if (!summary) return null
  const m = summary.metrics
  const p95 = key => round(m[key]?.values?.['p(95)'])
  const thresholds = Object.values(m).flatMap(metric => Object.values(metric.thresholds ?? {}))
  // The smoke test measures after a warm-up: report its measured phase.
  const measured = m['http_req_duration{phase:measure}'] ? '{phase:measure}' : ''
  const result = {
    passed: thresholds.length > 0 && thresholds.every(t => t.ok),
    p95_ms: p95(`http_req_duration${measured}`),
    error_rate: m[`http_req_failed${measured}`]?.values?.rate ?? m.http_req_failed?.values?.rate ?? null,
    requests: m.http_reqs?.values?.count ?? null,
    max_vus: m.vus_max?.values?.max ?? m.vus_max?.values?.value ?? null,
  }
  if (m['http_req_duration{phase:spike}']) {
    result.spike_p95_ms = p95('http_req_duration{phase:spike}')
    result.recovery_p95_ms = p95('http_req_duration{phase:recovery}')
  }
  return result
}

function round(v) {
  return v == null ? null : Math.round(v * 10) / 10
}

const status = c => (c === 'success' ? 'pass' : c === 'failure' || c === 'cancelled' ? 'fail' : 'skip')
const step = (run, prefix) => {
  for (const job of run?.jobs ?? []) {
    const s = job.steps?.find(x => x.name.startsWith(prefix))
    if (s) return status(s.conclusion)
  }
  return 'skip'
}
const job = (run, prefix) => status(run?.jobs?.find(j => j.name.startsWith(prefix))?.conclusion)

let summary
if (source === 'main') {
  const [runId, runUrl, commit] = rest
  const pr = readJson(join(dir, 'run.json'))
  summary = {
    source,
    run: { id: Number(runId), url: runUrl, commit, at: new Date().toISOString(), conclusion: pr?.conclusion ?? null },
    tests: {
      pest: junit(read(join(dir, 'api-test-reports/pest-junit.xml'))),
      vitest: junit(read(join(dir, 'web-test-reports/vitest-junit.xml'))),
      playwright: junit(read(join(dir, 'e2e-reports/web/reports/playwright-junit.xml'))),
      coverage_pct: coverage(read(join(dir, 'api-test-reports/coverage.xml'))),
    },
    k6: { smoke: k6(readJson(join(dir, 'e2e-reports/reports/k6-smoke-summary.json'))) },
    checks: { trivy_pr: job(pr, 'API image'), gitleaks_pr: job(pr, 'Gitleaks') },
  }
}
else {
  const run = readJson(join(dir, 'run.json'))
  if (!run) {
    console.error(`No run.json in ${dir}`)
    process.exit(1)
  }
  const gitleaks = readJson(join(dir, 'security-reports/gitleaks.json'))
  summary = {
    source,
    run: { id: run.databaseId, url: run.url, commit: run.headSha, at: run.createdAt, conclusion: run.conclusion || null },
    k6: {
      load: k6(readJson(join(dir, 'k6-load-reports/k6-load-summary.json'))),
      spike: k6(readJson(join(dir, 'k6-load-reports/k6-spike-summary.json'))),
      staging_smoke: k6(readJson(join(dir, 'k6-staging-smoke/k6-smoke-summary.json'))),
    },
    checks: {
      trivy: step(run, 'Trivy'),
      composer_audit: step(run, 'composer audit'),
      gitleaks: step(run, 'Gitleaks'),
      staging_health: step(run, 'Wait for /health'),
      production_health: step(run, 'Production /health'),
    },
    gitleaks_findings: Array.isArray(gitleaks) ? gitleaks.length : null,
  }
}

process.stdout.write(`${JSON.stringify(summary, null, 2)}\n`)
