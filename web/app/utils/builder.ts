import type { EChartsOption } from 'echarts'
import type { LocationQuery } from 'vue-router'
import type { ChartTheme } from '~/utils/chartTheme'
import type { Breakdown, BreakdownDimension, BreakdownMeasure } from '~/types/api'
import { escapeHtml, formatInt, formatMonth, formatMw, formatPct, titleCase } from '~/utils/format'

// Chart builder: the choices, their URL form, and the chart for a breakdown.
// The chart type follows the dimension: a line over months, bars otherwise.

export const DIMENSIONS: { value: BreakdownDimension, label: string, ranked: boolean }[] = [
  { value: 'state', label: 'State', ranked: false },
  { value: 'district', label: 'District', ranked: true },
  { value: 'holder', label: 'Licence holder', ranked: true },
  { value: 'band', label: 'Power band', ranked: false },
  { value: 'month', label: 'Licence start month', ranked: false },
]

export const MEASURES: { value: BreakdownMeasure, label: string, byBand: boolean }[] = [
  { value: 'units', label: 'Charging units', byBand: true },
  { value: 'units_ac', label: 'AC units', byBand: true },
  { value: 'units_dc', label: 'DC units', byBand: true },
  { value: 'installed_mw', label: 'Installed MW', byBand: false },
  { value: 'sites', label: 'Sites', byBand: false },
  { value: 'licences', label: 'Licences', byBand: false },
]

export const LIMITS = [5, 10, 15, 20, 30] as const

export interface BuilderState {
  by: BreakdownDimension
  measure: BreakdownMeasure
  state: string
  band: string
  limit: number
}

export const DEFAULT_STATE: BuilderState = { by: 'state', measure: 'units', state: '', band: '', limit: 15 }

const one = (v: LocationQuery[string] | undefined): string => (Array.isArray(v) ? v[0] : v) ?? ''

/** URL query → a valid state; anything unknown falls back to the default. */
export function readBuilder(query: LocationQuery): BuilderState {
  const by = DIMENSIONS.find(d => d.value === one(query.by))?.value ?? DEFAULT_STATE.by
  let measure = MEASURES.find(m => m.value === one(query.measure))?.value ?? DEFAULT_STATE.measure
  if (by === 'band' && !MEASURES.find(m => m.value === measure)!.byBand) measure = 'units'
  const limit = Number(one(query.limit))
  return {
    by,
    measure,
    state: String(one(query.state)),
    band: String(one(query.band)),
    limit: (LIMITS as readonly number[]).includes(limit) ? limit : DEFAULT_STATE.limit,
  }
}

/** State → URL query, leaving defaults out so links stay short. */
export function builderToQuery(s: BuilderState): Record<string, string> {
  const q: Record<string, string> = { by: s.by }
  if (s.measure !== DEFAULT_STATE.measure) q.measure = s.measure
  if (s.state) q.state = s.state
  if (s.band) q.band = s.band
  if (s.limit !== DEFAULT_STATE.limit && isRanked(s.by)) q.limit = String(s.limit)
  return q
}

/** State → API query. */
export function builderApiQuery(s: BuilderState): Record<string, string | number> {
  const q: Record<string, string | number> = { by: s.by, measure: s.measure }
  if (s.state) q.state = s.state
  if (s.band) q.band = s.band
  if (isRanked(s.by)) q.limit = s.limit
  return q
}

export function isRanked(by: BreakdownDimension): boolean {
  return DIMENSIONS.find(d => d.value === by)!.ranked
}

export function measureLabel(m: BreakdownMeasure): string {
  return MEASURES.find(x => x.value === m)!.label
}

export function dimensionLabel(d: BreakdownDimension): string {
  return DIMENSIONS.find(x => x.value === d)!.label
}

export function formatValue(value: number, measure: BreakdownMeasure): string {
  return measure === 'installed_mw' ? formatMw(value) : formatInt(value)
}

/** Display label of a row: title case for places, months spelled out, names as registered. */
export function rowLabel(label: string, by: BreakdownDimension): string {
  if (by === 'month') return formatMonth(label)
  if (by === 'state' || by === 'district') return titleCase(label)
  return label
}

/** One colour per measure, as on the Map (AC blue and DC orange as everywhere). */
export function measureColor(measure: BreakdownMeasure, theme: ChartTheme): string {
  return {
    units: theme.ramps.violet[3]!,
    units_ac: theme.ac,
    units_dc: theme.dc,
    installed_mw: theme.ramps.green[3]!,
    sites: theme.ramps.aqua[3]!,
    licences: theme.categorical[4]!,
  }[measure]
}

export interface BuilderRow {
  label: string
  value: number
  share_pct: number
  other: boolean
}

