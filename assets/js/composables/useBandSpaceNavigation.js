import { computed } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { BAND_SPACE_ROUTES, LAST_BAND_SPACE_KEY } from '../constants/bandSpace.js'
import { useBandSpaceStore } from '../store/bandSpace/bandSpace.js'
import { pickBandSpace } from '../utils/memberHome.js'

export function useBandSpaceNavigation() {
  const bandSpaceStore = useBandSpaceStore()
  const route = useRoute()
  const router = useRouter()

  const currentSpaceId = computed(() => route.params.id || null)

  const currentSpace = computed(() => {
    if (!currentSpaceId.value) return null
    return bandSpaceStore.getById(currentSpaceId.value)
  })

  // The membership role rides along with the space list, which the band layout loads before it
  // renders anything, so this is already settled by the time a view or a section reads it.
  const isAdmin = computed(() => currentSpace.value?.role === 'admin')

  function getLastSpaceId() {
    return localStorage.getItem(LAST_BAND_SPACE_KEY)
  }

  function setLastSpaceId(id) {
    if (id) {
      localStorage.setItem(LAST_BAND_SPACE_KEY, id)
    }
  }

  function clearLastSpaceId() {
    localStorage.removeItem(LAST_BAND_SPACE_KEY)
  }

  function navigateToSpace(spaceId, routeName = BAND_SPACE_ROUTES.DASHBOARD) {
    return router.push({ name: routeName, params: { id: spaceId } })
  }

  /** Where /band leads: nowhere without a space, so its welcome page shows (#1563). */
  function handleRedirect() {
    const space = pickBandSpace(bandSpaceStore.spaces, getLastSpaceId())
    if (space) {
      router.replace({ name: BAND_SPACE_ROUTES.DASHBOARD, params: { id: space.id } })
    }
  }

  return {
    currentSpaceId,
    currentSpace,
    isAdmin,
    getLastSpaceId,
    setLastSpaceId,
    clearLastSpaceId,
    navigateToSpace,
    handleRedirect
  }
}
