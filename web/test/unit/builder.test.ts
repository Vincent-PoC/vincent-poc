import { describe, expect, it } from 'vitest'
import { DARK, LIGHT } from '~/utils/chartTheme'
import { builderApiQuery, builderChart, builderCsv, builderHeight, builderRows, builderToQuery, DEFAULT_STATE, readBuilder } from '~/utils/builder'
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
      .toEqual({ by: 'holder', measure: 'sites', state: 'JOHOR', band: '', limit: 10 })
    expect(readBuilder({ by: 'address', measure: 'bays', limit: '999' })).toEqual(DEFAULT_STATE)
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
