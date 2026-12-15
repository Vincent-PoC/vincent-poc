const ACTIVITY = ['mousemove', 'mousedown', 'keydown', 'scroll', 'touchstart', 'wheel'] as const

/**
 * Logs the admin out after 30 minutes without activity, with a warning two
 * minutes before. Used once, in the layout.
 */
export function useIdleLogout() {
  const { session, logout, refreshRole } = useAdmin()
  const now = ref(Date.now())
  const lastActivity = ref(Date.now())
  let lastPing = Date.now()
  let timer: ReturnType<typeof setInterval> | undefined

  const idleMs = computed(() => now.value - lastActivity.value)
  const warning = computed(() => !!session.value && idleState(idleMs.value) === 'warn')
  const left = computed(() => minutesLeft(idleMs.value))

  function markActive() {
    lastActivity.value = Date.now()
  }

  async function check() {
    now.value = Date.now()
    if (!session.value) return
    const state = idleState(idleMs.value)
    if (state === 'logout') {
      await logout()
      await navigateTo({ path: '/admin', query: { reason: 'idle' } })
      return
    }
    if (needsKeepAlive(now.value, lastActivity.value, lastPing)) {
      lastPing = now.value
      await refreshRole()
    }
  }

  async function stayLoggedIn() {
    markActive()
    lastPing = Date.now()
    now.value = Date.now()
    await refreshRole()
  }

  onMounted(() => {
    for (const event of ACTIVITY) window.addEventListener(event, markActive, { passive: true })
    timer = setInterval(check, 15_000)
  })
  onBeforeUnmount(() => {
    for (const event of ACTIVITY) window.removeEventListener(event, markActive)
    clearInterval(timer)
  })
  // A fresh log-in starts the clock again.
  watch(() => session.value?.token, markActive)

  return { warning, left, stayLoggedIn }
}
