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
