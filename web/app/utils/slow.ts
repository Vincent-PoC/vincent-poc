/** A request still running after this long is taken as the API waking up (Railway sleeps when idle). */
export const SLOW_AFTER_MS = 3000

/**
 * Runs `request`; if it is still pending after `ms`, calls `onSlow`, and then `onDone` once it settles.
 * The result or error of the request passes through unchanged.
 */
export async function trackSlow<T>(request: Promise<T>, onSlow: () => void, onDone: () => void, ms = SLOW_AFTER_MS): Promise<T> {
  let slow = false
  const timer = setTimeout(() => {
    slow = true
    onSlow()
  }, ms)
  try {
    return await request
  }
  finally {
    clearTimeout(timer)
    if (slow) onDone()
  }
}
