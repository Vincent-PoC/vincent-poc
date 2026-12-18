import type { EChartsOption } from 'echarts'
import type { ChartTheme, RampHue } from '~/utils/chartTheme'
import type { OperatorRow, Operators, PowerBand, StateTotals, TrendPoint } from '~/types/api'
import { escapeHtml, formatInt, formatMonth, formatMw, formatPct, titleCase } from '~/utils/format'

// ECharts options for the Overview charts. Pure functions of data + theme, so
// they are unit tested without rendering. Mark specs follow the dataviz rules:
// bars at most 24 px thick with a 4 px rounded end and a square baseline, 2 px
// lines, solid hairline grid, text in text colours only.

const BAR_MAX = 24
const END_RADIUS_H: [number, number, number, number] = [0, 4, 4, 0]

function axisText(theme: ChartTheme) {
  return { color: theme.muted, fontSize: 12 }
}

function tooltip(theme: ChartTheme): EChartsOption['tooltip'] {
  return {
    backgroundColor: theme.surface,
    borderColor: theme.axis,
    textStyle: { color: theme.text, fontSize: 12 },
    confine: true,
  }
}

function legend(theme: ChartTheme): EChartsOption['legend'] {
  return { top: 0, left: 0, icon: 'rect', itemWidth: 10, itemHeight: 10, textStyle: { color: theme.muted } }
}

function valueAxis(theme: ChartTheme) {
  return {
    type: 'value' as const,
    axisLabel: { ...axisText(theme), hideOverlap: true, formatter: (v: number) => formatInt(v) },
    splitLine: { lineStyle: { color: theme.grid, width: 1, type: 'solid' as const } },
  }
}

function categoryAxis(theme: ChartTheme, data: string[]) {
  return {
    type: 'category' as const,
    data,
    inverse: true, // first row at the top
    axisLabel: { ...axisText(theme), color: theme.text },
    axisLine: { lineStyle: { color: theme.axis } },
    axisTick: { show: false },
  }
}

/** Charging units per state, AC and DC stacked, largest state first. */
export function statesChart(rows: StateTotals[], theme: ChartTheme): EChartsOption {
  const names = rows.map(r => titleCase(r.state))
  const segment = (color: string, radius: number[]) => ({
    color,
    borderRadius: radius,
    borderColor: theme.surface, // 2 px surface gap between AC and DC
    borderWidth: 1,
  })

  return {
    grid: { top: 32, left: 8, right: 16, bottom: 8, containLabel: true },
    legend: legend(theme),
    tooltip: {
      ...tooltip(theme),
      trigger: 'axis',
      axisPointer: { type: 'shadow' },
      formatter: (params) => {
        const index = (Array.isArray(params) ? params[0]! : params).dataIndex
        const r = rows[index]!
        return `<strong>${formatInt(r.units)}</strong> units · ${escapeHtml(titleCase(r.state))}<br>`
          + `AC ${formatInt(r.units_ac)} · DC ${formatInt(r.units_dc)} (${formatPct(r.dc_share_pct)})`
      },
    },
    xAxis: valueAxis(theme),
    yAxis: categoryAxis(theme, names),
    series: [
      { name: 'AC', type: 'bar', stack: 'units', barMaxWidth: BAR_MAX, itemStyle: segment(theme.ac, [0, 0, 0, 0]), data: rows.map(r => r.units_ac) },
      { name: 'DC', type: 'bar', stack: 'units', barMaxWidth: BAR_MAX, itemStyle: segment(theme.dc, END_RADIUS_H), data: rows.map(r => r.units_dc) },
    ],
  }
}

