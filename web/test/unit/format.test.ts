// @vitest-environment node
import { describe, expect, it } from 'vitest'
import { escapeHtml, formatDateTime, formatDay, formatInt, formatKw, formatMonth, formatMw, formatPct, titleCase } from '~/utils/format'

describe('format', () => {
  it('formats numbers the way the dashboard shows them', () => {
    expect(formatInt(6087)).toBe('6,087')
    expect(formatInt(0)).toBe('0')
    expect(formatPct(19.5)).toBe('19.5%')
    expect(formatPct(17)).toBe('17.0%')
    expect(formatMw(208.26)).toBe('208.3 MW')
  })

  it('formats calendar dates and kW', () => {
    expect(formatDay('2022-10-28')).toBe('28 Oct 2022')
    expect(formatDay('2032-01-01T00:00:00.000000Z')).toBe('1 Jan 2032')
    expect(formatKw(360)).toBe('360 kW')
    expect(formatKw(7.4)).toBe('7.4 kW')
    expect(formatKw(1234.56)).toBe('1,234.6 kW')
  })

  it('formats timestamps with the time', () => {
    expect(formatDateTime('2026-12-10T02:25:36+00:00')).toMatch(/^\d{1,2} Dec 2026, \d{2}:\d{2}$/)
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
