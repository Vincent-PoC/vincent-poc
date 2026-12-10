const integer = new Intl.NumberFormat('en-US')
const oneDecimal = new Intl.NumberFormat('en-US', { minimumFractionDigits: 1, maximumFractionDigits: 1 })

/** 6087 → "6,087" */
export function formatInt(value: number): string {
  return integer.format(Math.round(value))
}

/** 19.5 → "19.5%" */
export function formatPct(value: number): string {
  return `${oneDecimal.format(value)}%`
}

/** 208.26 → "208.3 MW" */
export function formatMw(value: number): string {
  return `${oneDecimal.format(value)} MW`
}

/** "2024-03" → "Mar 2024" */
export function formatMonth(month: string): string {
  const [year, m] = month.split('-').map(Number)
  return new Date(Date.UTC(year!, m! - 1, 1)).toLocaleString('en-US', { month: 'short', year: 'numeric', timeZone: 'UTC' })
}

/** ISO timestamp → "9 Dec 2026" */
export function formatDate(iso: string): string {
  return new Date(iso).toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' })
}

/** "WILAYAH PERSEKUTUAN" → "Wilayah Persekutuan". Data stays upper case; this is display only. */
export function titleCase(value: string): string {
  return value.toLowerCase().replace(/(^|[\s(/-])(\p{L})/gu, (_, sep: string, ch: string) => sep + ch.toUpperCase())
}

/** For ECharts tooltips, which render HTML: names come from the source data. */
export function escapeHtml(value: string): string {
  return value.replace(/[&<>"']/g, ch => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', '\'': '&#39;' })[ch]!)
}

/** Calendar date "2022-10-28" → "28 Oct 2022" (no time zone shift). */
export function formatDay(date: string): string {
  return new Date(`${date.slice(0, 10)}T00:00:00Z`).toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC' })
}

/** 360 → "360 kW", 7.4 → "7.4 kW" */
export function formatKw(value: number): string {
  return `${new Intl.NumberFormat('en-US', { maximumFractionDigits: 1 }).format(value)} kW`
}

/** ISO timestamp → "10 Dec 2026, 14:05" in the reader's time zone. */
export function formatDateTime(iso: string): string {
  return new Date(iso).toLocaleString('en-GB', { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' })
}
