import type { OpsDigest, OpsDigestPeriod } from '~/types/api'
import { downloadUrl } from '~/utils/chartImage'
import { formatDateTime, formatInt } from '~/utils/format'

export const DIGEST_PERIODS: { value: OpsDigestPeriod, label: string, span: string }[] = [
  { value: 'daily', label: 'Daily', span: 'last 24 hours' },
  { value: 'weekly', label: 'Weekly', span: 'last 7 days' },
]

const ms = (value: number | null) => (value == null ? '—' : `${formatInt(Math.round(value))} ms`)
const plural = (n: number, one: string, many = `${one}s`) => `${formatInt(n)} ${n === 1 ? one : many}`

/** The report's numbers as label / value / detail lines for the Ops page. */
export function digestStats(d: OpsDigest): { label: string, value: string, detail: string }[] {
  const p = d.performance
  const failedChecks = d.checks.filter(c => c.last === 'fail').length
  const ranChecks = d.checks.filter(c => c.last !== null).length
  const live = d.data.live_import

  return [
    {
      label: 'CI runs',
      value: formatInt(d.runs.main + d.runs.nightly),
      detail: `${plural(d.runs.main, 'merge')} to main, ${plural(d.runs.nightly, 'nightly run')}`,
    },
    {
      label: 'Tests, last merge',
      value: d.tests ? `${formatInt(d.tests.failed)} failed` : '—',
      detail: d.tests
        ? `of ${formatInt(d.tests.tests)}${d.tests.coverage_pct == null ? '' : ` · coverage ${d.tests.coverage_pct.toFixed(1)} %`} · ${d.tests.commit}`
        : 'No test results reported yet',
    },
    {
      label: 'Load p95, last nightly',
      value: ms(p.load_p95_ms.last),
      detail: p.nightly_runs === 0
        ? 'No nightly load test in this period'
        : `range ${ms(p.load_p95_ms.min)} – ${ms(p.load_p95_ms.max)} · ${plural(p.k6_failed, 'run')} missed a threshold`,
    },
    {
      label: 'Scans and health',
      value: ranChecks === 0 ? '—' : `${formatInt(failedChecks)} failing`,
      detail: ranChecks === 0 ? 'No checks ran in this period' : `of ${plural(ranChecks, 'check')} by their last run`,
    },
    {
      label: 'Data',
      value: live ? `Import #${live.id}` : 'None live',
      detail: `${plural(d.data.uploaded, 'upload')}, ${formatInt(d.data.confirmed)} made live, ${formatInt(d.data.rolled_back)} rolled back`,
    },
    {
      label: 'Admin log-ins',
      value: formatInt(d.admin.logins),
      detail: `${plural(d.admin.failed_logins, 'failed log-in')}`,
    },
  ]
}

/** "Daily report · 13 Dec 2026, 08:00 – 14 Dec 2026, 08:00" */
export function digestSpan(d: OpsDigest): string {
  return `${formatDateTime(d.from)} – ${formatDateTime(d.to)}`
}

/** evcs-ops-weekly-2026-12-14.md, dated by the end of the period. */
export function digestFileName(d: OpsDigest, ext = 'md'): string {
  return `evcs-ops-${d.period}-${d.to.slice(0, 10)}.${ext}`
}

/**
 * Opens the print dialog on the report alone. Browsers name the saved PDF
 * after the page title, so the title is the file name until printing ends.
 */
export function printDigest(d: OpsDigest): void {
  const title = document.title
  const done = () => {
    document.body.classList.remove('print-digest')
    document.title = title
    window.removeEventListener('afterprint', done)
  }
  document.body.classList.add('print-digest')
  document.title = digestFileName(d, 'pdf').replace(/\.pdf$/, '')
  window.addEventListener('afterprint', done)
  window.print()
}

export function downloadDigest(d: OpsDigest): void {
  const url = URL.createObjectURL(new Blob([d.markdown], { type: 'text/markdown;charset=utf-8' }))
  downloadUrl(url, digestFileName(d))
  setTimeout(() => URL.revokeObjectURL(url), 1000)
}
