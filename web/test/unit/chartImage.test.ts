import { describe, expect, it } from 'vitest'
import { chartFileName, wrapText } from '~/utils/chartImage'

describe('chartFileName', () => {
  it('makes a dated, file-safe name from the title', () => {
    const date = new Date('2026-12-13T08:00:00Z')
    expect(chartFileName('Charging units by state', date)).toBe('evcs-charging-units-by-state-2026-12-13.png')
    expect(chartFileName('Where are the chargers? (AC / DC)', date)).toBe('evcs-where-are-the-chargers-ac-dc-2026-12-13.png')
    expect(chartFileName('—', date)).toBe('evcs-chart-2026-12-13.png')
    expect(chartFileName('Units by state', date, 'csv')).toBe('evcs-units-by-state-2026-12-13.csv')
  })
})

describe('wrapText', () => {
  // One unit per character.
  const measure = (s: string) => s.length

  it('breaks between words to fit the width', () => {
    expect(wrapText('Source: Energy Commission, EVCS licence register', 20, measure))
      .toEqual(['Source: Energy', 'Commission, EVCS', 'licence register'])
  })

  it('keeps a word longer than the width on its own line', () => {
    expect(wrapText('a verylongwordindeed b', 5, measure)).toEqual(['a', 'verylongwordindeed', 'b'])
    expect(wrapText('', 10, measure)).toEqual([])
  })
})