/** Top licence holders by charging units, AC and DC stacked, the total at the bar tip. */
export function operatorsChart(rows: OperatorRow[], theme: ChartTheme): EChartsOption {
  const segment = (color: string, radius: number[]) => ({ color, borderRadius: radius, borderColor: theme.surface, borderWidth: 1 })
  return {
    grid: { top: 32, left: 8, right: 48, bottom: 8, containLabel: true },
    legend: legend(theme),
    tooltip: {
      ...tooltip(theme),
      trigger: 'axis',
      axisPointer: { type: 'shadow' },
      formatter: (params) => {
        const r = rows[(Array.isArray(params) ? params[0]! : params).dataIndex]!
        return `<strong>${formatInt(r.units)}</strong> units (${formatPct(r.share_pct)})<br>${escapeHtml(r.holder_name)}<br>`
          + `AC ${formatInt(r.units_ac)} · DC ${formatInt(r.units_dc)}<br>`
          + `${formatInt(r.sites)} sites · ${formatMw(r.installed_kw / 1000)}`
      },
    },
    xAxis: { ...valueAxis(theme), show: false },
    yAxis: {
      // Company names as registered: title-casing breaks acronyms (EV, BLH).
      ...categoryAxis(theme, rows.map(r => r.holder_name)),
      axisLabel: { ...axisText(theme), color: theme.text, width: 260, overflow: 'truncate' },
    },
    series: [
      { name: 'AC', type: 'bar', stack: 'units', barMaxWidth: BAR_MAX, itemStyle: segment(theme.ac, [0, 0, 0, 0]), data: rows.map(r => r.units_ac) },
      {
        name: 'DC',
        type: 'bar',
        stack: 'units',
        barMaxWidth: BAR_MAX,
        itemStyle: segment(theme.dc, END_RADIUS_H),
        // The holder's total at the tip of the stack, in text colour.
        label: { show: true, position: 'right', color: theme.text, formatter: p => formatInt(rows[p.dataIndex]!.units) },
        data: rows.map(r => r.units_dc),
      },
    ],
  }
}

export interface ShareRow {
  name: string
  units: number
  share_pct: number
  /** Licence holders behind the row: 1 for a named holder, the rest for "Other". */
  holders: number
}

/** Top-n licence holders by units plus one "Other" row, as shares of all units. */
export function concentrationRows(data: Operators | undefined, n = 5): ShareRow[] {
  if (!data || data.total <= 0) return []
  const top = data.top.slice(0, n)
  const share = (units: number) => Math.round((units / data.total) * 1000) / 10
  const rows: ShareRow[] = top.map(r => ({ name: r.holder_name, units: r.units, share_pct: share(r.units), holders: 1 }))
  const otherUnits = data.total - top.reduce((sum, r) => sum + r.units, 0)
  const otherHolders = data.top.length - top.length + data.others.holders
  if (otherUnits > 0) rows.push({ name: 'Other', units: otherUnits, share_pct: share(otherUnits), holders: otherHolders })
  return rows
}

/**
 * Market concentration: one horizontal bar of all units, split into the top
 * holders and "Other" (part-to-whole, so a segmented bar rather than a pie).
 * Each segment is labelled with its share; the legend names every segment
 * with its units, so identity never rests on colour alone, and repeats the
 * share only for a segment too narrow for its label (on a phone).
 * `narrow`: a phone-width card, where only wide segments get a label.
 * `width`: the chart's width in px, so names are cut to fit their column and
 * never run into the next one.
 */
