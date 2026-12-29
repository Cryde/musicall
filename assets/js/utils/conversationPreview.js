import { displayName } from '../helper/user/displayName.js'
import { i18n } from '../i18n/index.js'
import { isChannel } from './conversationIdentity.js'

/**
 * The last message as an inbox row shows it, after who wrote it: the reader anywhere, a member in a
 * band. The other person of a direct conversation is already the row's name.
 *
 * @param {object} threadMeta
 * @param {string|undefined} viewerUsername
 */
export function conversationPreview(threadMeta, viewerUsername) {
  const { t } = i18n.global
  const lastMessage = threadMeta.thread.last_message
  const text = lastMessage?.content_preview || t('message.thread_list.no_message')
  const author = authorShown(lastMessage?.author, threadMeta, viewerUsername)

  return author ? `${t('message.thread_list.last_message_author', { author })} ${text}` : text
}

function authorShown(author, threadMeta, viewerUsername) {
  if (!author) return null
  if (author.username === viewerUsername) return i18n.global.t('message.thread_list.you')

  return isChannel(threadMeta) ? displayName(author) : null
}
