import type { EChartsOption } from 'echarts'
import type { LocationQuery } from 'vue-router'
import type { ChartTheme } from '~/utils/chartTheme'
import type { Breakdown, BreakdownDimension, BreakdownMeasure } from '~/types/api'
import { escapeHtml, formatInt, formatMonth, formatMw, formatPct, titleCase } from '~/utils/format'

// Chart builder: the choices, their URL form, and the chart for a breakdown.
// The visitor picks the chart type among those that suit the data (a line
// only over months, a share only for a few parts of a whole); by default it
// is a line over months and bars otherwise. No pie and no second axis.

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
  { value: 'bays', label: 'Charging bays', byBand: false },
  { value: 'bays_ac', label: 'AC bays', byBand: false },
  { value: 'bays_dc', label: 'DC bays', byBand: false },
  { value: 'installed_mw', label: 'Installed MW', byBand: false },
  { value: 'sites', label: 'Sites', byBand: false },
  { value: 'licences', label: 'Licences', byBand: false },
]

export const LIMITS = [5, 10, 15, 20, 30] as const

export type ChartKind = 'bar' | 'column' | 'line' | 'cumulative' | 'share'

export const CHART_KINDS: { value: ChartKind, label: string }[] = [
  { value: 'bar', label: 'Bars' },
  { value: 'column', label: 'Columns' },
  { value: 'line', label: 'Line' },
  { value: 'cumulative', label: 'Cumulative line' },
  { value: 'share', label: 'Share of total' },
]

/** A share chart has at most this many parts ("Other" included). */
export const SHARE_MAX_PARTS = 6

export function defaultKind(by: BreakdownDimension): ChartKind {
  return by === 'month' ? 'line' : 'bar'
}

/**
 * Why a chart type does not suit the data, or null when it does. rows is the
 * number of parts shown (with "Other"); unknown until the data loads.
 */
export function kindUnavailable(kind: ChartKind, by: BreakdownDimension, measure: BreakdownMeasure, rows: number | null): string | null {
  const months = by === 'month'
  switch (kind) {
    case 'bar':
      return months ? 'Months read left to right: use columns or a line' : null
    case 'column':
      return null
    case 'line':
    case 'cumulative':
      return months ? null : 'A line joins points in time: only for licence start month'
    case 'share':
      if (months) return 'Months are a series in time, not parts of a whole'
      if (measure === 'licences') return 'A licence can count in more than one group, so the parts do not add up'
      if (rows !== null && rows > SHARE_MAX_PARTS) {
        return isRanked(by) ? `At most ${SHARE_MAX_PARTS} parts: show the top 5` : `At most ${SHARE_MAX_PARTS} parts: this grouping has ${rows}`
      }
      return null
  }
}

/** The chosen type if it suits the data, else the default for the grouping. */
export function effectiveKind(s: BuilderState, rows: number | null): ChartKind {
  return s.chart && !kindUnavailable(s.chart, s.by, s.measure, rows) ? s.chart : defaultKind(s.by)
}

export interface BuilderState {
  by: BreakdownDimension
  measure: BreakdownMeasure
  state: string
  band: string
  limit: number
  /** '' = the default for the grouping. */
  chart: ChartKind | ''
}

export const DEFAULT_STATE: BuilderState = { by: 'state', measure: 'units', state: '', band: '', limit: 15, chart: '' }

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
    chart: CHART_KINDS.find(k => k.value === one(query.chart))?.value ?? '',
  }
}

