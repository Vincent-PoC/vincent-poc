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
  bays: number
  bays_ac: number
  bays_dc: number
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
  bays: number
  bays_ac: number
  bays_dc: number
  installed_mw: number
}

export interface OperatorRow {
  holder_name: string
  sites: number
  units: number
  units_ac: number
  units_dc: number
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
    | 'manual_fix'
    | 'row_excluded'
    | 'row_added'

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
  /** Imported units, and the units in the exact-duplicate rows left out: together the source's totals. */
  reconciliation?: {
    imported: { units_ac: number, units_dc: number }
    duplicates: { rows: number, units_ac: number, units_dc: number }
    /** Rows an admin left out: not on this dashboard, counted in Original data. */
    excluded: { rows: number, units_ac: number, units_dc: number }
    /** Rows an admin corrected: units as exported minus as corrected. */
    corrected: { rows: number, units_ac: number, units_dc: number }
    /** Rows an admin added: on this dashboard, not in the export. */
    added: { rows: number, units_ac: number, units_dc: number }
  }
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
  user: { name: string, email: string, role?: AdminRole, permissions?: AdminPage[] }
}

/** owner: the main admin (ADMIN_EMAIL), has every page and manages accounts; admin: the pages it was given. */
export type AdminRole = 'owner' | 'admin'

/** An admin page the main admin can give: Import, Ops. Users and the Audit log are the main admin's. */
export type AdminPage = 'imports' | 'ops' | 'audit' | 'users'

/** An admin account (GET /api/admin/users, main admin only). */
export interface AdminAccount {
  id: number
  name: string
  email: string
  role: AdminRole
  permissions: AdminPage[]
  disabled_at: string | null
  created_at: string | null
}

/** pending: staged, awaiting review; completed: confirmed (the newest is live). */
export type ImportStatus = 'running' | 'pending' | 'completed' | 'rolled_back' | 'discarded' | 'failed'

export interface ImportRun {
  id: number
  filename: string
  status: ImportStatus
  rows_read: number
  rows_imported: number
  issue_counts: Partial<Record<FlagCode, number>> | null
  health_score: number | null
  error: string | null
  started_at: string
  finished_at: string | null
  confirmed_at: string | null
  /** In the history list only: the uploaded file is kept and can be downloaded (last 5 confirmed imports, and a pending one). */
  has_file?: boolean
  /** The live import's corrections and left-out rows, applied again where the row did not change; null when there were none. */
  carried_fixes?: CarriedFixes | null
  /** An edit of the live data: the import it was made from. Null for an uploaded file. */
  edit_of?: number | null
  /** Set when an upload was merged into the live data: the live licences the file does not have were kept. */
  merge?: { from_import: number, kept_licences: number, kept_rows: number } | null
}

export interface CarriedFix {
  kind: 'corrected' | 'excluded' | 'added'
  licence_no: string
  /** The row in the new import: where it was applied, or, not applied, the licence's one row it can still be applied to. */
  source_row?: number
  /** Applied: not applied at first, then applied because the admin chose to. */
  by_admin?: boolean
  /** Corrections: each field's value in the export and the admin's value. */
  fields?: Partial<Record<ImportRowField, { from: string, to: string }>>
  /** Left-out and added rows: the admin's reason. */
  why?: string
  /** Not applied: why not. */
  reason?: string
}

export interface CarriedFixes {
  from_import: number
  applied: CarriedFix[]
  not_applied: CarriedFix[]
}

export interface ImportRunList {
  data: ImportRun[]
  /** roll_back_ids: every kept earlier import a roll-back can restore, newest first (none while one is pending). */
  meta: { live_id: number | null, pending_id: number | null, roll_back_to_id: number | null, roll_back_ids: number[] }
}

export interface LicenceSnapshot {
  licence_no: string
  holder_name: string
  state: string
  rows: number
  units: number
  capacity_kw: number
}

export type LicenceField = 'holder_name' | 'state' | 'rows' | 'units' | 'capacity_kw'

export interface LicenceChange {
  licence_no: string
  changes: { field: LicenceField, before: string | number, after: string | number }[]
}

export type ComparisonTotal = 'rows' | 'licences' | 'units' | 'installed_mw' | 'holders' | 'health_score'

/** A staged import against the import that was live when it was staged. */
export interface ImportComparison {
  against_import_id: number | null
  totals: Record<ComparisonTotal, { before: number | null, after: number | null }>
  states: { state: string, before: number | null, after: number }[]
  licences: { added: number, removed: number, changed: number, unchanged: number }
  added: LicenceSnapshot[]
  removed: LicenceSnapshot[]
  changed: LicenceChange[]
  warnings: { code: string, message: string }[]
}

export interface ImportRunDetail extends ImportRun {
  comparison: ImportComparison | null
}

// CloudOps (GET /api/admin/ops): summaries CI posts after merges and nightly runs.
export type OpsStatus = 'pass' | 'fail' | 'skip' | 'running'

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

// Load test from the Ops page (GET /api/admin/ops/load-test)
export interface OpsLoadTestRun {
  id: number
  event: string
  status: string
  conclusion: string | null
  title: string
  url: string
  created_at: string
}

export interface OpsLoadTest {
  configured: boolean
  min_vus: number
  max_vus: number
  defaults: { load_vus: number, spike_vus: number }
  runs: OpsLoadTestRun[]
  error: string | null
}

