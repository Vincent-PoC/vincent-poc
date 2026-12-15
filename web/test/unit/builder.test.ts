import { describe, expect, it } from 'vitest'
import { DARK, LIGHT } from '~/utils/chartTheme'
import { builderApiQuery, builderChart, builderCsv, builderHeight, builderRows, builderToQuery, DEFAULT_STATE, defaultKind, effectiveKind, kindUnavailable, readBuilder } from '~/utils/builder'
import type { Breakdown } from '~/types/api'

type Formatter = (p: unknown) => string

const holders: Breakdown = {
  by: 'holder',
  measure: 'units',
  rows: [{ key: 'A', label: 'A SDN BHD', value: 60 }, { key: 'B', label: '<b>B</b> "SDN"', value: 20 }],
  other: { groups: 3, value: 20 },
  total: 100,
}

describe('URL state', () => {
  it('reads a valid query and falls back on anything unknown', () => {
    expect(readBuilder({})).toEqual(DEFAULT_STATE)
    expect(readBuilder({ by: 'holder', measure: 'sites', limit: '10', state: 'JOHOR' }))
      .toEqual({ by: 'holder', measure: 'sites', state: 'JOHOR', band: '', limit: 10, chart: '' })
    expect(readBuilder({ by: 'address', measure: 'parking', limit: '999' })).toEqual(DEFAULT_STATE)
  })

  it('only allows unit measures for power bands', () => {
    expect(readBuilder({ by: 'band', measure: 'installed_mw' }).measure).toBe('units')
    expect(readBuilder({ by: 'band', measure: 'units_dc' }).measure).toBe('units_dc')
  })

  it('writes short links and sends the limit only for ranked dimensions', () => {
    expect(builderToQuery(DEFAULT_STATE)).toEqual({ by: 'state' })
    expect(builderToQuery({ ...DEFAULT_STATE, by: 'holder', limit: 5, band: 'dc_over_180' })).toEqual({ by: 'holder', band: 'dc_over_180', limit: '5' })
    expect(builderApiQuery({ ...DEFAULT_STATE, limit: 5 })).toEqual({ by: 'state', measure: 'units' })
    expect(builderApiQuery({ ...DEFAULT_STATE, by: 'district', limit: 5 })).toEqual({ by: 'district', measure: 'units', limit: 5 })
  })
})

describe('rows and chart', () => {
  it('adds Other last with shares of the total', () => {
    const rows = builderRows(holders)
    expect(rows.map(r => [r.label, r.share_pct, r.other])).toEqual([
      ['A SDN BHD', 60, false],
      ['<b>B</b> "SDN"', 20, false],
      ['Other (3 licence holders)', 20, true],
    ])
  })

  it('draws bars in the measure colour, Other in grey, names escaped in tooltips', () => {
    for (const theme of [LIGHT, DARK]) {
      const option = builderChart(holders, theme)
      const series = option.series as { type: string, data: { itemStyle: { color: string } }[] }[]
      expect(series[0]!.type).toBe('bar')
      expect(series[0]!.data[0]!.itemStyle.color).toBe(theme.ramps.violet[3])
      expect(series[0]!.data[2]!.itemStyle.color).toBe(theme.other)
    }
    const formatter = (builderChart(holders, LIGHT).tooltip as { formatter: Formatter }).formatter
    expect(formatter({ dataIndex: 1 })).toContain('&lt;b&gt;B&lt;/b&gt;')
  })

  it('colours power bands by AC / DC and draws months as a line', () => {
    const bands: Breakdown = { by: 'band', measure: 'units', rows: [{ key: 'ac_22', label: 'AC 22 kW', value: 5 }, { key: 'dc_over_180', label: 'DC > 180 kW', value: 2 }], other: null, total: 7 }
    const data = (builderChart(bands, LIGHT).series as { data: { itemStyle: { color: string } }[] }[])[0]!.data
    expect(data.map(d => d.itemStyle.color)).toEqual([LIGHT.ac, LIGHT.dc])

    const months: Breakdown = { by: 'month', measure: 'sites', rows: [{ key: '2024-01', label: '2024-01', value: 3 }, { key: '2024-02', label: '2024-02', value: 0 }], other: null, total: 3 }
    const option = builderChart(months, LIGHT)
    expect((option.series as { type: string }[])[0]!.type).toBe('line')
    expect((option.xAxis as { data: string[] }).data).toEqual(['Jan 2024', 'Feb 2024'])
    expect(builderHeight(months)).toBe(360)
  })

  it('gives every bar room and exports quoted CSV', () => {
    expect(builderHeight(holders)).toBe(240) // the minimum
    expect(builderCsv(holders)).toBe('"Licence holder","Charging units","Share (%)"\n"A SDN BHD",60,60\n"<b>B</b> ""SDN""",20,20\n"Other (3 licence holders)",20,20\n')
  })
})

