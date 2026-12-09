import { DARK, LIGHT } from '~/utils/chartTheme'

export function useChartTheme() {
  const colorMode = useColorMode()

  return computed(() => (colorMode.value === 'dark' ? DARK : LIGHT))
}