export function concentrationChart(rows: ShareRow[], theme: ChartTheme, narrow = false, width = CONCENTRATION_WIDTH): EChartsOption {
  const color = (i: number) => (rows[i]!.name === 'Other' ? theme.other : theme.categorical[i] ?? theme.other)
  const last = rows.length - 1
  const radius = (i: number): number[] => [i === 0 ? 4 : 0, i === last ? 4 : 0, i === last ? 4 : 0, i === 0 ? 4 : 0]
  const byName = new Map(rows.map(r => [r.name, r]))
  const labelled = (r: ShareRow) => !narrow || r.share_pct >= CONCENTRATION_LABEL_MIN
  const columns = legendColumns(rows, narrow, width)
  const anyUnlabelled = rows.some(r => !labelled(r))
  // The whole row (units, share, name) is cut to its column less the swatch
  // and a gutter, so a long name ends in an ellipsis before the next column.
  const textWidth = Math.max(120, Math.floor(width / columns.length) - 15 - 16)
  const legendText = { color: theme.muted, overflow: 'truncate' as const, width: textWidth }
  // A bracket over the named holders with their combined share: the card's point.
  const total = rows.reduce((sum, r) => sum + r.units, 0)
  const named = rows.filter(r => r.name !== 'Other')
  const namedShare = named.reduce((sum, r) => sum + r.share_pct, 0)
  const bracketEnd = total > 0 ? Math.max(0, Math.round(named.reduce((sum, r) => sum + r.units, 0) / total * width) - 2) : 0
  const bracket = named.length && named.length < rows.length
    ? [
        // Centred over the bracket.
        { type: 'text' as const, x: Math.max(bracketEnd / 2, 90), y: 0, silent: true, style: { text: `Top ${named.length} licence holders: ${formatPct(namedShare)}`, fill: theme.text, font: '600 12px sans-serif', align: 'center' as const } },
        { type: 'polyline' as const, silent: true, shape: { points: [[0.5, CONCENTRATION_BAR_TOP - 4], [0.5, CONCENTRATION_BAR_TOP - 9], [bracketEnd, CONCENTRATION_BAR_TOP - 9], [bracketEnd, CONCENTRATION_BAR_TOP - 4]] }, style: { stroke: theme.muted, lineWidth: 1, fill: 'none' } },
      ]
    : []

  return {
    grid: { top: CONCENTRATION_BAR_TOP, left: 0, right: 0, height: CONCENTRATION_BAR },
    // A hairline between the bar (with its labels) and the legend under it.
    graphic: [...bracket, { type: 'rect', left: 0, top: CONCENTRATION_LEGEND_TOP - CONCENTRATION_LEGEND_GAP, silent: true, shape: { width: 4000, height: 1 }, style: { fill: theme.grid } }],
    // One row per holder: units first (a fixed column), then the name, cut to
    // what is left of the column. Wide cards split the rows into two columns.
    legend: columns.map((names, col, all) => ({
      ...legend(theme),
      top: CONCENTRATION_LEGEND_TOP,
      left: all.length > 1 ? `${col * 50}%` : 0,
      orient: 'vertical' as const,
      // No padding of its own, so the chart's height (concentrationHeight) is the legend's.
      padding: 0,
      itemGap: 8,
      selectedMode: false,
      data: names,
      textStyle: {
        ...legendText,
        rich: {
          pct: { width: 48, fontWeight: 600, color: theme.text },
          units: { width: 88, color: theme.muted },
          name: { color: theme.text },
        },
      },
      formatter: (name: string) => {
        const r = byName.get(name)
        if (!r) return name
        const who = r.name === 'Other' ? `Other (${formatInt(r.holders)} licence holders)` : r.name
        const share = anyUnlabelled ? `{pct|${labelled(r) ? '' : formatPct(r.share_pct)}}` : ''
        return `${share}{units|${formatInt(r.units)} units}{name|${who}}`
      },
    })),
    tooltip: {
      ...tooltip(theme),
      trigger: 'item',
      formatter: (p) => {
        const r = rows[(p as { seriesIndex: number }).seriesIndex]!
        const who = r.name === 'Other' ? `Other (${formatInt(r.holders)} licence holders)` : escapeHtml(r.name)
        return `<strong>${formatInt(r.units)}</strong> units (${formatPct(r.share_pct)})<br>${who}`
      },
    },
    xAxis: { type: 'value', show: false, max: rows.reduce((sum, r) => sum + r.units, 0) },
    yAxis: { type: 'category', show: false, data: ['units'] },
    series: rows.map((r, i) => ({
      name: r.name,
      type: 'bar' as const,
      stack: 'share',
      barWidth: CONCENTRATION_BAR,
      // A 2 px surface gap between segments.
      itemStyle: { color: color(i), borderRadius: radius(i), borderColor: theme.surface, borderWidth: 2 },
      // A share under every segment; on a phone only under the wide ones
      // (the legend then gives the others').
      label: {
        show: labelled(r),
        position: 'bottom' as const,
        distance: 8,
        color: theme.text,
        fontSize: 12,
        fontWeight: 600,
        formatter: () => formatPct(r.share_pct),
      },
      data: [r.units],
    })),
  }
}

