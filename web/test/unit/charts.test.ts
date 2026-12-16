// @vitest-environment node
import { describe, expect, it } from 'vitest'
import { DARK, LIGHT } from '~/utils/chartTheme'
import { MAP_METRICS, MAP_NAME, concentrationChart, concentrationHeight, concentrationRows, mapAccent, operatorsChart, powerBandsChart, stateMapChart, statesChart, trendChart } from '~/utils/charts'
import type { MapMetric } from '~/utils/charts'
import type { OperatorRow, Operators, PowerBand, StateTotals } from '~/types/api'

type Series = { name?: string, data: (number | null)[], itemStyle: { color: string }, barMaxWidth?: number }
type Formatter = (p: unknown) => string

const states: StateTotals[] = [
  { state: 'WILAYAH PERSEKUTUAN', sites: 4, licences: 4, units: 11, units_ac: 7, units_dc: 4, dc_share_pct: 36.4, bays: 11, bays_ac: 7, bays_dc: 4, installed_mw: 0.36 },
  { state: 'JOHOR', sites: 3, licences: 3, units: 4, units_ac: 4, units_dc: 0, dc_share_pct: 0, bays: 4, bays_ac: 4, bays_dc: 0, installed_mw: 0.25 },
]

const series = (option: { series?: unknown }) => option.series as Series[]

describe('statesChart', () => {
  it('stacks AC and DC per state, in API order, with display names', () => {
    const option = statesChart(states, LIGHT)

    expect((option.yAxis as { data: string[] }).data).toEqual(['Wilayah Persekutuan', 'Johor'])
    expect(series(option).map(s => [s.name, s.data])).toEqual([['AC', [7, 4]], ['DC', [4, 0]]])
    expect(series(option).map(s => s.barMaxWidth)).toEqual([24, 24])
  })

  it('follows the colour mode', () => {
    expect(series(statesChart(states, LIGHT)).map(s => s.itemStyle.color)).toEqual([LIGHT.ac, LIGHT.dc])
    expect(series(statesChart(states, DARK)).map(s => s.itemStyle.color)).toEqual([DARK.ac, DARK.dc])
  })

  it('shows totals and the DC share in the tooltip', () => {
    const formatter = (statesChart(states, LIGHT).tooltip as { formatter: Formatter }).formatter

    expect(formatter([{ dataIndex: 0 }])).toContain('<strong>11</strong> units · Wilayah Persekutuan')
    expect(formatter([{ dataIndex: 0 }])).toContain('DC 4 (36.4%)')
  })
})

describe('operatorsChart', () => {
  const rows: OperatorRow[] = [
    { holder_name: '<b>EVIL</b> SDN BHD', sites: 3, units: 8, units_ac: 6, units_dc: 2, installed_kw: 500, share_pct: 27.6 },
  ]

  it('escapes holder names in the tooltip', () => {
    const formatter = (operatorsChart(rows, LIGHT).tooltip as { formatter: Formatter }).formatter

    expect(formatter([{ dataIndex: 0 }])).toContain('&lt;b&gt;EVIL&lt;/b&gt; SDN BHD')
    expect(formatter([{ dataIndex: 0 }])).not.toContain('<b>')
    expect(formatter([{ dataIndex: 0 }])).toContain('AC 6 · DC 2')
  })

  it('stacks AC and DC per holder, with the total at the tip', () => {
    const s = series(operatorsChart(rows, LIGHT))

    expect(s.map(x => x.name)).toEqual(['AC', 'DC'])
    expect(s.map(x => x.data)).toEqual([[6], [2]])
    expect(s[0]!.itemStyle.color).toBe(LIGHT.ac)
    expect(s[1]!.itemStyle.color).toBe(LIGHT.dc)
    expect((s[1] as unknown as { label: { formatter: Formatter } }).label.formatter({ dataIndex: 0 })).toBe('8')
  })
})

