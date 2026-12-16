import type { CarriedFix, FlagCode, ImportRowEntry, ImportRowField } from '~/types/api'
import { FLAGS } from '~/utils/explorer'

/** The source values an admin can correct, in form order, with the Malay source column. */
export const ROW_FIELDS: Record<ImportRowField, { label: string, source: string, kind: 'text' | 'long' | 'integer' | 'number', hint?: string }> = {
  licence_no: { label: 'Licence no.', source: 'NO. LESEN', kind: 'text' },
  holder_name: { label: 'Licence holder', source: 'NAMA PEMEGANG LESEN', kind: 'text' },
  state: { label: 'State', source: 'NEGERI', kind: 'text' },
  district: { label: 'District', source: 'DAERAH', kind: 'text' },
  address: { label: 'Address', source: 'ALAMAT PEPASANGAN', kind: 'long' },
  charger_spec: { label: 'Chargers', source: 'KEUPAYAAN SETIAP UNIT PENGECAS', kind: 'long', hint: 'Power, AC or DC, and units of each kind of charger. AC units, DC units and capacity are filled in from it.' },
  units_ac: { label: 'AC units', source: 'AC', kind: 'integer' },
  units_dc: { label: 'DC units', source: 'DC', kind: 'integer' },
  capacity_kw: { label: 'Installed capacity (kW)', source: 'KAPASITI PEPASANGAN(kW)', kind: 'number' },
  validity: { label: 'Validity period', source: 'TEMPOH SAH LESEN', kind: 'text', hint: 'For example "1/3/2024 - 28/2/2034"' },
}

export const ROW_FIELD_ORDER = Object.keys(ROW_FIELDS) as ImportRowField[]

export type RowFilter = FlagCode | 'flagged' | 'all'

/** What the licence list can show: all, the flagged ones, one issue, then corrected, left out and added. */
export const ROW_FILTERS: { value: RowFilter, label: string }[] = [
  { value: 'all', label: 'All licences' },
  { value: 'flagged', label: 'Needs attention' },
  ...(['duplicate_licence', 'spec_unparsed', 'kw_mismatch', 'date_invalid', 'exact_duplicate'] as FlagCode[])
    .map(code => ({ value: code, label: FLAGS[code].label })),
  { value: 'manual_fix', label: FLAGS.manual_fix.label },
  { value: 'row_excluded', label: FLAGS.row_excluded.label },
  { value: 'row_added', label: FLAGS.row_added.label },
]

/** Only the fields that differ from the row's values, as the API takes them. */
export function changedValues(original: Record<ImportRowField, string>, form: Record<ImportRowField, string>): Partial<Record<ImportRowField, string | number>> {
  const changes: Partial<Record<ImportRowField, string | number>> = {}
  for (const field of ROW_FIELD_ORDER) {
    const value = String(form[field] ?? '').trim()
    if (value === String(original[field] ?? '').trim()) continue
    const kind = ROW_FIELDS[field].kind
    changes[field] = kind === 'integer' || kind === 'number' ? Number(value) : value
  }
  return changes
}

/** "capacity_kw: 220 → 22" lines of a manual_fix issue. */
export function describeFix(entry: ImportRowEntry): string[] {
  const fix = entry.issues.find(i => i.code === 'manual_fix')
  const fields = (fix?.context?.fields ?? {}) as Record<string, { from: string, to: string }>
  return Object.entries(fields).map(([field, c]) => `${ROW_FIELDS[field as ImportRowField]?.label ?? field}: ${c.from || '(empty)'} → ${c.to || '(empty)'}`)
}

/** Issues still flagged on the row (not repaired during import or by an admin). */
export function openIssues(entry: ImportRowEntry) {
  return entry.issues.filter(i => !FLAGS[i.code]?.fixed)
}

/** One carried fix as a line: "Licence LA 12/1/16/0001: Installed capacity (kW) 220 → 22", "… left out: reason" or "… added: reason". */
export function describeCarried(fix: CarriedFix): string {
  const who = fix.licence_no ? `Licence ${fix.licence_no}` : 'A licence'
  if (fix.kind === 'excluded') return `${who} left out${fix.why ? `: ${fix.why}` : ''}`
  if (fix.kind === 'added') return `${who} added${fix.why ? `: ${fix.why}` : ''}`
  const changes = Object.entries(fix.fields ?? {})
    .map(([field, c]) => `${ROW_FIELDS[field as ImportRowField]?.label ?? field} ${c!.from || '(empty)'} → ${c!.to || '(empty)'}`)
  return `${who}: ${changes.join(', ') || 'corrected'}`
}