/** Chart width assumed until the card is measured (a full-width card on a laptop). */
export const CONCENTRATION_WIDTH = 1000

/** The bar: its top (under the bracket), its thickness, and where the legend starts. */
const CONCENTRATION_BAR_TOP = 30
const CONCENTRATION_BAR = 28
const CONCENTRATION_LEGEND_TOP = 114

/**
 * From the hairline down to the legend: as much as there is under the legend
 * (the rest of the chart's height and the card's padding), so the legend sits
 * evenly between the two lines.
 */
const CONCENTRATION_LEGEND_GAP = 27

/** On a phone, segments under this share have no label of their own. */
const CONCENTRATION_LABEL_MIN = 15

/** Two legend columns need this much width; below it, one column. */
const TWO_COLUMNS_MIN = 640

/** Legend names per column: one column on a phone or a narrow card, two on a wider one. */
function legendColumns(rows: ShareRow[], narrow: boolean, width = CONCENTRATION_WIDTH): string[][] {
  const names = rows.map(r => r.name)
  if (narrow || width < TWO_COLUMNS_MIN || names.length < 2) return [names]
  const half = Math.ceil(names.length / 2)
  return [names.slice(0, half), names.slice(half)]
}

/** Height that fits the bar, its labels and the legend rows (one or two columns). */
export function concentrationHeight(rows: ShareRow[], narrow = false, width = CONCENTRATION_WIDTH): number {
  return CONCENTRATION_LEGEND_TOP + Math.max(...legendColumns(rows, narrow, width).map(c => c.length), 0) * 22 - 6
}

/** Units per power band, in band order (ordered categories), AC and DC told apart by colour and legend. */
export function powerBandsChart(bands: PowerBand[], theme: ChartTheme): EChartsOption {
  const names = bands.map(b => `${b.type} ${b.label}`)
  const series = (type: 'AC' | 'DC', color: string) => ({
    name: type,
    type: 'bar' as const,
    stack: 'band', // one bar per row: the other type is null
    barMaxWidth: BAR_MAX,
    itemStyle: { color, borderRadius: END_RADIUS_H },
    label: { show: true, position: 'right' as const, color: theme.text, formatter: (p: { value: unknown }) => formatInt(p.value as number) },
    data: bands.map(b => (b.type === type ? b.units : null)),
  })

  return {
    grid: { top: 32, left: 8, right: 48, bottom: 8, containLabel: true },
    legend: legend(theme),
    tooltip: {
      ...tooltip(theme),
      trigger: 'item',
      formatter: (p) => {
        const b = bands[(p as { dataIndex: number }).dataIndex]!
        return `<strong>${formatInt(b.units)}</strong> units (${formatPct(b.share_pct)})<br>${b.type} ${escapeHtml(b.label)}`
      },
    },
    xAxis: { ...valueAxis(theme), show: false },
    yAxis: categoryAxis(theme, names),
    series: [series('AC', theme.ac), series('DC', theme.dc)],
  }
}

/** New licences per month (by validity start date): one series, line with a light area wash. */
export function trendChart(points: TrendPoint[], theme: ChartTheme): EChartsOption {
  return {
    grid: { top: 16, left: 8, right: 32, bottom: 8, containLabel: true }, // room for the last month label
    tooltip: {
      ...tooltip(theme),
      trigger: 'axis',
      axisPointer: { type: 'line', lineStyle: { color: theme.axis, width: 1 } },
      formatter: (params) => {
        const p = points[(Array.isArray(params) ? params[0]! : params).dataIndex]!
        return `<strong>${formatInt(p.sites)}</strong> new sites · ${formatInt(p.units)} units<br>${formatMonth(p.month)}`
      },
    },
    xAxis: {
      type: 'category',
      data: points.map(p => formatMonth(p.month)),
      boundaryGap: false,
      axisLabel: { ...axisText(theme), hideOverlap: true },
      axisLine: { lineStyle: { color: theme.axis } },
      axisTick: { show: false },
    },
    yAxis: { ...valueAxis(theme), minInterval: 1 },
    series: [{
      name: 'New sites',
      type: 'line',
      data: points.map(p => p.sites),
      showSymbol: false,
      symbolSize: 8,
      lineStyle: { width: 2, color: theme.ac, cap: 'round', join: 'round' },
      itemStyle: { color: theme.ac, borderColor: theme.surface, borderWidth: 2 },
      areaStyle: { color: theme.ac, opacity: 0.1 },
    }],
  }
}

