import { i18n } from '../i18n/index.js'
import { agendaCardText } from './chatAgendaCard.js'
import { isPollMessage, pollText } from './chatPoll.js'
import { taskCardText } from './chatTaskCard.js'

function attachmentText(attachment, now) {
  if (attachment.agenda) return agendaCardText(attachment, now)
  if (attachment.task) return taskCardText(attachment, now)

  return attachment.is_available
    ? attachment.label
    : `${attachment.label} ${i18n.global.t('band_space_chat.message_attachments.deleted')}`
}

/**
 * What the cards under a message show, in words: a message that takes the focus is read whole, and a poll or
 * a linked item is out of its bubble. Empty without a card.
 *
 * @param {object} message
 * @param {Date} now
 * @returns {string}
 */
export function messageCardsText(message, now = new Date()) {
  return [
    ...(isPollMessage(message) ? [pollText(message)] : []),
    ...(message.attachments ?? []).map((attachment) => attachmentText(attachment, now))
  ].join('. ')
}
