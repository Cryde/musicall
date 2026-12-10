import { onLongPress, useEventListener } from '@vueuse/core'

const LONG_PRESS_MS = 500

/**
 * The long press a touch screen uses where a pointer would hover: a message bubble opens its actions
 * (#1251), a reaction pill its names (#1476). Android answers the same press with a context menu,
 * which takes the same path.
 *
 * @param {import('vue').Ref<HTMLElement|null>} target
 * @param {(event: Event) => boolean} handler answers whether it acted on the press, which is what
 *   cancels the context menu and swallows the click of the finger lifting
 */
export function useLongPress(target, handler) {
  let longPressed = false

  onLongPress(
    target,
    (event) => {
      longPressed = handler(event) === true
    },
    { delay: LONG_PRESS_MS, distanceThreshold: 10 }
  )

  // A long press does not always end in a click (Android shows its context menu instead), so each
  // new press starts clean, or the next real tap would be swallowed.
  useEventListener(target, 'pointerdown', () => {
    longPressed = false
  })

  // The finger lifting after a long press is a click too: it would also tap what was pressed.
  useEventListener(
    target,
    'click',
    (event) => {
      if (!longPressed) return
      longPressed = false
      event.preventDefault()
      event.stopPropagation()
    },
    { capture: true }
  )

  useEventListener(target, 'contextmenu', (event) => {
    if (handler(event) === true) event.preventDefault()
  })
}
