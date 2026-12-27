import { apiErrorDetail } from '../api/utils/apiErrorDetail.js'
import { i18n } from '../i18n/index.js'

/**
 * What a member reads when a message or a poll could not be sent. A refusal carries the
 * server's own sentence; the rate limiter needs ours, since its 429 body says nothing useful.
 */
export function chatSendErrorMessage(error) {
  if (error.status === 429) {
    return i18n.global.t('band_space_chat.composer.rate_limited')
  }

  console.error('Failed to send the message:', error)

  return apiErrorDetail(error, i18n.global.t('band_space_chat.composer.send_failed'))
}
