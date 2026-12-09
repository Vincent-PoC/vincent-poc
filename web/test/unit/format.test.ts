// @vitest-environment node
import { describe, expect, it } from 'vitest'
import { escapeHtml, formatInt, formatMonth, formatMw, formatPct, titleCase } from '~/utils/format'

describe('format', () => {
  it('formats numbers the way the dashboard shows them', () => {
    expect(formatInt(6087)).toBe('6,087')
    expect(formatInt(0)).toBe('0')
    expect(formatPct(19.5)).toBe('19.5%')
    expect(formatPct(17)).toBe('17.0%')
    expect(formatMw(208.26)).toBe('208.3 MW')
  })

  it('formats months', () => {
    expect(formatMonth('2024-03')).toBe('Mar 2024')
    expect(formatMonth('2022-12')).toBe('Dec 2022')
  })

  it('title-cases upper-case names for display', () => {
    expect(titleCase('WILAYAH PERSEKUTUAN')).toBe('Wilayah Persekutuan')
    expect(titleCase('CHARGE N GO SDN BHD')).toBe('Charge N Go Sdn Bhd')
    expect(titleCase('PULAU PINANG (GEORGETOWN)')).toBe('Pulau Pinang (Georgetown)')
  })

  it('escapes names before they go into a tooltip', () => {
    expect(escapeHtml('<img src=x onerror=alert(1)> & "Co"')).toBe('&lt;img src=x onerror=alert(1)&gt; &amp; &quot;Co&quot;')
  })
})
