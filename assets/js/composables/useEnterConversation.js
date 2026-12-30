import { useMediaQuery } from '@vueuse/core'
import { focusWhenLost } from '../utils/lostFocus.js'
import { BELOW_MD_MEDIA_QUERY, NO_HOVER_MEDIA_QUERY } from './useIsPhone.js'

/**
 * Gives the focus to a conversation the reader has just opened (#1665): to its text box, or to its name
 * where that would bring up a keyboard over what they came to read, and where there is nothing to write in.
 *
 * @param {object} parts
 * @param {import('vue').Ref<{focus: () => void}|null>} parts.header
 * @param {import('vue').Ref<{focus: () => void}|null>} parts.composer
 */
export function useEnterConversation({ header, composer }) {
  const hasKeyboardOnScreen = useMediaQuery(`${NO_HOVER_MEDIA_QUERY}, ${BELOW_MD_MEDIA_QUERY}`)

  function enter() {
    const target = hasKeyboardOnScreen.value ? header.value : (composer.value ?? header.value)
    target?.focus()
  }

  /** After « Réessayer », which goes with the error it answers. */
  function enterWhenFocusIsLost() {
    return focusWhenLost({ focus: enter })
  }

  return { enter, enterWhenFocusIsLost }
}
