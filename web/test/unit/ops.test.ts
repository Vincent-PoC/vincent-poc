import { describe, expect, it } from 'vitest'
import { DARK, LIGHT } from '~/utils/chartTheme'
import { checksHint, formatMs, formatRate, k6Hint, k6Status, opsTrendChart, overall, P95_TARGET_MS, runStatus, STATUS_UI, suiteHint, suiteStatus } from '~/utils/ops'
import type { OpsTrendPoint } from '~/types/api'

type Formatter = (p: unknown) => string

describe('statuses', () => {
  it('reads a suite, a k6 result and a group', () => {
    expect(suiteStatus(null)).toBe('skip')
    expect(suiteStatus({ tests: 10, failed: 0 })).toBe('pass')
    expect(suiteStatus({ tests: 10, failed: 1 })).toBe('fail')

    expect(k6Status(undefined)).toBe('skip')
    expect(k6Status({ passed: false, p95_ms: 900, error_rate: 0, requests: 1, max_vus: 1 })).toBe('fail')

    expect(overall(['pass', 'skip', null])).toBe('pass')
    expect(overall(['pass', 'fail'])).toBe('fail')
    expect(overall([null, 'skip'])).toBe('skip')
  })

  it('formats milliseconds and error rates', () => {
    expect(formatMs(69.4)).toBe('69 ms')
    expect(formatMs(1234.6)).toBe('1,235 ms')
    expect(formatMs(null)).toBe('—')
    expect(formatRate(0.0012)).toBe('0.12 %')
    expect(formatRate(undefined)).toBe('—')
  })
})

describe('opsTrendChart', () => {
  const points: OpsTrendPoint[] = [
    { run_at: '2026-12-09T18:20:00Z', commit: 'a71a2310', run_url: 'https://x', load_p95_ms: 60, load_error_rate: 0, spike_p95_ms: 150, spike_error_rate: 0 },
    { run_at: '2026-12-10T18:20:00Z', commit: '<b>bad</b>', run_url: 'https://x', load_p95_ms: null, load_error_rate: null, spike_p95_ms: 160, spike_error_rate: 0.001 },
  ]

  it('draws load and spike p95 on one ms axis with the target line', () => {
    for (const theme of [LIGHT, DARK]) {
      const option = opsTrendChart(points, theme)
      const series = option.series as { name: string, data: (number | null)[], lineStyle: { color: string }, markLine?: { data: { yAxis: number }[] } }[]

      expect(series.map(s => s.name)).toEqual(['Load p95', 'Spike p95'])
      expect(series[0]!.data).toEqual([60, null]) // a missing night is a gap, not a zero
      expect(series[0]!.lineStyle.color).toBe(theme.categorical[0])
      expect(series[1]!.lineStyle.color).toBe(theme.categorical[1])
      expect(series[0]!.markLine!.data[0]!.yAxis).toBe(P95_TARGET_MS)
    }
  })

  it('keeps the target in view and shows commit text as plain text', () => {
    const option = opsTrendChart(points, LIGHT)
    const max = (option.yAxis as { max: (v: { max: number }) => number }).max

    expect(max({ max: 160 })).toBeGreaterThan(P95_TARGET_MS)
    expect(max({ max: 2000 })).toBeGreaterThan(2000)
    const formatter = (option.tooltip as { formatter: Formatter }).formatter
    expect(formatter([{ dataIndex: 1 }])).toContain('Spike p95 <strong>160 ms</strong>')
    expect(formatter([{ dataIndex: 1 }])).toContain('&lt;b&gt;bad')
    expect(formatter([{ dataIndex: 1 }])).not.toContain('<b>bad')
  })
})

describe('badge hints', () => {
  it('gives the counts behind a suite result', () => {
    expect(suiteHint({ tests: 216, failed: 0, skipped: 2, seconds: 40.6 })).toBe('214 passed, 0 failed, 2 skipped · 41 s')
    expect(suiteHint({ tests: 10, failed: 1 })).toBe('9 passed, 1 failed')
    expect(suiteHint(null)).toBe('No results in the last report')
  })

  it('gives each k6 threshold with its measured value', () => {
    expect(k6Hint({ passed: true, p95_ms: 69.4, error_rate: 0, requests: 100, max_vus: 80 }))
      .toBe('p95 69 ms (target < 500 ms) · errors 0.00 % (target < 1 %) · 80 VUs')
    expect(k6Hint(undefined)).toBe('Not run in the last report')
  })

  it('lists each check with its result in words', () => {
    expect(checksHint([{ name: 'Trivy', status: 'pass' }, { name: 'composer audit', status: 'fail' }, { name: 'Gitleaks', status: null }]))
      .toBe('Trivy: Passed · composer audit: Failed · Gitleaks: Not run')
  })
})

describe('GitHub runs as a status', () => {
  it('is running until it completes, then its conclusion', () => {
    expect(runStatus({ status: 'queued', conclusion: null })).toBe('running')
    expect(runStatus({ status: 'in_progress', conclusion: null })).toBe('running')
    expect(runStatus({ status: 'completed', conclusion: 'success' })).toBe('pass')
    expect(runStatus({ status: 'completed', conclusion: 'failure' })).toBe('fail')
    expect(runStatus({ status: 'completed', conclusion: 'timed_out' })).toBe('fail')
    expect(runStatus({ status: 'completed', conclusion: 'cancelled' })).toBe('skip')
    // Shown with an icon and a word, never colour alone.
    expect(STATUS_UI.running).toMatchObject({ label: 'Running', icon: expect.stringContaining('loader') })
  })
})
