// @vitest-environment node
import { describe, expect, it } from 'vitest'
import { DEFAULT_FILTERS, exportUrl, filtersToQuery, nextSort, readFilters, sitesApiQuery } from '~/utils/explorer'

describe('explorer filters', () => {
  it('reads filters from the route query', () => {
    expect(readFilters({ state: 'SELANGOR', q: ' tesla ', sort: 'units', dir: 'desc', page: '3' })).toEqual({
      ...DEFAULT_FILTERS, state: 'SELANGOR', q: 'tesla', sort: 'units', dir: 'desc', page: 3,
    })
  })

  it('falls back to defaults for missing or invalid values', () => {
    expect(readFilters({})).toEqual(DEFAULT_FILTERS)
    expect(readFilters({ sort: 'address; drop', dir: 'sideways', page: '-2' })).toEqual(DEFAULT_FILTERS)
    expect(readFilters({ page: 'abc' }).page).toBe(1)
    expect(readFilters({ state: ['PERAK', 'JOHOR'] }).state).toBe('PERAK')
  })

  it('leaves defaults and empty values out of the URL', () => {
    expect(filtersToQuery(DEFAULT_FILTERS)).toEqual({})
    expect(filtersToQuery({ ...DEFAULT_FILTERS, state: 'PERAK', page: 2 })).toEqual({ state: 'PERAK', page: '2' })
  })

  it('round-trips through the URL', () => {
    const filters = { ...DEFAULT_FILTERS, holder: 'GENTARI SDN. BHD.', band: 'dc_over_180', sort: 'capacity_kw' as const, dir: 'desc' as const, page: 4 }
    expect(readFilters(filtersToQuery(filters) as Record<string, string>)).toEqual(filters)
  })

  it('always sends page and per_page to the API', () => {
    expect(sitesApiQuery(DEFAULT_FILTERS)).toEqual({ page: 1, per_page: 25 })
  })

  it('builds the CSV export link without paging', () => {
    expect(exportUrl('http://localhost:8080/', DEFAULT_FILTERS)).toBe('http://localhost:8080/api/sites/export?view=st')
    expect(exportUrl('https://api.test', { ...DEFAULT_FILTERS, q: 'a&b', state: 'PULAU PINANG', page: 5 }, 'cleaned'))
      .toBe('https://api.test/api/sites/export?q=a%26b&state=PULAU+PINANG&view=cleaned')
  })

  it('flips the direction on the same column, starts ascending on a new one', () => {
    expect(nextSort(DEFAULT_FILTERS, 'units')).toEqual({ sort: 'units', dir: 'asc' })
    expect(nextSort({ ...DEFAULT_FILTERS, sort: 'units' }, 'units')).toEqual({ sort: 'units', dir: 'desc' })
    expect(nextSort({ ...DEFAULT_FILTERS, sort: 'units', dir: 'desc' }, 'units')).toEqual({ sort: 'units', dir: 'asc' })
  })
})
