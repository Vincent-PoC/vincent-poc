// @vitest-environment node
import { describe, expect, it } from 'vitest'
import type { Breakdown, StateTotals } from '~/types/api'
import { LIGHT } from '~/utils/chartTheme'
import { bandMixChart, compareColors, compareRows, growthCompareChart, growthTable, holderCount, nationalTotals, stateFindings } from '~/utils/statePage'

const state = (name: string, ac: number, dc: number, sites = 10, bays = 0): StateTotals => ({
  state: name, sites, licences: sites, units: ac + dc, units_ac: ac, units_dc: dc, dc_share_pct: 0, bays, bays_ac: bays, bays_dc: 0, installed_mw: (ac + dc) / 100,
})
const states = [state('SELANGOR', 80, 20, 40), state('PERAK', 30, 20, 20), state('PERLIS', 5, 0, 5)]
const bd = (by: Breakdown['by'], rows: [string, number][], other: Breakdown['other'] = null): Breakdown => ({
  by, measure: 'units', rows: rows.map(([key, value]) => ({ key, label: key, value })), other, total: rows.reduce((s, [, v]) => s + v, 0) + (other?.value ?? 0),
})

describe('nationalTotals', () => {
  it('adds the states up', () => {
    const n = nationalTotals(states)
    expect(n).toMatchObject({ sites: 65, units: 155, units_ac: 115, units_dc: 40, dc_share_pct: 25.8, installed_mw: 1.55 })
  })
})

describe('holderCount', () => {
  it('counts named and folded-in holders', () => {
    expect(holderCount(bd('holder', [['A', 5], ['B', 3]], { groups: 4, value: 2 }))).toBe(6)
    expect(holderCount(undefined)).toBe(0)
  })
})

describe('stateFindings', () => {
  const perak = states[1]!
  const findings = stateFindings({
    state: perak,
    states,
    holders: bd('holder', [['ACME SDN BHD', 20], ['OTHER SDN BHD', 10]], { groups: 3, value: 20 }),
    districts: bd('district', [['IPOH', 30], ['TAIPING', 20]]),
    months: bd('month', [['2025-06', 2], ['2026-03', 3], ['2026-12', 1], ['2027-02', 9]]),
    asOfMonth: '2026-12',
  })

  it('places the state in the country', () => {
    expect(findings[0]).toBe('Perak has 50 charging units, 32.3% of the national total: the 2nd most of 3 states and federal territories.')
  })
  it('compares its DC share with the country', () => {
    expect(findings[1]).toBe('40.0% of its units are DC fast chargers, more than the 25.8% nationally.')
  })
  it('names the largest holder and counts them all', () => {
    expect(findings[2]).toBe('5 licence holders run chargers here; the largest, ACME SDN BHD, has 20 units (40.0%).')
  })
  it('gives the largest district its share', () => {
    expect(findings[3]).toBe('Ipoh has 60.0% of the state\'s units.')
  })
  it('compares the last 12 months with the 12 before, ignoring later start dates', () => {
    expect(findings[4]).toBe('4 sites started their licence in the last 12 months, 100% more than in the 12 months before.')
  })
  it('gives units per site against the country', () => {
    expect(findings[5]).toBe('On average a site here has 2.5 charging units (2.4 nationally).')
  })
  it('says nothing for a state without units, and skips a single district', () => {
    expect(stateFindings({ state: state('X', 0, 0), states })).toEqual([])
    const one = stateFindings({ state: perak, states, districts: bd('district', [['IPOH', 50]]) })
    expect(one.some(f => f.includes('Ipoh'))).toBe(false)
  })
  it('calls a near-equal DC share about the same', () => {
    const even = stateFindings({ state: state('SELANGOR', 74, 26), states: [state('SELANGOR', 74, 26), state('JOHOR', 75, 25)] })
    expect(even[1]).toBe('26.0% of its units are DC fast chargers, about the same as nationally (25.5%).')
  })
})

describe('compareRows', () => {
  it('formats both states and the country, row by row', () => {
    const rows = compareRows(states[0]!, states[1]!, states, bd('holder', [['A', 1]], { groups: 9, value: 1 }), bd('holder', [['B', 1]]))
    const row = (k: string) => rows.find(r => r.key === k)!
    expect(row('units')).toEqual({ key: 'units', label: 'Charging units', a: '100', b: '50', national: '155' })
    expect(row('share')).toMatchObject({ a: '64.5%', b: '32.3%', national: '100.0%' })
    expect(row('dc_share')).toMatchObject({ a: '20.0%', b: '40.0%', national: '25.8%' })
    expect(row('per_site')).toMatchObject({ a: '2.5', b: '2.5', national: '2.4' })
    expect(row('holders')).toEqual({ key: 'holders', label: 'Licence holders', a: '10', b: '1', national: '—' })
    expect(row('licences').national).toBe('65')
  })

  it('takes the national licence count from the overview: a licence can span two states', () => {
    expect(compareRows(states[0]!, states[1]!, states, undefined, undefined, 60).find(r => r.key === 'licences')!.national).toBe('60')
  })
})

describe('comparison charts', () => {
  it('use two colours that are not the AC/DC pair', () => {
    const [a, b] = compareColors(LIGHT)
    expect([a, b]).toEqual([LIGHT.categorical[0], LIGHT.categorical[2]])
    expect(b).not.toBe(LIGHT.dc)
  })

  it('compares power mix as shares of each state', () => {
    const option = bandMixChart(
      [{ key: 'ac_22', label: 'AC 22 kW', value: 30 }, { key: 'dc_50_89', label: 'DC 50–89 kW', value: 10 }],
      [{ key: 'ac_22', label: 'AC 22 kW', value: 5 }, { key: 'dc_50_89', label: 'DC 50–89 kW', value: 15 }],
      ['Perak', 'Johor'], LIGHT,
    ) as { series: { name: string, data: number[] }[], yAxis: { data: string[] } }
    expect(option.yAxis.data).toEqual(['AC 22 kW', 'DC 50–89 kW'])
    expect(option.series.map(s => [s.name, s.data])).toEqual([['Perak', [75, 25]], ['Johor', [25, 75]]])
  })

  it('adds up sites month by month over both states\' months', () => {
    const option = growthCompareChart(
      [{ key: '2024-01', label: '', value: 2 }, { key: '2024-03', label: '', value: 1 }],
      [{ key: '2024-02', label: '', value: 4 }],
      ['Perak', 'Johor'], LIGHT,
    ) as { series: { data: number[] }[], xAxis: { data: string[] } }
    expect(option.xAxis.data).toHaveLength(3)
    expect(option.series.map(s => s.data)).toEqual([[2, 2, 3], [0, 4, 4]])
  })

  it('tabulates the growth by year', () => {
    expect(growthTable(
      [{ key: '2023-05', label: '', value: 2 }, { key: '2024-03', label: '', value: 1 }],
      [{ key: '2024-02', label: '', value: 4 }],
    )).toEqual([{ year: '2023', a: 2, b: 0 }, { year: '2024', a: 3, b: 4 }])
  })
})
