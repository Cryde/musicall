import { i18n } from '../i18n/index.js'
import { nameList } from './nameList.js'

/**
 * The « Vu par » line the chat pane prints under its last message (#977).
 *
 * Only the last one, which is how a read receipt reads everywhere: the question it answers is always
 * about what was said most recently, and repeating it under every bubble is noise.
 */

/**
 * @param {{read_by_usernames?: string[], read_by_display_names?: string[]}|null} message both lists in
 *   the same order
 * @param {string|undefined} viewerUsername left out: they know they have read it
 * @returns {string} Empty when nobody else has, which is what the pane renders nothing for.
 */
export function readReceiptLabel(message, viewerUsername) {
  const usernames = message?.read_by_usernames ?? []
  const names = (message?.read_by_display_names ?? []).filter(
    (_name, index) => usernames[index] !== viewerUsername
  )
  if (names.length === 0) {
    return ''
  }

  return i18n.global.t('band_space_chat.read_receipt.label', { names: nameList(names) })
}
