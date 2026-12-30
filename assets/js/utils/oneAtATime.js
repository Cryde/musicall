import { browserTimers } from './browserTimers.js'
import { settledWithin } from './settledWithin.js'

/** A request left hanging by a network change must not hold back the next. */
export const MAX_RUN_MS = 5000

/**
 * Runs `call` one at a time: asked for again during a run, however many times, it runs once more after it.
 * A burst of live signals costs two runs instead of one each, and the last run starts after the last signal,
 * so it misses nothing (#1678).
 *
 * @template T
 * @param {() => Promise<T>} call
 * @param {{ timers?: { set: Function, clear: Function } }} [options] injected for tests
 * @returns {() => Promise<T>} the outcome of a run started after it was asked for
 */
export function createOneAtATime(call, { timers = browserTimers() } = {}) {
  let running = null
  let next = null

  function start() {
    const run = call()
    running = settledWithin(run, MAX_RUN_MS, timers).then(() => {
      running = null
    })

    return run
  }

  return () => {
    if (next) return next
    if (!running) return start()
    next = running.then(() => {
      next = null
      return start()
    })

    return next
  }
}
