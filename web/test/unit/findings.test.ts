// @vitest-environment node
import { describe, expect, it } from 'vitest'
import { keyFindings, monthsBefore } from '~/utils/findings'
import type { Operators, PowerBand, StateTotals, TrendPoint } from '~/types/api'

const state = (name: string, ac: number, dc: number): StateTotals => ({
  state: name, sites: 1, licences: 1, units: ac + dc, units_ac: ac, units_dc: dc, dc_share_pct: 0, bays: 0, bays_ac: 0, bays_dc: 0, installed_mw: 0,
})
const states = [
  state('KUALA LUMPUR', 40, 20), state('SELANGOR', 30, 10), state('PUTRAJAYA', 5, 0),
  state('JOHOR', 10, 5), state('PERLIS', 2, 0), state('KELANTAN', 3, 1), state('TERENGGANU', 4, 0),
]
const operators: Operators = {
  by: 'units',
  total: 130,
  top: [{ holder_name: 'BIG SDN BHD', sites: 12, units: 50, units_ac: 40, units_dc: 10, installed_kw: 0, share_pct: 38.5 }],
  others: { holders: 9, sites: 30, units: 80, units_ac: 60, units_dc: 20, installed_kw: 0, share_pct: 61.5 },
}
const band = (key: string, type: 'AC' | 'DC', units: number): PowerBand => ({ key, type, label: key, units, share_pct: 0 })
const bands = [band('ac_22', 'AC', 60), band('ac_11', 'AC', 20), band('dc_under_50', 'DC', 5), band('dc_50_89', 'DC', 10), band('dc_over_180', 'DC', 5)]
const trend: TrendPoint[] = [
  { month: '2025-06', sites: 10, units: 20 }, // in the 12 months before
  { month: '2026-01', sites: 15, units: 30 }, // in the last 12 months
  { month: '2026-12', sites: 5, units: 10 },
  { month: '2027-03', sites: 99, units: 99 }, // starts after the import: left out
]

const findings = () => keyFindings({ states, operators, bands, trend, asOfMonth: '2026-12' })
const byKey = (key: string) => findings().find(f => f.key === key)!

describe('keyFindings', () => {
  it('gives the Klang Valley share of all units and of DC', () => {
    // KL + Selangor + Putrajaya = 105 of 130 units, 30 of 36 DC
    expect(byKey('klang-valley').text).toBe('Kuala Lumpur, Selangor and Putrajaya have 80.8% of all charging units and 83.3% of the DC fast chargers.')
  })

  it('names the three states with the fewest units and those without DC', () => {
    const f = byKey('thin-coverage')
    expect(f.text).toBe('Perlis, Kelantan and Terengganu have 10 units between them (7.7%). Putrajaya, Perlis and Terengganu have no DC fast charger at all.')
    expect(f.to).toEqual({ path: '/explorer', query: { state: 'PERLIS' } })
  })

  it('names the largest holder with its share and links to its sites', () => {
    const f = byKey('largest-holder')
    expect(f.text).toBe('The largest licence holder, BIG SDN BHD, runs 50 units (38.5%) at 12 sites; the other 9 holders share the rest.')
    expect(f.to).toEqual({ path: '/explorer', query: { holder: 'BIG SDN BHD' } })
  })

  it('gives the share of DC of 50 kW or more and the most common charger', () => {
    expect(byKey('high-power').text).toBe('Only 15.0% of the units are DC chargers of 50 kW or more; the most common charger is 22 kW AC (60.0%).')
  })

  it('compares the last 12 months with the 12 before, ignoring later start dates', () => {
    expect(byKey('growth').text).toBe('20 sites started their licence from Jan 2026 to Dec 2026, 100% more than in the 12 months before.')
  })

  it('names the state outside the Klang Valley with the highest DC share', () => {
    const withPahang = [...states, state('PAHANG', 20, 40)]
    const f = keyFindings({ states: withPahang, operators, bands, trend, asOfMonth: '2026-12' }).find(x => x.key === 'dc-share')!
    // Pahang 40 of 60 units; nationally 76 of 190
    expect(f.text).toBe('Pahang has the highest share of DC fast chargers: 66.7% of its units, against 40.0% nationally.')
    expect(f.to).toEqual({ path: '/explorer', query: { state: 'PAHANG' } })
  })

  it('skips the DC share when the leader is in the Klang Valley', () => {
    // KL leads with 20 of 60; states under 50 units are not ranked
    expect(byKey('dc-share')).toBeUndefined()
  })

  it('gives the units and bays of the average site', () => {
    expect(byKey('per-site').text).toBe('On average, a site has 18.6 charging units.')
    const withBays = states.map(r => ({ ...r, sites: 2, bays: 3 }))
    const f = keyFindings({ states: withBays, operators, bands, trend, asOfMonth: '2026-12' }).find(x => x.key === 'per-site')!
    expect(f.text).toBe('On average, a site has 9.3 charging units and 1.5 parking bays.')
  })

  it('says nothing it cannot work out', () => {
    expect(keyFindings({ states: [], operators: undefined, bands: [], trend: [], asOfMonth: undefined })).toEqual([])
  })

  it('counts months back across years', () => {
    expect(monthsBefore('2026-12', 11)).toBe('2026-01')
    expect(monthsBefore('2026-01', 1)).toBe('2025-12')
    expect(monthsBefore('2026-03', 23)).toBe('2024-04')
  })
})
