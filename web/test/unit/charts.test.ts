// @vitest-environment node
import { describe, expect, it } from 'vitest'
import { DARK, LIGHT } from '~/utils/chartTheme'
import { MAP_NAME, operatorsChart, powerBandsChart, stateMapChart, statesChart, trendChart } from '~/utils/charts'
import type { OperatorRow, PowerBand, StateTotals } from '~/types/api'

type Series = { name?: string, data: (number | null)[], itemStyle: { color: string }, barMaxWidth?: number }
type Formatter = (p: unknown) => string

const states: StateTotals[] = [
  { state: 'WILAYAH PERSEKUTUAN', sites: 4, licences: 4, units: 11, units_ac: 7, units_dc: 4, dc_share_pct: 36.4, installed_mw: 0.36 },
  { state: 'JOHOR', sites: 3, licences: 3, units: 4, units_ac: 4, units_dc: 0, dc_share_pct: 0, installed_mw: 0.25 },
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
    { holder_name: '<b>EVIL</b> SDN BHD', sites: 3, units: 8, installed_kw: 500, share_pct: 27.6 },
  ]

  it('escapes holder names in the tooltip', () => {
    const formatter = (operatorsChart(rows, LIGHT).tooltip as { formatter: Formatter }).formatter

    expect(formatter({ dataIndex: 0 })).toContain('&lt;b&gt;EVIL&lt;/b&gt; SDN BHD')
    expect(formatter({ dataIndex: 0 })).not.toContain('<b>')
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

  it('uses one sequential hue, flipped in dark mode', () => {
    const light = (stateMapChart(states, 'units', LIGHT).visualMap as VisualMap).inRange.color
    const dark = (stateMapChart(states, 'units', DARK).visualMap as VisualMap).inRange.color
    expect(light).toEqual(LIGHT.sequential)
    expect(dark).toEqual(DARK.sequential)
    expect(dark[dark.length - 1]).toBe(light[0])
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
