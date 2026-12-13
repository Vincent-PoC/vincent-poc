import { describe, expect, it } from 'vitest'
import type { ImportComparison } from '~/types/api'
import { changedStates, changeText, describeChange, IMPORT_STATUS, listNote, totalRows } from '~/utils/imports'

const comparison: ImportComparison = {
  against_import_id: 1,
  totals: {
    rows: { before: 2513, after: 2525 },
    licences: { before: 2488, after: 2488 },
    units: { before: 6087, after: 6000 },
    installed_mw: { before: 208.26, after: 210.5 },
    holders: { before: 310, after: 311 },
    health_score: { before: 92.5, after: 91.0 },
  },
  states: [
    { state: 'SELANGOR', before: 1934, after: 1934 },
    { state: 'JOHOR', before: 800, after: 790 },
  ],
  licences: { added: 3, removed: 2, changed: 1, unchanged: 2484 },
  added: [],
  removed: [],
  changed: [{ licence_no: 'LA 1', changes: [{ field: 'units', before: 3, after: 4 }, { field: 'capacity_kw', before: 22, after: 44 }] }],
  warnings: [],
}

describe('changeText', () => {
  it('shows the signed change and its share', () => {
    expect(changeText(100, 112)).toBe('+12 (+12.0%)')
    expect(changeText(6087, 6000)).toBe('−87 (−1.4%)')
    expect(changeText(92.5, 91, 1)).toBe('−1.5 (−1.6%)')
  })

  it('says when nothing changed or there is nothing to compare', () => {
    expect(changeText(5, 5)).toBe('No change')
    expect(changeText(null, 5)).toBe('—')
    expect(changeText(0, 5)).toBe('+5')
  })
})

describe('totalRows', () => {
  it('formats every headline number before and after', () => {
    const rows = totalRows(comparison)
    expect(rows.map(r => r.label)).toEqual(['Sites (rows)', 'Licences', 'Charging units', 'Installed capacity', 'Licence holders', 'Data Health Score'])
    expect(rows[2]).toEqual({ label: 'Charging units', before: '6,087', after: '6,000', change: '−87 (−1.4%)' })
    expect(rows[3]!.after).toBe('210.5 MW')
    expect(rows[1]!.change).toBe('No change')
  })
})

describe('changedStates', () => {
  it('keeps only the states whose units change', () => {
    expect(changedStates(comparison)).toEqual([{ state: 'JOHOR', before: '800', after: '790', change: '−10 (−1.3%)' }])
  })
})

describe('describeChange', () => {
  it('lists each changed field with its old and new value', () => {
    expect(describeChange(comparison.changed[0]!)).toBe('Units 3 → 4; Capacity 22 kW → 44 kW')
  })
})

describe('listNote', () => {
  it('only notes a list that was cut short', () => {
    expect(listNote(100, 240)).toBe('Showing the first 100 of 240.')
    expect(listNote(5, 5)).toBe('')
  })
})

describe('IMPORT_STATUS', () => {
  it('gives every status an icon and a label', () => {
    for (const status of Object.values(IMPORT_STATUS)) {
      expect(status.icon).toMatch(/^i-lucide-/)
      expect(status.label).not.toBe('')
    }
  })
})
