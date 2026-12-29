import { computed, readonly, ref } from 'vue'
import { useRoute } from 'vue-router'
import { useIsBelowMd } from './useIsPhone.js'

// One for the whole app: the layouts read it, the page asking for the whole screen sets it.
const focused = ref(false)

/**
 * « Plein écran », and when the header and the menu around a page are hidden. The page keeps its URL, so
 * nothing reloads (a song keeps playing), and the page that turns it on turns it off when it goes.
 */
export function useBandLayoutFocus() {
  const route = useRoute()
  const isBelowMd = useIsBelowMd()
  const fillsViewport = computed(() => !!route.meta.fillViewport)
  const chromeHidden = computed(() => focused.value || (fillsViewport.value && isBelowMd.value))

  return {
    focused: readonly(focused),
    /** The tab reader: the whole room under the header, and all of the screen on a phone. */
    fillsViewport,
    /** The conversations: the page's usual margins, at least as tall as the window. */
    fillsHeight: computed(() => !!route.meta.fillHeight),
    chromeHidden,
    setFocused(on) {
      focused.value = on
    }
  }
}
