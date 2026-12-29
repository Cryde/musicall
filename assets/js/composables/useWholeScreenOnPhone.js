import { useScrollLock } from '@vueuse/core'
import { computed, onBeforeUnmount, watch } from 'vue'
import { useBandLayoutFocus } from './useBandLayoutFocus.js'
import { useIsBelowMd } from './useIsPhone.js'

/**
 * An open conversation is the whole screen below `md`, as in the app: the site's bars go, and the page
 * behind stays put. The page asking for it covers the screen itself, with a way back of its own.
 *
 * @param {() => boolean} isOpen
 */
export function useWholeScreenOnPhone(isOpen = () => true) {
  const isBelowMd = useIsBelowMd()
  const { setFocused } = useBandLayoutFocus()
  const isPageLocked = useScrollLock(typeof document === 'undefined' ? null : document.body)
  const isWholeScreen = computed(() => isBelowMd.value && isOpen())

  function apply(on) {
    isPageLocked.value = on
    setFocused(on)
  }

  watch(isWholeScreen, apply, { immediate: true })
  onBeforeUnmount(() => apply(false))
}
