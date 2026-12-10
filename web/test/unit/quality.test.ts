// @vitest-environment node
import { describe, expect, it } from 'vitest'
import type { RuleCount } from '~/types/api'
import { readIssueQuery, ruleGroups, ruleTotals } from '~/utils/quality'

const rules: RuleCount[] = [
  { code: 'duplicate_licence', kind: 'flagged', rows: 50, description: '' },
  { code: 'exact_duplicate', kind: 'flagged', rows: 18, description: '' },
  { code: 'spec_unparsed', kind: 'flagged', rows: 115, description: '' },
  { code: 'validity_format_fixed', kind: 'fixed', rows: 7, description: '' },
  { code: 'name_alias_applied', kind: 'fixed', rows: 169, description: '' },
]

describe('data quality', () => {
  it('adds up flagged and fixed rows and the removed duplicates', () => {
    expect(ruleTotals(rules, 2531, 2513)).toEqual({ flagged: 183, fixed: 176, removed: 18 })
    expect(ruleTotals([], 0, 0)).toEqual({ flagged: 0, fixed: 0, removed: 0 })
  })

  it('groups rules by kind, largest first, with bars relative to the largest rule', () => {
    const { flagged, fixed } = ruleGroups(rules)
    expect(flagged.map(r => r.code)).toEqual(['spec_unparsed', 'duplicate_licence', 'exact_duplicate'])
    expect(fixed.map(r => r.code)).toEqual(['name_alias_applied', 'validity_format_fixed'])
    expect(fixed[0]!.pct).toBe(100)
    expect(flagged[0]!.pct).toBeCloseTo(68.05, 1)
  })

  it('does not divide by zero when no rule fired', () => {
    expect(ruleGroups([{ code: 'kw_mismatch', kind: 'flagged', rows: 0, description: '' }]).flagged[0]!.pct).toBe(0)
  })

  it('reads the issue filter from the URL, ignoring unknown codes', () => {
    expect(readIssueQuery({ code: 'kw_mismatch', page: '2' })).toEqual({ code: 'kw_mismatch', page: 2 })
    expect(readIssueQuery({ code: 'drop table', page: '0' })).toEqual({ code: '', page: 1 })
    expect(readIssueQuery({})).toEqual({ code: '', page: 1 })
  })
})
