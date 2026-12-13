/**
 * How many API reads have been pending for longer than SLOW_AFTER_MS. The layout shows
 * a "server is waking up" notice while it is above zero. Call it in setup, not inside
 * an async fetcher, so the Nuxt context is there.
 */
export function useSlowRequests() {
  const count = useState<number>('slow-requests', () => 0)
  return {
    count,
    track: <T>(request: Promise<T>) => trackSlow(request, () => count.value++, () => count.value--),
  }
}
