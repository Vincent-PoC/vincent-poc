import { DEFAULT_STATS_VIEW, parseStatsView, STATS_VIEW_STORAGE_KEY, type StatsView } from '~/utils/statsView'

/**
 * The "Match ST's report" / "Cleaned" switch, shared by every page. Starts from
 * `?view=` in the link, else the visitor's last choice, else ST's numbers.
 */
export function useStatsView() {
  const route = useRoute()
  const view = useState<StatsView>('stats-view', () => {
    const fromLink = parseStatsView(route.query.view)
    if (fromLink) return fromLink
    if (import.meta.client) {
      const saved = parseStatsView(localStorage.getItem(STATS_VIEW_STORAGE_KEY))
      if (saved) return saved
    }
    return DEFAULT_STATS_VIEW
  })

  function setView(next: StatsView) {
    view.value = next
    if (import.meta.client) localStorage.setItem(STATS_VIEW_STORAGE_KEY, next)
  }

  return { view: readonly(view), setView }
}
