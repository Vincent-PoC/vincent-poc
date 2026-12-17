// Which rows the public numbers count (the API's `?view=`):
// - st: every row of the export, as the Energy Commission's (ST) own report counts them;
// - cleaned: without the rows that repeat another apart from BIL. (exact duplicates).

export type StatsView = 'st' | 'cleaned'

/** The panel compares the dashboard with ST's report, so its numbers come first. */
export const DEFAULT_STATS_VIEW: StatsView = 'st'

export const STATS_VIEW_STORAGE_KEY = 'evcs-stats-view'

export function parseStatsView(value: unknown): StatsView | null {
  return value === 'st' || value === 'cleaned' ? value : null
}

/** API paths whose numbers follow the switch (the stats, the Sites list and its CSV). */
export function usesStatsView(path: string): boolean {
  return path.startsWith('/api/stats/') || path === '/api/sites' || path === '/api/sites/export'
}

/** Pages that show the switch: the ones built from those numbers. */
export function showsStatsView(routePath: string): boolean {
  return ['/', '/map', '/charts', '/explorer', '/state', '/ask'].includes(routePath.replace(/\/$/, '') || '/')
}
