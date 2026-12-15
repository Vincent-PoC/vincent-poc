import type { EChartsOption } from 'echarts'
import type { ChartTheme } from '~/utils/chartTheme'
import type { Breakdown, BreakdownRow, StateTotals } from '~/types/api'
import { monthsBefore } from '~/utils/findings'
import { escapeHtml, formatInt, formatMonth, formatMw, formatPct, titleCase } from '~/utils/format'

// The state page (/state?name=PERAK&compare=SELANGOR): one state's figures in
// plain sentences, and the same figures for a second state side by side.
// Pure functions of the API data, unit tested.

const pct = (part: number, whole: number) => (whole > 0 ? Math.round((part / whole) * 1000) / 10 : 0)
const oneDecimal = (n: number) => (Math.round(n * 10) / 10).toLocaleString('en-MY', { minimumFractionDigits: 1, maximumFractionDigits: 1 })
const ordinal = (n: number) => {
  const s = ['th', 'st', 'nd', 'rd'], v = n % 100
  return `${n}${s[(v - 20) % 10] ?? s[v] ?? s[0]}`
}

/** The whole country: the states added up. */
export function nationalTotals(states: StateTotals[]): StateTotals {
  const sum = (k: keyof StateTotals) => states.reduce((s, r) => s + (r[k] as number), 0)
  const units = sum('units')
  return {
    state: 'MALAYSIA',
    sites: sum('sites'),
    licences: sum('licences'),
    units,
    units_ac: sum('units_ac'),
    units_dc: sum('units_dc'),
    dc_share_pct: pct(sum('units_dc'), units),
    bays: sum('bays'),
    bays_ac: sum('bays_ac'),
    bays_dc: sum('bays_dc'),
    installed_mw: Math.round(sum('installed_mw') * 100) / 100,
  }
}

/** Licence holders with a site in the state: the named rows plus the ones folded into "other". */
export function holderCount(holders: Breakdown | undefined): number {
  return holders ? holders.rows.length + (holders.other?.groups ?? 0) : 0
}

export interface StateFindingInput {
  state: StateTotals
  states: StateTotals[]
  holders?: Breakdown
  districts?: Breakdown
  months?: Breakdown
  /** "YYYY-MM" of the import. */
  asOfMonth?: string
}

/** A few sentences on one state, each worked out from the data. */
export function stateFindings(input: StateFindingInput): string[] {
  const { state, states, holders, districts, months, asOfMonth } = input
  const out: string[] = []
  const name = titleCase(state.state)
  const nation = nationalTotals(states)
  if (state.units <= 0 || nation.units <= 0) return out

  // 1. Its weight in the country.
  const rank = [...states].sort((a, b) => b.units - a.units || a.state.localeCompare(b.state)).findIndex(r => r.state === state.state) + 1
  out.push(`${name} has ${formatInt(state.units)} charging units, ${formatPct(pct(state.units, nation.units))} of the national total:`
    + ` the ${ordinal(rank)} most of ${states.length} states and federal territories.`)

  // 2. Fast charging against the country.
  const dc = pct(state.units_dc, state.units)
  const diff = Math.round((dc - nation.dc_share_pct) * 10) / 10
  out.push(`${formatPct(dc)} of its units are DC fast chargers, `
    + (Math.abs(diff) < 1 ? `about the same as nationally (${formatPct(nation.dc_share_pct)}).` : `${diff > 0 ? 'more' : 'less'} than the ${formatPct(nation.dc_share_pct)} nationally.`))

  // 3. Who builds there.
  const top = holders?.rows[0]
  if (top && holders!.total > 0) {
    const count = holderCount(holders)
    out.push(`${count === 1 ? 'One licence holder' : `${formatInt(count)} licence holders`} run chargers here; the largest, ${top.label},`
      + ` has ${formatInt(top.value)} units (${formatPct(pct(top.value, holders!.total))}).`)
  }

  // 4. Where in the state.
  const district = districts?.rows[0]
  if (district && districts!.total > 0 && districts!.rows.length + (districts!.other?.groups ?? 0) > 1) {
    out.push(`${titleCase(district.label)} has ${formatPct(pct(district.value, districts!.total))} of the state's units.`)
  }

  // 5. Growth: sites starting in the 12 months up to the import, against the 12 before.
  if (asOfMonth && months?.rows.length) {
    const sum = (from: string, to: string) => months.rows.filter(r => r.key >= from && r.key <= to).reduce((s, r) => s + r.value, 0)
    const recent = sum(monthsBefore(asOfMonth, 11), asOfMonth)
    const before = sum(monthsBefore(asOfMonth, 23), monthsBefore(asOfMonth, 12))
    if (recent > 0) {
      const change = before > 0 ? Math.round(((recent - before) / before) * 100) : null
      out.push(`${formatInt(recent)} ${recent === 1 ? 'site' : 'sites'} started their licence in the last 12 months`
        + (change === null ? '.' : `, ${Math.abs(change)}% ${change >= 0 ? 'more' : 'fewer'} than in the 12 months before.`))
    }
  }

  // 6. A typical site.
  if (state.sites > 0 && nation.sites > 0) {
    out.push(`On average a site here has ${oneDecimal(state.units / state.sites)} charging units (${oneDecimal(nation.units / nation.sites)} nationally).`)
  }

  return out
}