export const MAP_NAME = 'peninsular-malaysia'

export type MapMetric = 'units' | 'units_ac' | 'units_dc' | 'bays' | 'installed_mw' | 'sites'

/** Each metric has its own hue: AC blue and DC orange as on the Overview, the rest distinct. */
export const MAP_METRICS: Record<MapMetric, { label: string, short: string, format: (v: number) => string, ramp: RampHue }> = {
  units: { label: 'Charging units', short: 'Units', format: formatInt, ramp: 'violet' },
  units_ac: { label: 'AC units', short: 'AC units', format: formatInt, ramp: 'blue' },
  units_dc: { label: 'DC (fast) units', short: 'DC units', format: formatInt, ramp: 'orange' },
  bays: { label: 'Charging bays', short: 'Bays', format: formatInt, ramp: 'magenta' },
  installed_mw: { label: 'Installed capacity', short: 'Capacity', format: formatMw, ramp: 'green' },
  sites: { label: 'Sites', short: 'Sites', format: formatInt, ramp: 'aqua' },
}

/** The ramp colour used for bars beside the map (the ranking): a strong mid step. */
export function mapAccent(metric: MapMetric, theme: ChartTheme): string {
  return theme.ramps[MAP_METRICS[metric].ramp][3]!
}

/**
 * Choropleth of Peninsular Malaysia, one sequential hue per metric, darker = more
 * (lighter = more in dark mode). Zoom with the wheel or a pinch, drag to move. States are drawn with surface-coloured borders; the
 * hover state only thickens the border so the fill keeps its meaning.
 */
export function stateMapChart(rows: StateTotals[], metric: MapMetric, theme: ChartTheme): EChartsOption {
  const { label, format } = MAP_METRICS[metric]
  const byState = new Map(rows.map(r => [r.state, r]))
  const max = Math.max(0, ...rows.map(r => r[metric]))

  return {
    tooltip: {
      ...tooltip(theme),
      trigger: 'item',
      formatter: (params) => {
        const p = Array.isArray(params) ? params[0]! : params
        const r = byState.get(p.name)
        if (!r) return `${escapeHtml(titleCase(p.name))}<br>No licences in the data`
        return `<strong>${escapeHtml(titleCase(r.state))}</strong><br>`
          + `${label}: <strong>${format(r[metric])}</strong><br>`
          + `${formatInt(r.units)} units (AC ${formatInt(r.units_ac)} · DC ${formatInt(r.units_dc)}) · ${formatInt(r.bays)} bays · ${formatInt(r.sites)} sites<br>`
          + `<span style="color:${theme.muted}">Click to see these sites</span>`
      },
    },
    visualMap: {
      type: 'continuous',
      min: 0,
      max: max || 1,
      left: 0,
      bottom: 0,
      itemWidth: 12,
      itemHeight: 120,
      calculable: false,
      inRange: { color: theme.ramps[MAP_METRICS[metric].ramp] },
      text: [format(max), format(0)],
      formatter: (value: unknown) => format(Number(value)),
      textStyle: { color: theme.muted, fontSize: 12 },
    },
    series: [{
      name: label,
      type: 'map',
      map: MAP_NAME,
      roam: true,
      scaleLimit: { min: 1, max: 12 },
      layoutCenter: ['55%', '50%'],
      layoutSize: '95%',
      aspectScale: 1,
      selectedMode: false,
      label: { show: false },
      itemStyle: { borderColor: theme.surface, borderWidth: 1, areaColor: theme.grid },
      emphasis: {
        label: { show: false },
        itemStyle: { areaColor: 'inherit' as unknown as string, borderColor: theme.text, borderWidth: 2 },
      },
      data: rows.map(r => ({ name: r.state, value: r[metric] })),
    }],
  }
}
