import { scrollTopRevealing } from '../utils/conversationFollower.js'
import { messageIndexAfterKey, stopAfterTab } from '../utils/messageKeyboard.js'

const MESSAGE = '[data-message]'
const STOPS = `${MESSAGE}, a[href], button, input, select, textarea, iframe, [contenteditable="true"], [tabindex]`
/** What the arrows already move in: the text being edited, the bar of a sound, the answers of a poll. */
const OWN_ARROWS = 'input, select, textarea, [contenteditable="true"], [role="radiogroup"]'

/**
 * The keyboard in the messages of a conversation, see messageKeyboard.js. Read from the page on each key
 * rather than kept as a state, which would draw messages again each time the focus moves.
 *
 * @param {import('vue').Ref<HTMLElement|null>} container the list, itself the first stop
 * @param {import('vue').Ref<HTMLElement|null>} endOfList a focusable element after the last message
 */
export function useMessageKeyboard(container, endOfList) {
  function handleKeydown(event) {
    if (event.defaultPrevented || event.altKey || event.ctrlKey || event.metaKey) return
    if (event.key === 'Tab') moveToNextStop(event)
    else if (!event.shiftKey) moveToMessage(event)
  }

  function moveToMessage(event) {
    if (event.target.closest(OWN_ARROWS)) return
    const messages = [...container.value.querySelectorAll(MESSAGE)]
    const current = event.target.closest(MESSAGE)
    const index = messageIndexAfterKey(event.key, messages.indexOf(current), messages.length)
    const isEntering = !current && event.key.startsWith('Arrow')
    const message = index !== null && (isEntering ? messageToEnter() : messages[index])
    if (!message) return

    event.preventDefault()
    show(message)
  }

  function moveToNextStop(event) {
    const current = event.target.closest(MESSAGE) ?? messageToEnter()
    const stops = [...container.value.querySelectorAll(STOPS)].filter((element) =>
      isStop(element, current)
    )
    const next = stopAfterTab([container.value, ...stops], event.target, event.shiftKey)
    if (next) {
      event.preventDefault()
      show(next)
      return
    }
    // The browser goes on by itself from there. Backwards, the list is already the first stop.
    if (!event.shiftKey) endOfList.value.focus({ preventScroll: true })
  }

  /** The last message in view, so that a reader up in the history is not taken back down. */
  function messageToEnter() {
    const { bottom } = container.value.getBoundingClientRect()

    return [...container.value.querySelectorAll(MESSAGE)].findLast(
      (message) => message.getBoundingClientRect().top < bottom
    )
  }

  function isStop(element, currentMessage) {
    if (element === currentMessage) return true
    const message = element.closest(MESSAGE)
    if (message && message !== currentMessage) return false

    return (
      !element.disabled &&
      (element.tabIndex >= 0 || element.isContentEditable) &&
      element.getClientRects().length > 0
    )
  }

  function show(element) {
    const list = container.value
    element.focus({ preventScroll: true })
    if (element === list) return
    list.scrollTop = scrollTopRevealing(
      list.scrollTop,
      list.getBoundingClientRect(),
      element.getBoundingClientRect()
    )
  }

  return { handleKeydown }
}
