import type { MaybeRefOrGetter } from 'vue'

/**
 * GET from the Laravel API. `key` caches the result across components;
 * a reactive `query` refetches when it changes.
 */
export function useApi<T>(key: MaybeRefOrGetter<string>, path: string, query?: MaybeRefOrGetter<Record<string, unknown>>) {
  const { public: { apiBase } } = useRuntimeConfig()
  const { track } = useSlowRequests()

  return useAsyncData<T>(
    () => toValue(key),
    () => track($fetch<T>(path, { baseURL: apiBase, query: toValue(query) })),
    { watch: query === undefined ? undefined : [() => toValue(query)] },
  )
}
