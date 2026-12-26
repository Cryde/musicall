import { watch } from 'vue'
import { focusWhenLost } from '../utils/lostFocus.js'

/**
 * Gives the focus back to what opened a dialog, for one a page removes as it closes (`v-if`): PrimeVue only does it
 * for a dialog that stays.
 *
 * @param {import('vue').WatchSource<boolean>} isOpen
 * @param {string} fallbackId  takes the focus when the opener left the page too, such as an ad reloaded meanwhile
 */
export function useFocusReturn(isOpen, fallbackId) {
  let opener = null

  // At once: a dialog that is drawn has already taken the focus.
  watch(
    isOpen,
    (open) => {
      if (open) opener = document.activeElement
    },
    { flush: 'sync' }
  )
  // Once the dialog has left the page.
  watch(
    isOpen,
    async (open) => {
      if (open) return
      await focusWhenLost(opener)
      await focusWhenLost(fallbackId)
    },
    { flush: 'post' }
  )
}
