import { browserTimers } from './browserTimers.js'
import { settledWithin } from './settledWithin.js'

/**
 * The server signals a message before it answers its send. Short, because it may be somebody else's message,
 * which would wait for the whole upload of a photo.
 */
export const OWN_ANSWER_WAIT_MS = 500

/**
 * The messages sent from this page: the answer to the send already shows them, so the signal they come back
 * with has nothing to bring (#1678). Sent from another tab or device, they are news here like any other.
 *
 * @param {{ timers?: { set: Function, clear: Function } }} [options] injected for tests
 */
export function createOwnSends({ timers = browserTimers() } = {}) {
  const answeredIds = new Set()
  const unanswered = new Set()

  /**
   * @template {{ id: string }} T
   * @param {Promise<T>} send
   * @returns {Promise<T>} the same send
   */
  function track(send) {
    const answer = send.then(
      (message) => {
        answeredIds.add(message.id)
      },
      () => {}
    )
    unanswered.add(answer)
    answer.then(() => unanswered.delete(answer))

    return send
  }

  /** Whether a signal is about a message sent from here, which is signalled once. */
  async function claim(messageId) {
    if (!messageId) return false
    if (!answeredIds.has(messageId) && unanswered.size > 0) {
      await settledWithin(Promise.all(unanswered), OWN_ANSWER_WAIT_MS, timers)
    }

    return answeredIds.delete(messageId)
  }

  return { track, claim }
}
