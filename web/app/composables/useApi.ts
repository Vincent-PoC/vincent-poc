import type { MaybeRefOrGetter } from 'vue'
import { usesStatsView } from '~/utils/statsView'

/**
 * GET from the Laravel API. `key` caches the result across components;
 * a reactive `query` refetches when it changes. The stats and the Sites list
 * also follow the "Match ST's report" / "Cleaned" switch (`view`).
 */
export function useApi<T>(key: MaybeRefOrGetter<string>, path: string, query?: MaybeRefOrGetter<Record<string, unknown>>) {
  const { public: { apiBase } } = useRuntimeConfig()
  const { track } = useSlowRequests()
  const { view } = useStatsView()
  const withView = usesStatsView(path)
  const fullQuery = () => (withView ? { ...toValue(query), view: view.value } : toValue(query))

  return useAsyncData<T>(
    () => (withView ? `${toValue(key)}:${view.value}` : toValue(key)),
    () => track($fetch<T>(path, { baseURL: apiBase, query: fullQuery() })),
    { watch: query === undefined && !withView ? undefined : [fullQuery] },
  )
}
