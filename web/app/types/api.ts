// Response shapes of the Laravel API (see api/routes/api.php and /docs/api).

export interface Meta {
  import_id: number | null
  imported_at: string | null
  states_not_covered: string[]
}

export interface ApiResponse<T> {
  data: T
  meta: Meta
}

export interface Overview {
  sites: number
  licences: number
  units: number
  units_ac: number
  units_dc: number
  dc_share_pct: number
  installed_mw: number
  holders: number
  states: number
}

export interface StateTotals {
  state: string
  sites: number
  licences: number
  units: number
  units_ac: number
  units_dc: number
  dc_share_pct: number
  installed_mw: number
}

export interface OperatorRow {
  holder_name: string
  sites: number
  units: number
  installed_kw: number
  share_pct: number
}

export interface Operators {
  by: 'units' | 'kw'
  total: number
  top: OperatorRow[]
  others: Omit<OperatorRow, 'holder_name'> & { holders: number }
}

export interface PowerBand {
  key: string
  type: 'AC' | 'DC'
  label: string
  units: number
  share_pct: number
}

export interface PowerBands {
  bands: PowerBand[]
  banded_units: number
  unbanded_units: number
}

export interface TrendPoint {
  month: string
  sites: number
  units: number
}

export type FlagCode
  = | 'duplicate_licence'
    | 'exact_duplicate'
    | 'spec_unparsed'
    | 'kw_mismatch'
    | 'validity_format_fixed'
    | 'date_invalid'
    | 'licence_prefix_fixed'
    | 'name_alias_applied'

export interface Site {
  id: number
  source_row: number
  licence_no: string
  holder_name: string
  address: string
  state: string
  district: string
  charger_spec: string
  units: number
  units_ac: number
  units_dc: number
  capacity_kw: number
  valid_from: string | null
  valid_to: string | null
  bays_total: number
  bays_ac: number
  bays_dc: number
  flags: FlagCode[]
}

export interface PageMeta extends Meta {
  current_page: number
  per_page: number
  total: number
  last_page: number
}

export interface SitePage {
  data: Site[]
  meta: PageMeta
}

export interface SiteFilterOptions {
  states: string[]
  districts: { state: string, district: string }[]
  holders: { holder_name: string, sites: number }[]
  bands: { key: string, type: 'AC' | 'DC', label: string }[]
}

export interface RuleCount {
  code: FlagCode
  kind: 'fixed' | 'flagged'
  rows: number
  description: string
}

export interface DataQualitySummary {
  health_score: number | null
  rows_read: number
  rows_imported: number
  rules: RuleCount[]
}

export interface Issue {
  id: number
  source_row: number
  code: FlagCode
  message: string
  context: Record<string, unknown> | null
  /** null for exact duplicates, which were not imported */
  site: { id: number, licence_no: string, holder_name: string, state: string } | null
}

export interface IssuePage {
  data: Issue[]
  meta: PageMeta
}

export interface AdminSession {
  token: string
  expires_at: string | null
  user: { name: string, email: string }
}

export interface ImportRun {
  id: number
  filename: string
  status: 'running' | 'completed' | 'failed'
  rows_read: number
  rows_imported: number
  issue_counts: Partial<Record<FlagCode, number>> | null
  health_score: number | null
  error: string | null
  started_at: string
  finished_at: string | null
}
