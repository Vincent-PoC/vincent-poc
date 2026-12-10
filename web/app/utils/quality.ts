import type { LocationQuery } from 'vue-router'
import type { FlagCode, RuleCount } from '~/types/api'
import { FLAGS } from '~/utils/explorer'

export const ISSUE_CODES = Object.keys(FLAGS) as FlagCode[]

/** Totals shown above the rule list. */
export function ruleTotals(rules: RuleCount[], rowsRead: number, rowsImported: number) {
  const sum = (kind: RuleCount['kind']) => rules.filter(r => r.kind === kind).reduce((total, r) => total + r.rows, 0)
  return {
    flagged: sum('flagged'),
    fixed: sum('fixed'),
    removed: Math.max(rowsRead - rowsImported, 0),
  }
}

/** Rules split into the two groups the page shows, largest first; each with its bar length (% of the largest rule). */
export function ruleGroups(rules: RuleCount[]) {
  const max = Math.max(1, ...rules.map(r => r.rows))
  const group = (kind: RuleCount['kind']) => rules
    .filter(r => r.kind === kind)
    .sort((a, b) => b.rows - a.rows)
    .map(r => ({ ...r, pct: (r.rows / max) * 100 }))
  return { flagged: group('flagged'), fixed: group('fixed') }
}

/** Issue list filter from the URL: `?code=` (a known code only) and `?page=`. */
export function readIssueQuery(query: LocationQuery): { code: FlagCode | '', page: number } {
  const first = (v: LocationQuery[string] | undefined) => ((Array.isArray(v) ? v[0] : v) ?? '').trim()
  const code = first(query.code)
  const page = Number.parseInt(first(query.page), 10)
  return {
    code: (ISSUE_CODES as string[]).includes(code) ? code as FlagCode : '',
    page: Number.isFinite(page) && page > 0 ? page : 1,
  }
}