describe('concentration', () => {
  const row = (name: string, units: number): OperatorRow => ({ holder_name: name, sites: 1, units, units_ac: units, units_dc: 0, installed_kw: 0, share_pct: 0 })
  const data: Operators = {
    by: 'units',
    total: 100,
    top: [row('A', 30), row('<b>B</b>', 20), row('C', 10), row('D', 8), row('E', 6), row('F', 5), row('G', 4)],
    others: { holders: 40, sites: 10, units: 17, units_ac: 17, units_dc: 0, installed_kw: 0, share_pct: 17 },
  }

  it('keeps the top 5 holders and folds the rest into Other', () => {
    const rows = concentrationRows(data)

    expect(rows.map(r => r.name)).toEqual(['A', '<b>B</b>', 'C', 'D', 'E', 'Other'])
    expect(rows.map(r => r.share_pct)).toEqual([30, 20, 10, 8, 6, 26])
    expect(rows.at(-1)!.holders).toBe(42) // 2 from the top-10 list + the 40 beyond it
    expect(rows.reduce((sum, r) => sum + r.units, 0)).toBe(100)
  })

  it('returns no rows without data', () => {
    expect(concentrationRows(undefined)).toEqual([])
    expect(concentrationRows({ ...data, total: 0 })).toEqual([])
  })

  it('stacks one segment per row, holders in categorical order and Other in grey', () => {
    for (const theme of [LIGHT, DARK]) {
      const s = series(concentrationChart(concentrationRows(data), theme))

      expect(s.map(x => x.name)).toEqual(['A', '<b>B</b>', 'C', 'D', 'E', 'Other'])
      expect(s.slice(0, 5).map(x => x.itemStyle.color)).toEqual(theme.categorical)
      expect(s[5]!.itemStyle.color).toBe(theme.other)
    }
  })

  it('names Other with its holder count and escapes names in the tooltip', () => {
    const formatter = (concentrationChart(concentrationRows(data), LIGHT).tooltip as { formatter: Formatter }).formatter

    expect(formatter({ seriesIndex: 1 })).toContain('&lt;b&gt;B&lt;/b&gt;')
    expect(formatter({ seriesIndex: 5 })).toContain('Other (42 licence holders)')
  })

  it('labels only the wide segments on a phone', () => {
    type Labelled = Series & { label: { show: boolean } }
    const shown = (narrow: boolean) => (series(concentrationChart(concentrationRows(data), LIGHT, narrow)) as Labelled[]).map(x => x.label.show)

    expect(shown(false)).toEqual([true, true, true, true, true, true])
    expect(shown(true)).toEqual([true, true, false, false, false, true]) // 30, 20 and Other 26 are 15 % or more
  })

  it('lists every holder with its units in the legend, and fits its height', () => {
    type Legend = { data: string[], left: string | number, formatter: (n: string) => string, textStyle: { width: number } }
    const rows = concentrationRows(data)
    const wide = concentrationChart(rows, LIGHT).legend as Legend[]
    const phone = concentrationChart(rows, LIGHT, true, 350).legend as Legend[]
    const tablet = concentrationChart(rows, LIGHT, false, 600).legend as Legend[]

    // Two columns side by side on a wide card, one on a phone or narrow card; every name once.
    expect(wide.map(l => l.left)).toEqual(['0%', '50%'])
    expect(wide.flatMap(l => l.data)).toEqual(rows.map(r => r.name))
    expect(phone).toHaveLength(1)
    expect(tablet).toHaveLength(1)
    expect(phone[0]!.data).toEqual(rows.map(r => r.name))
    // The bar labels every share, so the legend leaves it out.
    expect(wide[0]!.formatter('A')).toBe('{units|30 units}{name|A}')
    expect(wide[1]!.formatter('Other')).toBe('{units|26 units}{name|Other (42 licence holders)}')
    // On a phone it gives only the shares the bar has no room for.
    expect(phone[0]!.formatter('A')).toBe('{pct|}{units|30 units}{name|A}')
    expect(phone[0]!.formatter('C')).toBe('{pct|10.0%}{units|10 units}{name|C}')
    // Names are cut to their column, so they never reach the next one.
    expect(wide[0]!.textStyle.width).toBe(500 - 15 - 16)
    expect(phone[0]!.textStyle.width).toBe(350 - 15 - 16)
    expect(concentrationHeight(rows)).toBe(104 + 3 * 22 + 4)
    expect(concentrationHeight(rows, false, 600)).toBe(104 + 6 * 22 + 4)
    expect(concentrationHeight(rows, true)).toBe(104 + 6 * 22 + 4)
  })
})

