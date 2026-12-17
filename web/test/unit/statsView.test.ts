import { describe, expect, it } from 'vitest'
import { DEFAULT_STATS_VIEW, parseStatsView, showsStatsView, usesStatsView } from '~/utils/statsView'

describe('stats view', () => {
  it('starts on ST\'s numbers', () => {
    expect(DEFAULT_STATS_VIEW).toBe('st')
  })

  it('reads only the two views', () => {
    expect(parseStatsView('st')).toBe('st')
    expect(parseStatsView('cleaned')).toBe('cleaned')
    expect(parseStatsView('raw')).toBeNull()
    expect(parseStatsView(undefined)).toBeNull()
  })

  it('applies to the stats and the Sites list, not to filters or Data Quality', () => {
    expect(usesStatsView('/api/stats/overview')).toBe(true)
    expect(usesStatsView('/api/stats/breakdown')).toBe(true)
    expect(usesStatsView('/api/sites')).toBe(true)
    expect(usesStatsView('/api/sites/export')).toBe(true)
    expect(usesStatsView('/api/sites/filters')).toBe(false)
    expect(usesStatsView('/api/data-quality')).toBe(false)
  })

  it('shows the switch on the pages built from those numbers', () => {
    for (const path of ['/', '/map', '/charts', '/explorer', '/state', '/ask', '/map/']) expect(showsStatsView(path)).toBe(true)
    for (const path of ['/data-quality', '/about', '/admin', '/admin/ops']) expect(showsStatsView(path)).toBe(false)
  })
})
