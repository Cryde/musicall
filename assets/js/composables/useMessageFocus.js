import { nextTick, onUnmounted, ref, watch } from 'vue'
import { scrollTopCentring } from '../utils/conversationFollower.js'

/** Long enough to find the message with your eyes, short enough not to become part of the page. */
const HIGHLIGHT_DURATION_MS = 2500

/**
 * Scrolls to the message a store was asked to show, lights it up and gives it the focus, in the band chat
 * (#1039) and in a conversation (#1380). By the time a request arrives the message is held, whether it was already on
 * the page or a window was loaded around it, so there is always something to land on. A frame after
 * the DOM update rather than on it, so the landing wins over anything else moving the pane in the
 * same tick.
 *
 * @param {import('vue').Ref<HTMLElement|null>} container the element that scrolls
 * @param {() => {messageId: string}|null} focusRequest the store's, a fresh object per request
 * @param {(messageId: string) => string} elementIdOf the id of the element holding a message
 * @param {{onStart: () => void, onLanded: () => void}} moves around the scroll, found or not
 */
export function useMessageFocus(container, focusRequest, elementIdOf, { onStart, onLanded }) {
  const highlightedMessageId = ref(null)
  let highlightTimer = null

  function focusMessage(messageId) {
    onStart()
    nextTick(() => {
      requestAnimationFrame(() => {
        const element = document.getElementById(elementIdOf(messageId))
        const list = container.value
        if (element && list) {
          list.scrollTop = scrollTopCentring(
            list.scrollTop,
            list.getBoundingClientRect(),
            element.getBoundingClientRect()
          )
        }
        onLanded()
        if (!element) {
          return
        }

        element.focus({ preventScroll: true })
        highlightedMessageId.value = messageId
        clearTimeout(highlightTimer)
        highlightTimer = setTimeout(() => {
          highlightedMessageId.value = null
        }, HIGHLIGHT_DURATION_MS)
      })
    })
  }

  watch(focusRequest, (request) => {
    if (request) {
      focusMessage(request.messageId)
    }
  })

  onUnmounted(() => clearTimeout(highlightTimer))

  return { highlightedMessageId, focusMessage }
}