/** State → URL query, leaving defaults out so links stay short. */
export function builderToQuery(s: BuilderState): Record<string, string> {
  const q: Record<string, string> = { by: s.by }
  if (s.measure !== DEFAULT_STATE.measure) q.measure = s.measure
  if (s.state) q.state = s.state
  if (s.band) q.band = s.band
  if (s.limit !== DEFAULT_STATE.limit && isRanked(s.by)) q.limit = String(s.limit)
  if (s.chart && s.chart !== defaultKind(s.by)) q.chart = s.chart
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
    bays: theme.ramps.magenta[3]!,
    bays_ac: theme.ac,
    bays_dc: theme.dc,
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

/** Chart height: about 28 px a row for horizontal bars. */
export function builderHeight(data: Breakdown | undefined, kind?: ChartKind): number {
  if (!data) return 360
  kind ??= defaultKind(data.by)
  if (kind === 'share') return 84 + builderRows(data).length * 24
  if (kind !== 'bar') return 360
  return Math.max(240, builderRows(data).length * 28 + 48)
}

export function builderChart(data: Breakdown | undefined, theme: ChartTheme, kind?: ChartKind): EChartsOption {
  const rows = builderRows(data)
  if (!data) return {}
  kind ??= defaultKind(data.by)
  const color = measureColor(data.measure, theme)
  const fmt = (v: number) => formatValue(v, data.measure)
  const tooltip = {
    backgroundColor: theme.surface,
    borderColor: theme.axis,
    textStyle: { color: theme.text, fontSize: 12 },
    confine: true,
  }

  if (kind === 'share') return shareChart(rows, data, theme)

  if (kind === 'line' || kind === 'cumulative') {
    const cumulative = kind === 'cumulative'
    let running = 0
    const values = rows.map(r => (cumulative ? (running += r.value) : r.value))
    const what = `${measureLabel(data.measure).toLowerCase()}${cumulative ? ' in total by then' : ''}`
    return {
      grid: { top: 16, left: 8, right: 32, bottom: 8, containLabel: true },
      tooltip: {
        ...tooltip,
        trigger: 'axis',
        axisPointer: { type: 'line', lineStyle: { color: theme.axis, width: 1 } },
        formatter: (params) => {
          const i = (Array.isArray(params) ? params[0]! : params).dataIndex
          return `<strong>${fmt(values[i]!)}</strong> ${escapeHtml(what)}<br>${escapeHtml(rows[i]!.label)}`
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
        data: values,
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

  const itemTooltip = {
    ...tooltip,
    trigger: 'item' as const,
    formatter: (p: unknown) => {
      const r = rows[(p as { dataIndex: number }).dataIndex]!
      return `<strong>${fmt(r.value)}</strong> (${formatPct(r.share_pct)})<br>${escapeHtml(r.label)}`
    },
  }
  const barData = rows.map((r, i) => ({ value: r.value, itemStyle: { color: barColor(i), borderRadius: kind === 'column' ? [4, 4, 0, 0] : [0, 4, 4, 0] } }))

  if (kind === 'column') {
    return {
      grid: { top: 24, left: 8, right: 16, bottom: 8, containLabel: true },
      tooltip: itemTooltip,
      xAxis: {
        type: 'category',
        data: rows.map(r => r.label),
        axisLabel: { color: theme.muted, fontSize: 12, hideOverlap: true, rotate: rows.length > 8 ? 45 : 0, width: 120, overflow: 'truncate' },
        axisLine: { lineStyle: { color: theme.axis } },
        axisTick: { show: false },
      },
      yAxis: {
        type: 'value',
        axisLabel: { color: theme.muted, fontSize: 12, hideOverlap: true, formatter: (v: number) => (data.measure === 'installed_mw' ? `${v}` : formatInt(v)) },
        splitLine: { lineStyle: { color: theme.grid, width: 1, type: 'solid' } },
      },
      series: [{
        name: measureLabel(data.measure),
        type: 'bar',
        barMaxWidth: 32,
        data: barData,
        // Values on top only when there are few columns: never a number on every point.
        label: { show: rows.length <= 15, position: 'top', color: theme.text, fontSize: 12, formatter: p => fmt(p.value as number) },
      }],
    }
  }

  return {
    grid: { top: 8, left: 8, right: 64, bottom: 8, containLabel: true },
    tooltip: itemTooltip,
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
      data: barData,
      label: { show: true, position: 'right', color: theme.text, formatter: p => fmt(p.value as number) },
    }],
  }
}

/**
 * Parts of the total as one segmented bar: categorical colours in fixed order,
 * "Other" grey, a legend with every share, and the share under segments of
 * 10 % or more (as the Overview's market concentration card).
 */
function shareChart(rows: BuilderRow[], data: Breakdown, theme: ChartTheme): EChartsOption {
  const last = rows.length - 1
  const radius = (i: number): number[] => [i === 0 ? 4 : 0, i === last ? 4 : 0, i === last ? 4 : 0, i === 0 ? 4 : 0]
  const color = (i: number) => (rows[i]!.other ? theme.other : theme.categorical[i] ?? theme.other)
  const byName = new Map(rows.map(r => [r.label, r]))
  return {
    grid: { top: 8, left: 0, right: 0, height: 28 },
    legend: {
      top: 64,
      left: 0,
      orient: 'vertical',
      selectedMode: false,
      icon: 'roundRect',
      itemWidth: 12,
      itemHeight: 12,
      textStyle: { color: theme.text, fontSize: 12 },
      formatter: (name: string) => `${name}  ${formatPct(byName.get(name)?.share_pct ?? 0)}`,
    },
    tooltip: {
      backgroundColor: theme.surface,
      borderColor: theme.axis,
      textStyle: { color: theme.text, fontSize: 12 },
      confine: true,
      trigger: 'item',
      formatter: (p) => {
        const r = rows[(p as { seriesIndex: number }).seriesIndex]!
        return `<strong>${formatValue(r.value, data.measure)}</strong> (${formatPct(r.share_pct)})<br>${escapeHtml(r.label)}`
      },
    },
    xAxis: { type: 'value', show: false, max: rows.reduce((sum, r) => sum + r.value, 0) },
    yAxis: { type: 'category', show: false, data: [data.measure] },
    series: rows.map((r, i) => ({
      name: r.label,
      type: 'bar' as const,
      stack: 'share',
      barWidth: 28,
      itemStyle: { color: color(i), borderRadius: radius(i), borderColor: theme.surface, borderWidth: 2 },
      label: { show: r.share_pct >= 10, position: 'bottom' as const, color: theme.text, fontSize: 12, fontWeight: 600, formatter: () => formatPct(r.share_pct) },
      data: [r.value],
    })),
  }
}

/** Rows as CSV, for the download button. Values are numbers; labels are quoted. */
export function builderCsv(data: Breakdown | undefined): string {
  if (!data) return ''
  const quote = (s: string) => `"${s.replace(/"/g, '""')}"`
  const head = [dimensionLabel(data.by), measureLabel(data.measure), 'Share (%)'].map(quote).join(',')
  return [head, ...builderRows(data).map(r => [quote(r.label), r.value, r.share_pct].join(','))].join('\n') + '\n'
}
