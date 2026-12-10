import { i18n } from '../i18n/index.js'

/** Past three, the names make room for a count, so the suffix is never « et 1 autre ». */
const MAX_NAMES = 3

/**
 * Names joined the way a sentence reads them: « batteur », « batteur et Lou », « batteur, Lou et
 * Marc », then « batteur, Lou et 2 autres ». Shared by « Vu par » (#977) and who reacted (#1476), and
 * ported word for word by the app, so the wording lives here only.
 *
 * @param {string[]} names in the order they are to be read
 * @returns {string} empty for no names
 */
export function nameList(names) {
  if (names.length <= 1) {
    return names[0] ?? ''
  }

  if (names.length <= MAX_NAMES) {
    return i18n.global.t('band_space_chat.name_list.several', {
      names: names.slice(0, -1).join(', '),
      last: names.at(-1)
    })
  }

  const shown = names.slice(0, MAX_NAMES - 1)

  return i18n.global.t('band_space_chat.name_list.many', {
    names: shown.join(', '),
    count: names.length - shown.length
  })
}
