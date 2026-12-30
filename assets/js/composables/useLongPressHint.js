import { useLocalStorage } from '@vueuse/core'
import { computed } from 'vue'
import { useHasNoHover } from './useIsPhone.js'

const STORAGE_KEY = 'conversation_long_press_known'

/**
 * Whether to say that a long press on a message opens its actions: where there is no hover to reveal them,
 * until the first one or the hint's own ✕, then never again on this device.
 */
export function useLongPressHint() {
  const isKnown = useLocalStorage(STORAGE_KEY, false)
  const hasNoHover = useHasNoHover()

  function dismiss() {
    isKnown.value = true
  }

  return { isShown: computed(() => hasNoHover.value && !isKnown.value), dismiss }
}
