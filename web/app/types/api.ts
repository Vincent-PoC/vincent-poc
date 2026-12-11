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

// CloudOps (GET /api/admin/ops): summaries CI posts after merges and nightly runs.
export type OpsStatus = 'pass' | 'fail' | 'skip'

export interface OpsSuite {
  tests: number
  failed: number
  skipped?: number | null
  seconds?: number | null
}

export interface OpsK6 {
  passed: boolean
  p95_ms: number | null
  error_rate: number | null
  requests: number | null
  max_vus: number | null
  spike_p95_ms?: number | null
  recovery_p95_ms?: number | null
}

export interface OpsSummary {
  run: { id: number, url: string, commit: string, at: string, conclusion?: string | null }
  tests?: { pest?: OpsSuite | null, vitest?: OpsSuite | null, playwright?: OpsSuite | null, coverage_pct?: number | null } | null
  k6?: { smoke?: OpsK6 | null, load?: OpsK6 | null, spike?: OpsK6 | null, staging_smoke?: OpsK6 | null } | null
  checks?: Partial<Record<'trivy_pr' | 'gitleaks_pr' | 'trivy' | 'composer_audit' | 'gitleaks' | 'staging_health' | 'production_health', OpsStatus | null>> | null
  gitleaks_findings?: number | null
}

export interface OpsReport {
  source: 'main' | 'nightly'
  run_id: number
  run_url: string
  commit: string
  run_at: string
  received_at: string
  summary: OpsSummary
}

export interface OpsTrendPoint {
  run_at: string
  commit: string
  run_url: string
  load_p95_ms: number | null
  load_error_rate: number | null
  spike_p95_ms: number | null
  spike_error_rate: number | null
}

export interface OpsData {
  main: OpsReport | null
  nightly: OpsReport | null
  trend: OpsTrendPoint[]
}

// Chart builder (GET /api/stats/breakdown).
export type BreakdownDimension = 'state' | 'district' | 'holder' | 'band' | 'month'
export type BreakdownMeasure = 'units' | 'units_ac' | 'units_dc' | 'installed_mw' | 'sites' | 'licences'

export interface BreakdownRow {
  key: string
  label: string
  value: number
}

export interface Breakdown {
  by: BreakdownDimension
  measure: BreakdownMeasure
  rows: BreakdownRow[]
  other: { groups: number, value: number } | null
  total: number
}
