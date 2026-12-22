import { describe, expect, it } from 'vitest'
import type { AuditActionCode, AuditEntry } from '~/types/api'
import { AUDIT_ACTIONS, describeDetails, shortAgent } from '~/utils/audit'

function entry(details: AuditEntry['details']): AuditEntry {
  return { id: 1, occurred_at: '2026-12-13T10:00:00Z', action: 'import.staged', actor: 'admin@example.test', target: 'import #3', details, ip: '203.0.113.9', user_agent: null }
}

describe('describeDetails', () => {
  it('summarises an import', () => {
    expect(describeDetails(entry({ filename: 'next.xlsx', rows_read: 2531, rows_imported: 2513, health_score: 92.5, warnings: 2 })))
      .toBe('next.xlsx · 2,531 rows read · 2,513 imported · score 92.5 · 2 warnings')
    expect(describeDetails(entry({ filename: 'a.xlsx', warnings: 1 }))).toBe('a.xlsx · 1 warning')
  })

  it('summarises a roll-back and a refusal', () => {
    expect(describeDetails(entry({ from_import: 5, to_import: 4, filename: 'old.xlsx' }))).toBe('old.xlsx · import #5 → #4')
    expect(describeDetails(entry({ filename: 'x.xlsx', reason: 'Missing column(s): AC' }))).toBe('x.xlsx · Missing column(s): AC')
  })

  it('summarises account changes', () => {
    expect(describeDetails({ ...entry({ name: 'Aisyah', pages: 'imports, audit' }), action: 'user.created' })).toBe('Aisyah · pages: imports, audit')
    expect(describeDetails({ ...entry({ from: 'imports, audit', to: 'ops' }), action: 'user.permissions_changed' })).toBe('Pages: imports, audit → ops')
    expect(describeDetails({ ...entry({ from: 'Aisyah', to: 'Aisyah Rahman' }), action: 'user.updated' })).toBe('Name: Aisyah → Aisyah Rahman')
    expect(describeDetails({ ...entry({ reason: 'account disabled' }), action: 'login.failed' })).toBe('account disabled')
  })

  it('summarises an edit of the live data and an added row', () => {
    expect(describeDetails({ ...entry({ edit_of: 7, filename: 'a.xlsx', rows_read: 10 }), action: 'import.edit_started' })).toBe('a.xlsx · 10 rows read · copy of import #7')
    expect(describeDetails({ ...entry({ source_row: 18, reason: 'New licence', values: { licence_no: 'LA 99' } }), action: 'import.row_added' })).toBe('row 18 · LA 99 · New licence')
  })

  it('summarises a load test', () => {
    expect(describeDetails({ ...entry({ load_vus: 150, spike_vus: 200 }), action: 'ops.load_test_started' })).toBe('150 load / 200 spike VUs')
  })

  it('says which entries a CSV download held', () => {
    expect(describeDetails({ ...entry({ action: 'login.failed' }), action: 'audit.exported' })).toBe('only "Failed log-in"')
    expect(describeDetails({ ...entry(null), action: 'audit.exported' })).toBe('')
  })

  it('is empty without details', () => {
    expect(describeDetails(entry(null))).toBe('')
  })
})

describe('AUDIT_ACTIONS', () => {
  it('labels every action the API knows', () => {
    const codes: AuditActionCode[] = ['login.succeeded', 'login.failed', 'logout', 'import.staged', 'import.rejected', 'import.confirmed', 'import.discarded', 'import.rolled_back', 'import.command', 'user.created', 'user.updated', 'user.password_reset', 'user.permissions_changed', 'user.disabled', 'user.enabled', 'audit.exported', 'user.password_changed', 'import.file_downloaded', 'import.row_edited', 'import.row_excluded', 'import.row_added', 'import.edit_started', 'import.st_check_started', 'ops.digest_sent', 'ops.load_test_started']
    for (const code of codes) {
      expect(AUDIT_ACTIONS[code].label).not.toBe('')
      expect(AUDIT_ACTIONS[code].icon).toMatch(/^i-lucide-/)
    }
  })
})

describe('shortAgent', () => {
  it('shortens long browser strings', () => {
    expect(shortAgent('x'.repeat(50), 10)).toBe(`${'x'.repeat(9)}…`)
    expect(shortAgent(null)).toBe('')
  })
})