const months: Breakdown = {
  by: 'month',
  measure: 'licences',
  rows: [{ key: '2024-01', label: '2024-01', value: 3 }, { key: '2024-02', label: '2024-02', value: 0 }, { key: '2024-03', label: '2024-03', value: 5 }],
  other: null,
  total: 8,
}

describe('chart types', () => {
  it('keeps the chosen type in the link unless it is the default', () => {
    expect(readBuilder({ by: 'holder', chart: 'share' }).chart).toBe('share')
    expect(readBuilder({ chart: 'pie' }).chart).toBe('')
    expect(builderToQuery({ ...DEFAULT_STATE, chart: 'column' })).toEqual({ by: 'state', chart: 'column' })
    expect(builderToQuery({ ...DEFAULT_STATE, chart: 'bar' })).toEqual({ by: 'state' })
  })

  it('offers a line only over months and a share only for a few additive parts', () => {
    expect(defaultKind('month')).toBe('line')
    expect(defaultKind('state')).toBe('bar')
    expect(kindUnavailable('line', 'state', 'units', 13)).toMatch(/licence start month/)
    expect(kindUnavailable('cumulative', 'month', 'units', 30)).toBeNull()
    expect(kindUnavailable('bar', 'month', 'units', 30)).toMatch(/columns or a line/)
    expect(kindUnavailable('column', 'district', 'units', 31)).toBeNull()
    expect(kindUnavailable('share', 'holder', 'units', 6)).toBeNull()
    expect(kindUnavailable('share', 'holder', 'units', 11)).toMatch(/top 5/)
    expect(kindUnavailable('share', 'state', 'units', 13)).toMatch(/has 13/)
    expect(kindUnavailable('share', 'holder', 'licences', 6)).toMatch(/do not add up/)
    expect(kindUnavailable('share', 'month', 'units', 3)).toMatch(/not parts of a whole/)
  })

  it('falls back to the default when the chosen type does not suit the rows', () => {
    expect(effectiveKind({ ...DEFAULT_STATE, by: 'holder', chart: 'share' }, 6)).toBe('share')
    expect(effectiveKind({ ...DEFAULT_STATE, by: 'holder', chart: 'share' }, 16)).toBe('bar')
    expect(effectiveKind({ ...DEFAULT_STATE, by: 'month', chart: '' }, null)).toBe('line')
  })

  it('draws a running total for the cumulative line', () => {
    const series = (builderChart(months, LIGHT, 'cumulative').series as { data: number[] }[])[0]!
    expect(series.data).toEqual([3, 3, 8])
    expect((builderChart(months, LIGHT, 'line').series as { data: number[] }[])[0]!.data).toEqual([3, 0, 5])
  })

  it('draws columns with rounded tops and a share as one segmented bar', () => {
    const columns = builderChart(holders, LIGHT, 'column') as { xAxis: { type: string }, series: { data: { itemStyle: { borderRadius: number[] } }[] }[] }
    expect(columns.xAxis.type).toBe('category')
    expect(columns.series[0]!.data[0]!.itemStyle.borderRadius).toEqual([4, 4, 0, 0])

    const share = builderChart(holders, DARK, 'share') as { series: { name: string, stack: string, itemStyle: { color: string } }[] }
    expect(share.series.map(s => s.name)).toEqual(['A SDN BHD', '<b>B</b> "SDN"', 'Other (3 licence holders)'])
    expect(share.series.every(s => s.stack === 'share')).toBe(true)
    expect(share.series[0]!.itemStyle.color).toBe(DARK.categorical[0])
    expect(share.series[2]!.itemStyle.color).toBe(DARK.other)
    expect(builderHeight(holders, 'share')).toBe(96 + 3 * 24)
    expect(builderHeight(holders, 'column')).toBe(360)
  })
})
