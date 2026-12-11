import type { EChartsOption } from 'echarts'
import type { ChartTheme, RampHue } from '~/utils/chartTheme'
import type { OperatorRow, PowerBand, StateTotals, TrendPoint } from '~/types/api'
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

/** Top licence holders by charging units, one hue, value at the bar tip. */
export function operatorsChart(rows: OperatorRow[], theme: ChartTheme): EChartsOption {
  return {
    grid: { top: 8, left: 8, right: 48, bottom: 8, containLabel: true },
    tooltip: {
      ...tooltip(theme),
      trigger: 'item',
      formatter: (p) => {
        const r = rows[(p as { dataIndex: number }).dataIndex]!
        return `<strong>${formatInt(r.units)}</strong> units (${formatPct(r.share_pct)})<br>${escapeHtml(r.holder_name)}<br>`
          + `${formatInt(r.sites)} sites · ${formatMw(r.installed_kw / 1000)}`
      },
    },
    xAxis: { ...valueAxis(theme), show: false },
    yAxis: {
      // Company names as registered: title-casing breaks acronyms (EV, BLH).
      ...categoryAxis(theme, rows.map(r => r.holder_name)),
      axisLabel: { ...axisText(theme), color: theme.text, width: 260, overflow: 'truncate' },
    },
    series: [{
      type: 'bar',
      barMaxWidth: BAR_MAX,
      itemStyle: { color: theme.ac, borderRadius: END_RADIUS_H },
      label: { show: true, position: 'right', color: theme.text, formatter: p => formatInt(p.value as number) },
      data: rows.map(r => r.units),
    }],
  }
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

export type MapMetric = 'units' | 'units_ac' | 'units_dc' | 'installed_mw' | 'sites'

/** Each metric has its own hue: AC blue and DC orange as on the Overview, the rest distinct. */
export const MAP_METRICS: Record<MapMetric, { label: string, short: string, format: (v: number) => string, ramp: RampHue }> = {
  units: { label: 'Charging units', short: 'Units', format: formatInt, ramp: 'violet' },
  units_ac: { label: 'AC units', short: 'AC units', format: formatInt, ramp: 'blue' },
  units_dc: { label: 'DC (fast) units', short: 'DC units', format: formatInt, ramp: 'orange' },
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
          + `${formatInt(r.units)} units (AC ${formatInt(r.units_ac)} · DC ${formatInt(r.units_dc)}) · ${formatInt(r.sites)} sites<br>`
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
