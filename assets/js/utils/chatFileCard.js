import { i18n } from '../i18n/index.js'
import { formatBytes } from './formatBytes.js'

/**
 * Under a file card's name in the chat (#1549), from the attachment's `file`: « 4.6 Mo · v3 », the version only once
 * the file has more than one.
 */
export function fileCardMeta(file) {
  return [
    file.size !== null ? formatBytes(file.size) : null,
    file.version_number > 1
      ? i18n.global.t('band_space_chat.message_attachments.file.version', {
          number: file.version_number
        })
      : null
  ]
    .filter(Boolean)
    .join(' · ')
}
