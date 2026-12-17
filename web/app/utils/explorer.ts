import type { LocationQuery, LocationQueryRaw } from 'vue-router'
import type { FlagCode } from '~/types/api'
import { DEFAULT_STATS_VIEW, type StatsView } from '~/utils/statsView'

// The Explorer's filters live in the page URL, so a filtered view can be
// shared or linked to (the Map drills down with /explorer?state=...).

export const SORTABLE = ['source_row', 'licence_no', 'holder_name', 'state', 'units', 'capacity_kw', 'valid_from'] as const
export type SortField = typeof SORTABLE[number]

export interface ExplorerFilters {
  q: string
  state: string
  district: string
  holder: string
  band: string
  sort: SortField
  dir: 'asc' | 'desc'
  page: number
}

export const PER_PAGE = 25

export const DEFAULT_FILTERS: ExplorerFilters = {
  q: '', state: '', district: '', holder: '', band: '', sort: 'source_row', dir: 'asc', page: 1,
}

function text(value: LocationQuery[string] | undefined): string {
  const first = Array.isArray(value) ? value[0] : value
  return (first ?? '').trim()
}

/** Read the filters from the route query; anything invalid falls back to the default. */
export function readFilters(query: LocationQuery): ExplorerFilters {
  const sort = text(query.sort)
  const page = Number.parseInt(text(query.page), 10)

  return {
    q: text(query.q),
    state: text(query.state),
    district: text(query.district),
    holder: text(query.holder),
    band: text(query.band),
    sort: (SORTABLE as readonly string[]).includes(sort) ? sort as SortField : 'source_row',
    dir: text(query.dir) === 'desc' ? 'desc' : 'asc',
    page: Number.isFinite(page) && page > 0 ? page : 1,
  }
}

/** The route query for these filters: defaults and empty values are left out. */
export function filtersToQuery(filters: ExplorerFilters): LocationQueryRaw {
  const query: LocationQueryRaw = {}
  for (const key of Object.keys(DEFAULT_FILTERS) as (keyof ExplorerFilters)[]) {
    if (filters[key] !== '' && filters[key] !== DEFAULT_FILTERS[key]) {
      query[key] = String(filters[key])
    }
  }
  return query
}

/** Query string for GET /api/sites. */
export function sitesApiQuery(filters: ExplorerFilters): Record<string, string | number> {
  return { ...filtersToQuery(filters), page: filters.page, per_page: PER_PAGE } as Record<string, string | number>
}

/** Link to the CSV export of every site matching the filters (no paging). */
export function exportUrl(apiBase: string, filters: ExplorerFilters, view: StatsView = DEFAULT_STATS_VIEW): string {
  const query = filtersToQuery({ ...filters, page: 1 })
  const params = new URLSearchParams(query as Record<string, string>)
  params.set('view', view)
  const search = params.toString()
  return `${apiBase.replace(/\/$/, '')}/api/sites/export${search ? `?${search}` : ''}`
}

/** Next sort when a column header is clicked: same column flips direction, a new one starts ascending. */
export function nextSort(filters: ExplorerFilters, field: SortField): Pick<ExplorerFilters, 'sort' | 'dir'> {
  if (filters.sort === field) {
    return { sort: field, dir: filters.dir === 'asc' ? 'desc' : 'asc' }
  }
  return { sort: field, dir: 'asc' }
}

// Cleaning flags, worded for readers. "fixed" flags were repaired during the
// import; the others mark data the dashboard could not fully use.
export const FLAGS: Record<FlagCode, { label: string, fixed: boolean, description: string }> = {
  duplicate_licence: { label: 'Shared licence no.', fixed: false, description: 'This licence number is on more than one row. All rows are kept.' },
  exact_duplicate: { label: 'Exact duplicate', fixed: false, description: 'An identical row was removed; this one was kept.' },
  spec_unparsed: { label: 'Spec unreadable', fixed: false, description: 'The charger description could not be read, so these units are not in the power bands.' },
  kw_mismatch: { label: 'kW mismatch', fixed: false, description: 'The kW in the charger description differs from the installed capacity. The installed capacity is used.' },
  validity_format_fixed: { label: 'Period reformatted', fixed: true, description: 'The licence period was written in a non-standard way and was reformatted.' },
  date_invalid: { label: 'Invalid period', fixed: false, description: 'The licence period could not be read. It is left out of the trend.' },
  licence_prefix_fixed: { label: 'Licence no. fixed', fixed: true, description: 'The licence number was normalised to the standard format.' },
  name_alias_applied: { label: 'Name merged', fixed: true, description: 'A spelling variant of the holder or district name was merged.' },
  manual_fix: { label: 'Corrected by admin', fixed: true, description: 'An admin corrected this row before the import was made live; the cleaning rules ran again on it.' },
  row_excluded: { label: 'Left out by admin', fixed: true, description: 'An admin left this row out of the import before it was made live, with a reason.' },
  row_added: { label: 'Added by admin', fixed: true, description: 'An admin added this row, with a reason. It is not in the Energy Commission export.' },
}