export interface CompareRow {
  key: string
  label: string
  a: string
  b: string
  national: string
}

/**
 * The same figures for two states and the country, formatted, one row each.
 * A licence can cover sites in two states, so the national licence count
 * comes from the overview (`nationalLicences`), not from adding states up.
 */
export function compareRows(a: StateTotals, b: StateTotals, states: StateTotals[], holdersA?: Breakdown, holdersB?: Breakdown, nationalLicences?: number): CompareRow[] {
  const n = { ...nationalTotals(states), ...(nationalLicences === undefined ? {} : { licences: nationalLicences }) }
  const perSite = (s: StateTotals) => (s.sites > 0 ? oneDecimal(s.units / s.sites) : '—')
  const rows: [string, string, (s: StateTotals) => string][] = [
    ['units', 'Charging units', s => formatInt(s.units)],
    ['share', 'Share of national units', s => formatPct(pct(s.units, n.units))],
    ['units_ac', 'AC units', s => formatInt(s.units_ac)],
    ['units_dc', 'DC units', s => formatInt(s.units_dc)],
    ['dc_share', 'DC (fast) share', s => formatPct(pct(s.units_dc, s.units))],
    ['bays', 'Charging bays', s => formatInt(s.bays)],
    ['installed_mw', 'Installed capacity', s => formatMw(s.installed_mw)],
    ['sites', 'Sites', s => formatInt(s.sites)],
    ['licences', 'Licences', s => formatInt(s.licences)],
    ['per_site', 'Units per site', perSite],
  ]
  const out = rows.map(([key, label, f]) => ({ key, label, a: f(a), b: f(b), national: f(n) }))
  if (holdersA && holdersB) {
    out.push({ key: 'holders', label: 'Licence holders', a: formatInt(holderCount(holdersA)), b: formatInt(holderCount(holdersB)), national: '—' })
  }
  return out
}

/** The comparison colours: categorical slots 1 and 3 (blue and teal), not the AC/DC pair. */
export function compareColors(theme: ChartTheme): [string, string] {
  return [theme.categorical[0]!, theme.categorical[2]!]
}

function shares(rows: BreakdownRow[]): Map<string, number> {
  const total = rows.reduce((s, r) => s + r.value, 0)
  return new Map(rows.map(r => [r.key, pct(r.value, total)]))
}

/**
 * Power mix of two states: each band's share of the state's banded units, as
 * grouped bars, so a small and a large state compare fairly.
 */
