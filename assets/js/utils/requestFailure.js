import { i18n } from '../i18n/index.js'

const HTTP_TOO_MANY_REQUESTS = 429
const SECONDS_PER_MINUTE = 60

/**
 * Whether nothing answered: the reader is offline, or the server cannot be reached.
 *
 * @param {Error} error an axios error, or one normalised by handleApiError()
 */
export function isUnanswered(error) {
  const cause = error?.originalError ?? error
  return Boolean(cause?.isAxiosError) && !cause.response
}

/**
 * Why a request got no usable answer, as a sentence the reader can act on: their connection, too many
 * attempts, or the server. A refusal the API explains itself (a 4xx with a `detail`) keeps its words.
 *
 * @param {Error} error an axios error, or one normalised by handleApiError()
 * @returns {string}
 */
export function requestFailureMessage(error) {
  const response = (error?.originalError ?? error)?.response

  if (isUnanswered(error)) {
    return i18n.global.t('errors.connection')
  }
  if (response?.status === HTTP_TOO_MANY_REQUESTS) {
    return tooManyAttemptsMessage(response.headers?.['retry-after'])
  }
  if (response?.status < 500 && response.data?.detail) {
    return response.data.detail
  }

  return i18n.global.t('errors.server')
}

function tooManyAttemptsMessage(retryAfter) {
  const seconds = Number(retryAfter)
  if (!(seconds > 0)) {
    return i18n.global.t('errors.too_many_attempts')
  }

  const minutes = Math.ceil(seconds / SECONDS_PER_MINUTE)
  return i18n.global.t('errors.too_many_attempts_retry', { minutes }, minutes)
}
