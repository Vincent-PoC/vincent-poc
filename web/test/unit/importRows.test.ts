import { describe, expect, it } from 'vitest'
import type { ImportRowEntry, ImportRowField } from '~/types/api'
import { changedValues, describeCarried, describeFix, openIssues, ROW_FIELD_ORDER, ROW_FIELDS, ROW_FILTERS } from '~/utils/importRows'
import { AUDIT_ACTIONS, describeDetails } from '~/utils/audit'

const values = Object.fromEntries(ROW_FIELD_ORDER.map(f => [f, ''])) as Record<ImportRowField, string>
const original = { ...values, licence_no: 'LA 12/1/16/5 (D-EVCS)', units_ac: '1', capacity_kw: '220' }

describe('changedValues', () => {
  it('sends only changed fields, numbers as numbers', () => {
    expect(changedValues(original, { ...original, capacity_kw: '22', licence_no: ' LA 12/1/16/5 (D-EVCS) ' })).toEqual({ capacity_kw: 22 })
    expect(changedValues(original, { ...original, units_ac: '2', holder_name: 'KINETA SDN BHD' })).toEqual({ units_ac: 2, holder_name: 'KINETA SDN BHD' })
    expect(changedValues(original, { ...original })).toEqual({})
  })
})

const entry: ImportRowEntry = {
  source_row: 8,
  site: null,
  values: null,
  issues: [
    { code: 'kw_mismatch', message: 'Spec adds up to 22 kW', context: null },
    { code: 'manual_fix', message: 'Corrected by an admin: capacity_kw', context: { fields: { capacity_kw: { from: '220', to: '22' }, district: { from: '', to: 'JOHOR BAHRU' } } } },
  ],
}

describe('row helpers', () => {
  it('describes what an admin corrected', () => {
    expect(describeFix(entry)).toEqual(['Installed capacity (kW): 220 → 22', 'District: (empty) → JOHOR BAHRU'])
  })

  it('keeps only the issues still flagged', () => {
    expect(openIssues(entry).map(i => i.code)).toEqual(['kw_mismatch'])
  })

  it('offers the flagged view first, then corrected and left out', () => {
    expect(ROW_FILTERS[0]?.value).toBe('flagged')
    expect(ROW_FILTERS.map(f => f.value).slice(-3)).toEqual(['manual_fix', 'row_excluded', 'row_added'])
  })
})

describe('audit log', () => {
  it('describes a corrected and a left-out row', () => {
    expect(AUDIT_ACTIONS['import.row_edited'].label).toBe('Row corrected')
    const edited = { id: 1, occurred_at: '', action: 'import.row_edited', actor: 'a', target: 'import #3 row 8', details: { source_row: 8, changes: { capacity_kw: { from: '220', to: '22' } } }, ip: null, user_agent: null } as never
    expect(describeDetails(edited)).toBe('row 8 · Installed capacity (kW): 220 → 22')
    const excluded = { id: 2, occurred_at: '', action: 'import.row_excluded', actor: 'a', target: 'import #3 row 6', details: { source_row: 6, reason: 'Test site', licence_no: 'LA 1' }, ip: null, user_agent: null } as never
    expect(describeDetails(excluded)).toBe('row 6 · Test site')
  })
})

describe('describeCarried', () => {
  it('describes a carried correction, a left-out row and an added row', () => {
    expect(describeCarried({ kind: 'corrected', licence_no: 'LA 1', source_row: 8, fields: { capacity_kw: { from: '220', to: '22' }, district: { from: '', to: 'Ipoh' } } }))
      .toBe(`Licence LA 1 (row 8): ${ROW_FIELDS.capacity_kw.label} 220 → 22, ${ROW_FIELDS.district.label} (empty) → Ipoh`)
    expect(describeCarried({ kind: 'excluded', licence_no: 'LA 2', why: 'Test site' })).toBe('Licence LA 2 left out: Test site')
    expect(describeCarried({ kind: 'excluded', licence_no: '' })).toBe('A row left out')
    expect(describeCarried({ kind: 'added', licence_no: 'LA 99', source_row: 18, why: 'New licence' })).toBe('Licence LA 99 (row 18) added: New licence')
  })
})