/** Rows for the chart and table, with "Other" last for ranked dimensions. */
export function builderRows(data: Breakdown | undefined): BuilderRow[] {
  if (!data) return []
  const share = (v: number) => (data.total > 0 ? Math.round((v / data.total) * 1000) / 10 : 0)
  const rows: BuilderRow[] = data.rows.map(r => ({ label: rowLabel(r.label, data.by), value: r.value, share_pct: share(r.value), other: false }))
  if (data.other) {
    const what = data.by === 'holder' ? 'licence holders' : 'districts'
    rows.push({ label: `Other (${formatInt(data.other.groups)} ${what})`, value: data.other.value, share_pct: share(data.other.value), other: true })
  }
  return rows
}

/** Chart height that gives every bar room: about 28 px a row. */
export function builderHeight(data: Breakdown | undefined): number {
  if (!data || data.by === 'month') return 360
  return Math.max(240, builderRows(data).length * 28 + 48)
}

export function builderChart(data: Breakdown | undefined, theme: ChartTheme): EChartsOption {
  const rows = builderRows(data)
  if (!data) return {}
  const color = measureColor(data.measure, theme)
  const fmt = (v: number) => formatValue(v, data.measure)
  const tooltip = {
    backgroundColor: theme.surface,
    borderColor: theme.axis,
    textStyle: { color: theme.text, fontSize: 12 },
    confine: true,
  }

  if (data.by === 'month') {
    return {
      grid: { top: 16, left: 8, right: 32, bottom: 8, containLabel: true },
      tooltip: {
        ...tooltip,
        trigger: 'axis',
        axisPointer: { type: 'line', lineStyle: { color: theme.axis, width: 1 } },
        formatter: (params) => {
          const r = rows[(Array.isArray(params) ? params[0]! : params).dataIndex]!
          return `<strong>${fmt(r.value)}</strong> ${escapeHtml(measureLabel(data.measure).toLowerCase())}<br>${escapeHtml(r.label)}`
        },
      },
      xAxis: {
        type: 'category',
        data: rows.map(r => r.label),
        boundaryGap: false,
        axisLabel: { color: theme.muted, fontSize: 12, hideOverlap: true },
        axisLine: { lineStyle: { color: theme.axis } },
        axisTick: { show: false },
      },
      yAxis: {
        type: 'value',
        minInterval: data.measure === 'installed_mw' ? undefined : 1,
        axisLabel: { color: theme.muted, fontSize: 12, hideOverlap: true, formatter: (v: number) => (data.measure === 'installed_mw' ? `${v}` : formatInt(v)) },
        splitLine: { lineStyle: { color: theme.grid, width: 1, type: 'solid' } },
      },
      series: [{
        name: measureLabel(data.measure),
        type: 'line',
        data: rows.map(r => r.value),
        showSymbol: false,
        symbolSize: 8,
        lineStyle: { width: 2, color, cap: 'round', join: 'round' },
        itemStyle: { color, borderColor: theme.surface, borderWidth: 2 },
        areaStyle: { color, opacity: 0.1 },
      }],
    }
  }

  // Bars: power bands keep band order and take the AC / DC colour of their
  // type; "Other" is grey; everything else takes the measure's colour.
  const barColor = (i: number) => {
    if (rows[i]!.other) return theme.other
    if (data.by === 'band') return data.rows[i]!.label.startsWith('DC') ? theme.dc : theme.ac
    return color
  }

  return {
    grid: { top: 8, left: 8, right: 64, bottom: 8, containLabel: true },
    tooltip: {
      ...tooltip,
      trigger: 'item',
      formatter: (p) => {
        const r = rows[(p as { dataIndex: number }).dataIndex]!
        return `<strong>${fmt(r.value)}</strong> (${formatPct(r.share_pct)})<br>${escapeHtml(r.label)}`
      },
    },
    xAxis: { type: 'value', show: false },
    yAxis: {
      type: 'category',
      data: rows.map(r => r.label),
      inverse: true,
      axisLabel: { color: theme.text, fontSize: 12, width: 240, overflow: 'truncate' },
      axisLine: { lineStyle: { color: theme.axis } },
      axisTick: { show: false },
    },
    series: [{
      name: measureLabel(data.measure),
      type: 'bar',
      barMaxWidth: 24,
      data: rows.map((r, i) => ({ value: r.value, itemStyle: { color: barColor(i), borderRadius: [0, 4, 4, 0] } })),
      label: { show: true, position: 'right', color: theme.text, formatter: p => fmt(p.value as number) },
    }],
  }
}

/** Rows as CSV, for the download button. Values are numbers; labels are quoted. */
export function builderCsv(data: Breakdown | undefined): string {
  if (!data) return ''
  const quote = (s: string) => `"${s.replace(/"/g, '""')}"`
  const head = [dimensionLabel(data.by), measureLabel(data.measure), 'Share (%)'].map(quote).join(',')
  return [head, ...builderRows(data).map(r => [quote(r.label), r.value, r.share_pct].join(','))].join('\n') + '\n'
}
