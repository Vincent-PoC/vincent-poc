/** True while the window is phone-width (charts lay out their labels for it). */
export function useNarrow(maxWidth = 520) {
  const narrow = ref(false)
  let query: MediaQueryList | undefined
  const update = () => {
    narrow.value = !!query?.matches
  }
  onMounted(() => {
    query = window.matchMedia(`(max-width: ${maxWidth}px)`)
    update()
    query.addEventListener('change', update)
  })
  onBeforeUnmount(() => query?.removeEventListener('change', update))
  return narrow
}
