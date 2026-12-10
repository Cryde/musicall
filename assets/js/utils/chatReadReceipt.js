import { i18n } from '../i18n/index.js'
import { nameList } from './nameList.js'

/**
 * The « Vu par » line the chat pane prints under its last message (#977).
 *
 * Only the last one, which is how a read receipt reads everywhere: the question it answers is always
 * about what was said most recently, and repeating it under every bubble is noise.
 */

/**
 * @param {string[]|undefined} readByUsernames Who the server says has read the message.
 * @returns {string} Empty when nobody has, which is what the pane renders nothing for.
 */
export function readReceiptLabel(readByUsernames) {
  const names = readByUsernames ?? []
  if (names.length === 0) {
    return ''
  }

  return i18n.global.t('band_space_chat.read_receipt.label', { names: nameList(names) })
}
