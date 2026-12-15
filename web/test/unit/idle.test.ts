import { describe, expect, it } from 'vitest'
import { IDLE_LOGOUT_MS, IDLE_WARNING_MS, KEEP_ALIVE_MS, idleState, minutesLeft, needsKeepAlive } from '~/utils/idle'

const min = 60_000

describe('idle logout', () => {
  it('warns at 28 minutes and logs out at 30', () => {
    expect(IDLE_WARNING_MS).toBe(28 * min)
    expect(IDLE_LOGOUT_MS).toBe(30 * min)
    expect(idleState(27 * min)).toBe('active')
    expect(idleState(28 * min)).toBe('warn')
    expect(idleState(30 * min)).toBe('logout')
  })

  it('says how long is left', () => {
    expect(minutesLeft(28 * min)).toBe('2 minutes')
    expect(minutesLeft(29 * min)).toBe('1 minute')
    expect(minutesLeft(29.5 * min)).toBe('less than a minute')
  })

  it('tells the API only when the admin was active since the last time, and not too often', () => {
    const now = 100 * min
    expect(needsKeepAlive(now, now - min, now - KEEP_ALIVE_MS)).toBe(true)
    expect(needsKeepAlive(now, now - KEEP_ALIVE_MS - min, now - KEEP_ALIVE_MS)).toBe(false)
    expect(needsKeepAlive(now, now - min, now - 5 * min)).toBe(false)
  })
})
