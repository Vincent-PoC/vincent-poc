import type { EChartsOption } from 'echarts'
import type { ChartTheme } from '~/utils/chartTheme'
import type { OpsK6, OpsStatus, OpsSuite, OpsTrendPoint } from '~/types/api'
import { escapeHtml, formatDateTime, formatInt } from '~/utils/format'

// CloudOps dashboard helpers. A status is always shown with an icon and a
// word, never colour alone.

/** k6 thresholds the load test enforces: p95 under this is the target. */
export const P95_TARGET_MS = 500

export const STATUS_UI: Record<OpsStatus, { label: string, icon: string, color: 'success' | 'error' | 'neutral' | 'warning' }> = {
  pass: { label: 'Passed', icon: 'i-lucide-circle-check', color: 'success' },
  fail: { label: 'Failed', icon: 'i-lucide-circle-x', color: 'error' },
  skip: { label: 'Not run', icon: 'i-lucide-circle-minus', color: 'neutral' },
  running: { label: 'Running', icon: 'i-lucide-loader-circle', color: 'warning' },
}

/** A GitHub Actions run as an Ops status: running until it completes, then its conclusion. */
export function runStatus(run: { status: string, conclusion: string | null }): OpsStatus {
  if (run.status !== 'completed') return 'running'
  if (run.conclusion === 'success') return 'pass'
  if (run.conclusion === 'failure' || run.conclusion === 'timed_out') return 'fail'
  return 'skip'
}

export function suiteStatus(suite: OpsSuite | null | undefined): OpsStatus {
  if (!suite) return 'skip'
  return suite.failed > 0 ? 'fail' : 'pass'
}

export function k6Status(result: OpsK6 | null | undefined): OpsStatus {
  if (!result) return 'skip'
  return result.passed ? 'pass' : 'fail'
}

/** Worst of several: any fail fails; all skipped is skip; otherwise pass. */
export function overall(statuses: (OpsStatus | null | undefined)[]): OpsStatus {
  const known = statuses.map(s => s ?? 'skip')
  if (known.includes('fail')) return 'fail'
  return known.every(s => s === 'skip') ? 'skip' : 'pass'
}

/** Hover text of a test suite's badge: "214 passed, 0 failed, 2 skipped · 41 s". */
export function suiteHint(suite: OpsSuite | null | undefined): string {
  if (!suite) return 'No results in the last report'
  const parts = [`${formatInt(suite.tests - suite.failed - (suite.skipped ?? 0))} passed`, `${formatInt(suite.failed)} failed`]
  if (suite.skipped) parts.push(`${formatInt(suite.skipped)} skipped`)
  return parts.join(', ') + (suite.seconds == null ? '' : ` · ${formatInt(Math.round(suite.seconds))} s`)
}

/** Hover text of a k6 badge: each threshold with its measured value. */
export function k6Hint(result: OpsK6 | null | undefined): string {
  if (!result) return 'Not run in the last report'
  const p95 = result.p95_ms == null ? 'p95 —' : `p95 ${formatMs(result.p95_ms)} (target < ${P95_TARGET_MS} ms)`
  const errors = `errors ${formatRate(result.error_rate)} (target < 1 %)`
  const vus = result.max_vus == null ? '' : ` · ${formatInt(result.max_vus)} VUs`
  return `${p95} · ${errors}${vus}`
}

/** "Trivy: Passed · Gitleaks: Failed" for a tile that sums up several checks. */
export function checksHint(checks: { name: string, status: OpsStatus | null | undefined }[]): string {
  return checks.map(c => `${c.name}: ${STATUS_UI[c.status ?? 'skip'].label}`).join(' · ')
}

export function formatMs(value: number | null | undefined): string {
  return value == null ? '—' : `${formatInt(Math.round(value))} ms`
}

/** Error rate 0–1 → "0.00 %". */
export function formatRate(value: number | null | undefined): string {
  return value == null ? '—' : `${(value * 100).toFixed(2)} %`
}

/** Nightly k6 p95 over time: load and spike on one ms axis, with the 500 ms target. */
export function opsTrendChart(points: OpsTrendPoint[], theme: ChartTheme): EChartsOption {
  const few = points.length < 8 // show the points while there are only a few nights
  const line = (name: string, color: string, data: (number | null)[], withTarget = false) => ({
    name,
    type: 'line' as const,
    data,
    connectNulls: false,
    showSymbol: few,
    symbolSize: 8,
    lineStyle: { width: 2, color, cap: 'round' as const, join: 'round' as const },
    itemStyle: { color, borderColor: theme.surface, borderWidth: 2 },
    ...(withTarget
      ? {
          markLine: {
            silent: true,
            symbol: 'none',
            lineStyle: { color: theme.muted, type: 'dashed' as const, width: 1 },
            label: { color: theme.muted, formatter: `${P95_TARGET_MS} ms target`, position: 'insideEndTop' as const },
            data: [{ yAxis: P95_TARGET_MS }],
          },
        }
      : {}),
  })

  return {
    grid: { top: 32, left: 8, right: 24, bottom: 8, containLabel: true },
    legend: { top: 0, left: 0, icon: 'rect', itemWidth: 10, itemHeight: 10, textStyle: { color: theme.muted } },
    tooltip: {
      backgroundColor: theme.surface,
      borderColor: theme.axis,
      textStyle: { color: theme.text, fontSize: 12 },
      confine: true,
      trigger: 'axis',
      axisPointer: { type: 'line', lineStyle: { color: theme.axis, width: 1 } },
      formatter: (params) => {
        const p = points[(Array.isArray(params) ? params[0]! : params).dataIndex]!
        return `${formatDateTime(p.run_at)} · ${escapeHtml(p.commit.slice(0, 7))}<br>`
          + `Load p95 <strong>${formatMs(p.load_p95_ms)}</strong> (errors ${formatRate(p.load_error_rate)})<br>`
          + `Spike p95 <strong>${formatMs(p.spike_p95_ms)}</strong> (errors ${formatRate(p.spike_error_rate)})`
      },
    },
    xAxis: {
      type: 'category',
      data: points.map(p => formatDateTime(p.run_at).replace(/, .*$/, '')),
      boundaryGap: false,
      axisLabel: { color: theme.muted, fontSize: 12, hideOverlap: true },
      axisLine: { lineStyle: { color: theme.axis } },
      axisTick: { show: false },
    },
    yAxis: {
      type: 'value',
      min: 0,
      // Keep the target line in view even when every night is far below it.
      max: (v: { max: number }) => Math.max(v.max, P95_TARGET_MS) * 1.1,
      axisLabel: { color: theme.muted, fontSize: 12, formatter: (v: number) => `${formatInt(v)} ms` },
      splitLine: { lineStyle: { color: theme.grid, width: 1, type: 'solid' } },
    },
    series: [
      line('Load p95', theme.categorical[0]!, points.map(p => p.load_p95_ms), true),
      line('Spike p95', theme.categorical[1]!, points.map(p => p.spike_p95_ms)),
    ],
  }
}
