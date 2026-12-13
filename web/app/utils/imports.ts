import type { ComparisonTotal, ImportComparison, ImportStatus, LicenceChange, LicenceField } from '~/types/api'
import { formatInt, formatKw, formatMw } from '~/utils/format'

/** Import statuses as the history shows them: an icon and a word, never colour alone. */
export const IMPORT_STATUS: Record<ImportStatus, { color: 'success' | 'warning' | 'error' | 'neutral', icon: string, label: string }> = {
  completed: { color: 'success', icon: 'i-lucide-circle-check', label: 'Completed' },
  pending: { color: 'warning', icon: 'i-lucide-clock', label: 'Awaiting review' },
  rolled_back: { color: 'neutral', icon: 'i-lucide-undo-2', label: 'Rolled back' },
  discarded: { color: 'neutral', icon: 'i-lucide-trash-2', label: 'Discarded' },
  failed: { color: 'error', icon: 'i-lucide-circle-x', label: 'Failed' },
  running: { color: 'neutral', icon: 'i-lucide-loader', label: 'Running' },
}

const TOTALS: { key: ComparisonTotal, label: string, format: (value: number) => string }[] = [
  { key: 'rows', label: 'Sites (rows)', format: formatInt },
  { key: 'licences', label: 'Licences', format: formatInt },
  { key: 'units', label: 'Charging units', format: formatInt },
  { key: 'installed_mw', label: 'Installed capacity', format: formatMw },
  { key: 'holders', label: 'Licence holders', format: formatInt },
  { key: 'health_score', label: 'Data Health Score', format: v => v.toFixed(1) },
]

export interface TotalRow {
  label: string
  before: string
  after: string
  change: string
}

/** "+12 (+0.5%)", "−3.0 (−3.2%)", "No change"; "—" when there is nothing to compare with. */
export function changeText(before: number | null, after: number | null, decimals = 0): string {
  if (before === null || after === null) return '—'
  const delta = after - before
  if (Math.abs(delta) < 10 ** -(decimals + 1)) return 'No change'
  const sign = delta > 0 ? '+' : '−'
  const amount = Math.abs(delta).toLocaleString('en-US', { minimumFractionDigits: decimals, maximumFractionDigits: decimals })
  const pct = before === 0 ? '' : ` (${sign}${(Math.abs(delta) / before * 100).toFixed(1)}%)`
  return `${sign}${amount}${pct}`
}

/** The headline numbers before (live) and after (new file). */
export function totalRows(comparison: ImportComparison): TotalRow[] {
  return TOTALS.map(({ key, label, format }) => {
    const { before, after } = comparison.totals[key]
    const decimals = key === 'installed_mw' ? 2 : key === 'health_score' ? 1 : 0
    return {
      label,
      before: before === null ? '—' : format(before),
      after: after === null ? '—' : format(after),
      change: changeText(before, after, decimals),
    }
  })
}

/** States whose unit count changes, largest change first. */
export function changedStates(comparison: ImportComparison) {
  return comparison.states
    .filter(s => s.before !== null && s.before !== s.after)
    .map(s => ({ state: s.state, before: formatInt(s.before ?? 0), after: formatInt(s.after), change: changeText(s.before, s.after) }))
}

const FIELD_LABEL: Record<LicenceField, string> = {
  holder_name: 'Holder',
  state: 'State',
  rows: 'Rows',
  units: 'Units',
  capacity_kw: 'Capacity',
}

function fieldValue(field: LicenceField, value: string | number): string {
  if (field === 'capacity_kw') return formatKw(Number(value))
  if (field === 'rows' || field === 'units') return formatInt(Number(value))
  return String(value)
}

/** "Units 3 → 4; Holder A → B" */
export function describeChange(change: LicenceChange): string {
  return change.changes
    .map(c => `${FIELD_LABEL[c.field]} ${fieldValue(c.field, c.before)} → ${fieldValue(c.field, c.after)}`)
    .join('; ')
}

/** "Showing the first 100 of 240." when a list was cut short. */
export function listNote(shown: number, total: number): string {
  return total > shown ? `Showing the first ${formatInt(shown)} of ${formatInt(total)}.` : ''
}