export function bandMixChart(a: BreakdownRow[], b: BreakdownRow[], names: [string, string], theme: ChartTheme): EChartsOption {
  const [ca, cb] = compareColors(theme)
  const bands = a.length ? a : b
  const sa = shares(a)
  const sb = shares(b)
  const series = (name: string, color: string, s: Map<string, number>) => ({
    name,
    type: 'bar' as const,
    barMaxWidth: 12,
    barGap: '20%',
    itemStyle: { color, borderRadius: [0, 4, 4, 0] as [number, number, number, number], borderColor: theme.surface, borderWidth: 1 },
    label: { show: true, position: 'right' as const, color: theme.text, fontSize: 11, formatter: (p: { value: unknown }) => formatPct(p.value as number) },
    data: bands.map(r => s.get(r.key) ?? 0),
  })
  return {
    grid: { top: 32, left: 8, right: 56, bottom: 8, containLabel: true },
    legend: { top: 0, left: 0, icon: 'rect', itemWidth: 10, itemHeight: 10, textStyle: { color: theme.muted } },
    tooltip: {
      backgroundColor: theme.surface,
      borderColor: theme.axis,
      textStyle: { color: theme.text, fontSize: 12 },
      confine: true,
      trigger: 'axis',
      axisPointer: { type: 'shadow' },
      formatter: (params) => {
        const list = Array.isArray(params) ? params : [params]
        const band = bands[list[0]!.dataIndex]!
        return `<strong>${escapeHtml(band.label)}</strong><br>`
          + list.map(p => `${p.marker} ${escapeHtml(String(p.seriesName))}: ${formatPct(p.value as number)} of its units`).join('<br>')
      },
    },
    xAxis: { type: 'value', show: false, max: 100 },
    yAxis: {
      type: 'category',
      data: bands.map(r => r.label),
      inverse: true,
      axisLabel: { color: theme.text, fontSize: 12 },
      axisLine: { lineStyle: { color: theme.axis } },
      axisTick: { show: false },
    },
    series: [series(names[0], ca, sa), series(names[1], cb, sb)],
  }
}

/** Sites licensed so far, month by month, for two states on one axis. */
export function growthCompareChart(a: BreakdownRow[], b: BreakdownRow[], names: [string, string], theme: ChartTheme): EChartsOption {
  const [ca, cb] = compareColors(theme)
  const months = [...new Set([...a, ...b].map(r => r.key))].sort()
  const cumulative = (rows: BreakdownRow[]) => {
    const by = new Map(rows.map(r => [r.key, r.value]))
    let total = 0
    return months.map(m => (total += by.get(m) ?? 0))
  }
  const line = (name: string, color: string, data: number[]) => ({
    name,
    type: 'line' as const,
    data,
    showSymbol: false,
    symbolSize: 8,
    lineStyle: { width: 2, color, cap: 'round' as const, join: 'round' as const },
    itemStyle: { color, borderColor: theme.surface, borderWidth: 2 },
    endLabel: { show: true, color: theme.text, fontSize: 11, formatter: (p: { value: unknown }) => formatInt(p.value as number) },
  })
  return {
    grid: { top: 32, left: 8, right: 48, bottom: 8, containLabel: true },
    legend: { top: 0, left: 0, icon: 'rect', itemWidth: 10, itemHeight: 10, textStyle: { color: theme.muted } },
    tooltip: {
      backgroundColor: theme.surface,
      borderColor: theme.axis,
      textStyle: { color: theme.text, fontSize: 12 },
      confine: true,
      trigger: 'axis',
      axisPointer: { type: 'line', lineStyle: { color: theme.axis, width: 1 } },
      formatter: (params) => {
        const list = Array.isArray(params) ? params : [params]
        return `<strong>${formatMonth(months[list[0]!.dataIndex]!)}</strong><br>`
          + list.map(p => `${p.marker} ${escapeHtml(String(p.seriesName))}: ${formatInt(p.value as number)} sites so far`).join('<br>')
      },
    },
    xAxis: {
      type: 'category',
      data: months.map(formatMonth),
      boundaryGap: false,
      axisLabel: { color: theme.muted, fontSize: 12, hideOverlap: true },
      axisLine: { lineStyle: { color: theme.axis } },
      axisTick: { show: false },
    },
    yAxis: {
      type: 'value',
      minInterval: 1,
      axisLabel: { color: theme.muted, fontSize: 12, formatter: (v: number) => formatInt(v) },
      splitLine: { lineStyle: { color: theme.grid, width: 1, type: 'solid' } },
    },
    series: [line(names[0], ca, cumulative(a)), line(names[1], cb, cumulative(b))],
  }
}

/** Rows for the growth chart's table: sites so far at the end of each year. */
export function growthTable(a: BreakdownRow[], b: BreakdownRow[]): { year: string, a: number, b: number }[] {
  const years = [...new Set([...a, ...b].map(r => r.key.slice(0, 4)))].sort()
  const upTo = (rows: BreakdownRow[], year: string) => rows.filter(r => r.key.slice(0, 4) <= year).reduce((s, r) => s + r.value, 0)
  return years.map(year => ({ year, a: upTo(a, year), b: upTo(b, year) }))
}
