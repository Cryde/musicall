/** Timers that never fire by themselves: `limits` holds each one still set, with its callback and its delay. */
export function heldTimers() {
  const limits = new Map()

  return {
    limits,
    timers: {
      set: (callback, delayMs) => {
        const handle = Symbol('limit')
        limits.set(handle, { callback, delayMs })
        return handle
      },
      clear: (handle) => limits.delete(handle)
    }
  }
}
