import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { SLOW_AFTER_MS, trackSlow } from '~/utils/slow'

describe('trackSlow', () => {
  beforeEach(() => vi.useFakeTimers())
  afterEach(() => vi.useRealTimers())

  function deferred<T>() {
    let resolve!: (value: T) => void
    let reject!: (error: unknown) => void
    const promise = new Promise<T>((res, rej) => {
      resolve = res
      reject = rej
    })
    return { promise, resolve, reject }
  }

  it('says nothing about a request that answers in time', async () => {
    const onSlow = vi.fn()
    const onDone = vi.fn()
    const d = deferred<number>()
    const result = trackSlow(d.promise, onSlow, onDone)
    await vi.advanceTimersByTimeAsync(SLOW_AFTER_MS - 1)
    d.resolve(7)
    expect(await result).toBe(7)
    await vi.advanceTimersByTimeAsync(SLOW_AFTER_MS)
    expect(onSlow).not.toHaveBeenCalled()
    expect(onDone).not.toHaveBeenCalled()
  })

  it('flags a slow request and clears the flag when it answers', async () => {
    const onSlow = vi.fn()
    const onDone = vi.fn()
    const d = deferred<string>()
    const result = trackSlow(d.promise, onSlow, onDone)
    await vi.advanceTimersByTimeAsync(SLOW_AFTER_MS)
    expect(onSlow).toHaveBeenCalledTimes(1)
    expect(onDone).not.toHaveBeenCalled()
    d.resolve('ok')
    expect(await result).toBe('ok')
    expect(onDone).toHaveBeenCalledTimes(1)
  })

  it('clears the flag and passes the error on when a slow request fails', async () => {
    const onSlow = vi.fn()
    const onDone = vi.fn()
    const d = deferred<string>()
    const result = trackSlow(d.promise, onSlow, onDone)
    const caught = result.catch((e: Error) => e.message)
    await vi.advanceTimersByTimeAsync(SLOW_AFTER_MS)
    d.reject(new Error('down'))
    expect(await caught).toBe('down')
    expect(onSlow).toHaveBeenCalledTimes(1)
    expect(onDone).toHaveBeenCalledTimes(1)
  })
})