describe('powerBandsChart', () => {
  it('puts each band in its own type series, keeping band order', () => {
    const bands: PowerBand[] = [
      { key: 'ac_11', type: 'AC', label: '11 kW', units: 10, share_pct: 50 },
      { key: 'dc_over_180', type: 'DC', label: '> 180 kW', units: 10, share_pct: 50 },
    ]
    const option = powerBandsChart(bands, LIGHT)

    expect((option.yAxis as { data: string[] }).data).toEqual(['AC 11 kW', 'DC > 180 kW'])
    expect(series(option).map(s => s.data)).toEqual([[10, null], [null, 10]])
  })
})

describe('trendChart', () => {
  it('plots new sites per month', () => {
    const option = trendChart([{ month: '2024-01', sites: 2, units: 5 }, { month: '2024-02', sites: 0, units: 0 }], LIGHT)

    expect((option.xAxis as { data: string[] }).data).toEqual(['Jan 2024', 'Feb 2024'])
    expect(series(option)[0]!.data).toEqual([2, 0])
  })
})

describe('stateMapChart', () => {
  type MapSeries = { map: string, data: { name: string, value: number }[] }
  type VisualMap = { min: number, max: number, inRange: { color: string[] }, text: string[] }

  it('colours each state by the chosen metric, matched on the data names', () => {
    const option = stateMapChart(states, 'units_dc', LIGHT)
    const s = (option.series as MapSeries[])[0]!

    expect(s.map).toBe(MAP_NAME)
    expect(s.data).toEqual([{ name: 'WILAYAH PERSEKUTUAN', value: 4 }, { name: 'JOHOR', value: 0 }])
    expect((option.visualMap as VisualMap).max).toBe(4)
    expect((option.visualMap as VisualMap).min).toBe(0)
  })

  it('formats the legend for the metric', () => {
    expect((stateMapChart(states, 'installed_mw', LIGHT).visualMap as VisualMap).text).toEqual(['0.4 MW', '0.0 MW'])
  })

  it('gives each metric its own sequential hue, flipped in dark mode', () => {
    const ramp = (metric: MapMetric, theme: typeof LIGHT) => (stateMapChart(states, metric, theme).visualMap as VisualMap).inRange.color
    expect(ramp('units_ac', LIGHT)).toEqual(LIGHT.ramps.blue)
    expect(ramp('units_dc', LIGHT)).toEqual(LIGHT.ramps.orange)
    expect(ramp('units', DARK)).toEqual(DARK.ramps.violet)
    expect(ramp('bays', LIGHT)).toEqual(LIGHT.ramps.magenta)
    const hues = (Object.keys(MAP_METRICS) as MapMetric[]).map(m => ramp(m, LIGHT)[3])
    expect(new Set(hues).size).toBe(hues.length)
    // Dark mode: low values sit near the dark surface, high values are light.
    expect(DARK.ramps.blue[DARK.ramps.blue.length - 1]).toBe(LIGHT.ramps.blue[0])
  })

  it('maps AC units and lets the map zoom and pan', () => {
    const option = stateMapChart(states, 'units_ac', LIGHT)
    const s = (option.series as (MapSeries & { roam: boolean })[])[0]!
    expect(s.roam).toBe(true)
    expect(s.data.map(d => d.value)).toEqual(states.map(r => r.units_ac))
    expect(mapAccent('units_dc', LIGHT)).toBe(LIGHT.ramps.orange[3])
  })

  it('maps charging bays, and names them in every tooltip', () => {
    const option = stateMapChart(states, 'bays', LIGHT)
    expect((option.series as MapSeries[])[0]!.data.map(d => d.value)).toEqual([11, 4])
    expect((option.tooltip as { formatter: Formatter }).formatter({ name: 'JOHOR' })).toContain('4 bays')
  })

  it('escapes names in the tooltip and handles states without data', () => {
    const format = (stateMapChart(states, 'units', LIGHT).tooltip as { formatter: Formatter }).formatter
    expect(format({ name: 'JOHOR' })).toContain('<strong>Johor</strong>')
    expect(format({ name: '<b>X</b>' })).toContain('&lt;b&gt;')
    expect(format({ name: '<b>X</b>' })).toContain('No licences in the data')
  })

  it('does not divide by zero with no data', () => {
    expect((stateMapChart([], 'units', LIGHT).visualMap as VisualMap).max).toBe(1)
  })
})
