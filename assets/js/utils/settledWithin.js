/**
 * Waits for `promise` to end, well or not, but no longer than `limitMs`: the site's requests have no timeout.
 *
 * @param {Promise<unknown>} promise
 * @param {number} limitMs
 * @param {{ set: Function, clear: Function }} timers
 * @returns {Promise<void>} never rejects
 */
export function settledWithin(promise, limitMs, timers) {
  return new Promise((resolve) => {
    const limit = timers.set(resolve, limitMs)
    const end = () => {
      timers.clear(limit)
      resolve()
    }
    promise.then(end, end)
  })
}
