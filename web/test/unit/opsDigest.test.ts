import { describe, expect, it } from 'vitest'
import type { OpsDigest } from '~/types/api'
import { digestFileName, digestStats } from '~/utils/opsDigest'
import { AUDIT_ACTIONS, describeDetails } from '~/utils/audit'

function digest(overrides: Partial<OpsDigest> = {}): OpsDigest {
  return {
    period: 'weekly',
    from: '2026-12-07T00:00:00+00:00',
    to: '2026-12-14T00:00:00+00:00',
    status: 'attention',
    attention: ['composer audit (nightly) failed in its last run.'],
    runs: { main: 4, nightly: 7 },
    tests: { at: '2026-12-13T09:00:00+00:00', commit: 'caaefab', tests: 300, failed: 0, coverage_pct: 98.74 },
    performance: { nightly_runs: 7, load_p95_ms: { last: 69.4, min: 61, max: 1203.6 }, load_error_rate_max: 0.001, spike_p95_ms_max: 163, k6_failed: 1 },
    checks: [
      { key: 'trivy', name: 'Trivy (nightly)', runs: 7, failed: 0, last: 'pass' },
      { key: 'composer_audit', name: 'composer audit (nightly)', runs: 7, failed: 1, last: 'fail' },
      { key: 'production_health', name: 'Production /health', runs: 0, failed: 0, last: null },
    ],
    data: { live_import: { id: 12, filename: 'export.xlsx', confirmed_at: null, rows_imported: 2513, health_score: 92.5 }, uploaded: 2, rejected: 0, confirmed: 1, discarded: 1, rolled_back: 0 },
    admin: { logins: 3, failed_logins: 1 },
    markdown: '# Weekly operations report\n',
    mail_configured: true,
    ...overrides,
  }
}

describe('digestStats', () => {
  it('summarises the report in six lines', () => {
    const stats = digestStats(digest())
    expect(stats.map(s => s.label)).toEqual(['CI runs', 'Tests, last merge', 'Load p95, last nightly', 'Scans and health', 'Data', 'Admin log-ins'])
    expect(stats[0]).toMatchObject({ value: '11', detail: '4 merges to main, 7 nightly runs' })
    expect(stats[1]).toMatchObject({ value: '0 failed', detail: 'of 300 · coverage 98.7 % · caaefab' })
    expect(stats[2]).toMatchObject({ value: '69 ms', detail: 'range 61 ms – 1,204 ms · 1 run missed a threshold' })
    expect(stats[3]).toMatchObject({ value: '1 failing', detail: 'of 2 checks by their last run' })
    expect(stats[4]).toMatchObject({ value: 'Import #12', detail: '2 uploads, 1 made live, 0 rolled back' })
    expect(stats[5]).toMatchObject({ value: '3', detail: '1 failed log-in' })
  })

  it('says when nothing was reported', () => {
    const stats = digestStats(digest({
      tests: null,
      runs: { main: 0, nightly: 0 },
      performance: { nightly_runs: 0, load_p95_ms: { last: null, min: null, max: null }, load_error_rate_max: null, spike_p95_ms_max: null, k6_failed: 0 },
      checks: [{ key: 'trivy', name: 'Trivy (nightly)', runs: 0, failed: 0, last: null }],
      data: { live_import: null, uploaded: 0, rejected: 0, confirmed: 0, discarded: 0, rolled_back: 0 },
    }))
    expect(stats[1]).toMatchObject({ value: '—', detail: 'No test results reported yet' })
    expect(stats[2]).toMatchObject({ value: '—', detail: 'No nightly load test in this period' })
    expect(stats[3]).toMatchObject({ value: '—', detail: 'No checks ran in this period' })
    expect(stats[4].value).toBe('None live')
  })
})

describe('digestFileName', () => {
  it('names the file after the period and its end date', () => {
    expect(digestFileName(digest())).toBe('evcs-ops-weekly-2026-12-14.md')
  })

  it('takes another extension for the PDF', () => {
    expect(digestFileName(digest(), 'pdf')).toBe('evcs-ops-weekly-2026-12-14.pdf')
  })
})

describe('audit log', () => {
  it('describes an emailed report', () => {
    expect(AUDIT_ACTIONS['ops.digest_sent'].label).toBe('Ops report emailed')
    const entry = { id: 1, occurred_at: '', action: 'ops.digest_sent', actor: 'CI', target: 'daily report', details: { sent_by: 'nightly', status: 'attention' }, ip: null, user_agent: null } as never
    expect(describeDetails(entry)).toBe('sent by nightly · needs attention')
  })
})
