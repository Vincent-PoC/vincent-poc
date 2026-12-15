/** Admins are logged out after this long without mouse, keyboard or touch (the API drops the token too). */
export const IDLE_LOGOUT_MS = 30 * 60_000
/** A warning with a Stay logged in button shows this long before. */
export const IDLE_WARNING_MS = 28 * 60_000
/** While someone is active without loading data, the API is told every so often, so its token stays alive. */
export const KEEP_ALIVE_MS = 10 * 60_000

export type IdleState = 'active' | 'warn' | 'logout'

/** What to do after `idleMs` without activity. */
export function idleState(idleMs: number): IdleState {
  if (idleMs >= IDLE_LOGOUT_MS) return 'logout'
  if (idleMs >= IDLE_WARNING_MS) return 'warn'
  return 'active'
}

/** Whether to tell the API the admin is still here: active since the last ping, and the last ping long enough ago. */
export function needsKeepAlive(now: number, lastActivity: number, lastPing: number): boolean {
  return lastActivity > lastPing && now - lastPing >= KEEP_ALIVE_MS
}

/** "2 minutes" / "1 minute" / "less than a minute", for the warning. */
export function minutesLeft(idleMs: number): string {
  const minutes = Math.floor((IDLE_LOGOUT_MS - idleMs) / 60_000)
  if (minutes < 1) return 'less than a minute'
  return minutes === 1 ? '1 minute' : `${minutes} minutes`
}