// Daily check of ST's website (GET /api/admin/st-check)
export interface StCheck {
  id: number
  status: 'changed' | 'unchanged' | 'failed'
  checked_at: string
  rows: number | null
  against_import_id: number | null
  /** The live data changed since the check: its counts are against an older import. */
  stale: boolean
  /** Its data was reviewed and confirmed: it is the live import. */
  imported: boolean
  licences: { added: number, removed: number, changed: number, unchanged?: number } | null
  error: string | null
  run_url: string | null
  can_review: boolean
}

export interface StCheckInfo {
  can_run: boolean
  latest: StCheck | null
  reviewable: StCheck | null
}

export interface OpsData {
  main: OpsReport | null
  nightly: OpsReport | null
  trend: OpsTrendPoint[]
}

// Chart builder (GET /api/stats/breakdown).
export type BreakdownDimension = 'state' | 'district' | 'holder' | 'band' | 'month'
export type BreakdownMeasure = 'units' | 'units_ac' | 'units_dc' | 'bays' | 'bays_ac' | 'bays_dc' | 'installed_mw' | 'sites' | 'licences'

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

// Audit log (GET /api/admin/audit-logs)
export type AuditActionCode = 'login.succeeded' | 'login.failed' | 'logout' | 'import.staged' | 'import.rejected'
  | 'import.confirmed' | 'import.discarded' | 'import.rolled_back' | 'import.command' | 'import.file_downloaded'
  | 'import.row_edited' | 'import.row_excluded' | 'import.row_added' | 'import.edit_started' | 'import.st_check_started' | 'ops.digest_sent' | 'ops.load_test_started'
  | 'user.created' | 'user.updated' | 'user.password_reset' | 'user.permissions_changed' | 'user.disabled' | 'user.enabled' | 'audit.exported' | 'user.password_changed'

export interface AuditEntry {
  id: number
  occurred_at: string
  action: AuditActionCode
  actor: string | null
  target: string | null
  details: Record<string, string | number | null> | null
  ip: string | null
  user_agent: string | null
}

export interface AuditPage {
  data: AuditEntry[]
  meta: { page: number, per_page: number, total: number, last_page: number, actions: AuditActionCode[] }
}

// Rows of an import with issues (GET /api/admin/imports/{id}/rows), and the
// source values an admin can correct in a pending import.
export type ImportRowField = 'licence_no' | 'holder_name' | 'address' | 'state' | 'district' | 'charger_spec'
  | 'units_ac' | 'units_dc' | 'capacity_kw' | 'validity'

export interface ImportRowIssue {
  code: FlagCode
  message: string
  context: Record<string, unknown> | null
}

export interface ImportRowEntry {
  source_row: number
  site: {
    licence_no: string
    holder_name: string
    state: string
    district: string
    units_ac: number
    units_dc: number
    capacity_kw: number
    spec_kw: number | null
    valid_from: string | null
    valid_to: string | null
  } | null
  values: Record<ImportRowField, string> | null
  issues: ImportRowIssue[]
}

export interface ImportRowsMeta {
  import_id: number
  editable: boolean
  code: FlagCode | null
  /** The search, when rows were found by licence or holder. */
  q: string | null
  /** `all`: every row; `flagged`: rows with an open issue (or the `code`). */
  show?: 'all' | 'flagged'
  page: number
  per_page: number
  total: number
  last_page: number
}

// Daily / weekly operations report (GET /api/admin/ops/digest)
export type OpsDigestPeriod = 'daily' | 'weekly'

export interface OpsDigestCheck {
  key: string
  name: string
  runs: number
  failed: number
  last: 'pass' | 'fail' | null
}

export interface OpsDigest {
  period: OpsDigestPeriod
  from: string
  to: string
  status: 'ok' | 'attention'
  attention: string[]
  runs: { main: number, nightly: number }
  tests: { at: string, commit: string, tests: number, failed: number, coverage_pct: number | null } | null
  performance: {
    nightly_runs: number
    load_p95_ms: { last: number | null, min: number | null, max: number | null }
    load_error_rate_max: number | null
    spike_p95_ms_max: number | null
    k6_failed: number
  }
  checks: OpsDigestCheck[]
  data: {
    live_import: { id: number, filename: string, confirmed_at: string | null, rows_imported: number, health_score: number | null } | null
    uploaded: number
    rejected: number
    confirmed: number
    discarded: number
    rolled_back: number
  }
  admin: { logins: number, failed_logins: number }
  markdown: string
  mail_configured: boolean
}

// Ask the data (GET and POST /api/ask). The answer is AI generated.
export interface AskStatus {
  enabled: boolean
  model: string | null
  daily_limit: number
  used_today: number
  remaining_today: number
}

export interface AskBreakdownArgs {
  by: BreakdownDimension
  measure: BreakdownMeasure
  state: string | null
  band: string | null
  limit: number
}

export type AskQuery
  = | { tool: 'get_breakdown', args: AskBreakdownArgs, result: Breakdown }
    | { tool: 'get_overview', args: Record<string, never>, result: { kpis: Overview, states_not_covered: string[] } }

export interface AskAnswer {
  question: string
  answer: string
  generated: true
  model: string
  cached: boolean
  queries: AskQuery[]
}
