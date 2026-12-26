import { computed, onMounted, ref } from 'vue'
import { useBandSpaceStore } from '../store/bandSpace/bandSpace.js'
import { memberLayoutFor } from '../utils/memberHome.js'

/**
 * Which home a member gets, from their spaces. `layout` stays null when the list could not be loaded:
 * read as « no band », it would show a member of one the wrong page. `isWaiting` is only true until the
 * first answer, so that a retry keeps the rest of the page on screen.
 */
export function useMemberLayout() {
  const bandSpaceStore = useBandSpaceStore()

  const layout = ref(null)
  const haveSpacesFailed = ref(false)
  const isWaiting = computed(() => layout.value === null && !haveSpacesFailed.value)
  const hasFailed = computed(() => haveSpacesFailed.value && !bandSpaceStore.isLoading)

  async function load() {
    try {
      await bandSpaceStore.loadMyBandSpaces()
      layout.value = memberLayoutFor(bandSpaceStore.spaces)
      haveSpacesFailed.value = false
    } catch {
      haveSpacesFailed.value = true
    }
  }

  onMounted(load)

  return { layout, isWaiting, hasFailed, load }
}
