import { routeReturningTo } from './unauthenticatedRedirect.js'

/**
 * The code step, where a sign-up and a refused login go on. The email rides in the history state, which
 * a reload keeps, and not in the address, which the statistics may record (#1622).
 *
 * @param {string} email
 * @param {unknown} returnPath where they came from
 * @param {number|null} [codeSentAt] in milliseconds, null when no code has just gone out: the step asks for one
 */
export function verifyEmailRoute(email, returnPath, codeSentAt = null) {
  return { ...routeReturningTo('app_verify_email', returnPath), state: { email, codeSentAt } }
}

/**
 * Whose email the code step confirms, and when their last code went out: null when this visit has sent
 * none yet. A new code cancels the previous one, so a reload must not ask for another.
 *
 * @param {{email?: string}} query set by the reminder email
 * @param {{email?: string, codeSentAt?: number|null}|null} historyState
 * @returns {{email: string, codeSentAt: number|null}}
 */
export function emailVerificationVisit(query, historyState) {
  const email = query.email || historyState?.email || ''
  const codeSentAt = historyState?.email === email ? historyState?.codeSentAt : null

  return { email, codeSentAt: codeSentAt ?? null }
}

/** What is left of a delay started at `startedAt`, in whole seconds: a reload or a trip to the mail app does not restart it. */
export function secondsLeft(startedAt, delaySeconds, now) {
  const elapsedSeconds = Math.max(0, Math.floor((now - startedAt) / 1000))

  return Math.max(0, delaySeconds - elapsedSeconds)
}
