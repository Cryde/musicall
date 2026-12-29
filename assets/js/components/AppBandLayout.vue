<template>
  <div class="relative bg-surface-50 dark:bg-surface-950" :class="fillsHeight ? 'min-h-dvh' : 'min-h-[50rem]'">
    <Toast />
    <template v-if="isLoading">
      <div class="flex items-center justify-center min-h-[50rem]">
        <i class="pi pi-spin pi-spinner text-4xl"></i>
      </div>
    </template>
    <template v-else-if="hasError">
      <div class="flex flex-col items-center justify-center min-h-[50rem] gap-4">
        <i class="pi pi-exclamation-circle text-6xl text-red-500"></i>
        <p class="text-surface-600 dark:text-surface-400">
          {{ t('band_space.layout.load_error') }}
        </p>
        <Button :label="t('band_space.layout.retry')" icon="pi pi-refresh" @click="retry" />
      </div>
    </template>
    <template v-else>
      <SkipLink />
      <!-- Hidden rather than removed: the bell in it keeps the live updates and the counts going. -->
      <div v-show="!chromeHidden" class="contents">
        <MenuBand @open-search="paletteVisible = true" />
      </div>
      <CommandPalette v-model:visible="paletteVisible" />
      <div class="flex">
        <aside
          v-if="!isOutsider && !chromeHidden"
          class="hidden lg:block w-[var(--band-sidebar-width)] shrink-0 sticky top-16 h-[calc(100dvh-4rem)] bg-surface-0 dark:bg-surface-900 border-r border-surface-200 dark:border-surface-700 self-start transition-[width] duration-150"
        >
          <BandSidebar
            v-model:collapsed="sidebarCollapsed"
            :disabled="bandSpaceStore.isCreating"
            :show-toggle="true"
          />
        </aside>
        <main id="main-content" tabindex="-1" class="flex-1 min-w-0 bg-surface-200 dark:bg-surface-950">
          <div :class="contentClass">
            <!-- Pending deletion is shown on every module, not only in the settings: the grace period is
                 the members' window to retrieve their files, so they have to see it wherever they are. The
                 discussion says it itself, in place of its text box. -->
            <div
              v-if="deletionScheduledFor && route.name !== BAND_SPACE_ROUTES.CHAT"
              role="alert"
              class="flex items-start gap-3 rounded-xl border border-amber-500/40 bg-amber-500/10 px-4 py-3 text-sm text-amber-800 dark:text-amber-300"
            >
              <i class="pi pi-exclamation-triangle mt-0.5" aria-hidden="true" />
              <i18n-t keypath="band_space.layout.deletion_banner" tag="p" class="flex-1 min-w-0">
                <template #date>
                  <strong>{{ formatDateLong(deletionScheduledFor) }}</strong>
                </template>
                <template #link>
                  <RouterLink
                    :to="{ name: BAND_SPACE_ROUTES.PARAMETERS, params: { id: route.params.id }, query: { section: 'danger' } }"
                    class="underline"
                  >
                    {{ t('band_space.layout.manage_deletion') }}
                  </RouterLink>
                </template>
              </i18n-t>
            </div>
            <!-- The same screen whether the space does not exist or the member is not in it: the list
                 cannot tell them apart, and saying which would tell a stranger the space exists. -->
            <section
              v-if="isOutsider"
              class="flex flex-col items-center gap-4 max-w-xl mx-auto py-12 lg:py-20 text-center"
              aria-labelledby="band-space-outsider-title"
            >
              <i class="pi pi-lock text-5xl text-surface-400" aria-hidden="true" />
              <h1 id="band-space-outsider-title" class="m-0 text-2xl md:text-3xl font-semibold text-surface-900 dark:text-surface-0">
                {{ t('band_space.layout.outsider_title') }}
              </h1>
              <p class="m-0 text-surface-600 dark:text-surface-300">{{ t('band_space.layout.outsider_body') }}</p>
              <Button
                as="router-link"
                :to="{ name: BAND_SPACE_ROUTES.INDEX }"
                :label="t('band_space.layout.outsider_my_spaces')"
                icon="pi pi-arrow-right"
                icon-pos="right"
              />
            </section>
            <!-- Force remount on space switch so module views never retain
                 another space's bandSpaceId or store state. -->
            <router-view v-else :key="route.params.id" />
          </div>
        </main>
      </div>
    </template>
  </div>
</template>

<script setup>
import { useTitle } from '@vueuse/core'
import Button from 'primevue/button'
import Toast from 'primevue/toast'
import { useToast } from 'primevue/usetoast'
import { computed, onMounted, onUnmounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute } from 'vue-router'
import { useBandLayoutFocus } from '../composables/useBandLayoutFocus.js'
import { useBandSpaceLiveRefresh } from '../composables/useBandSpaceLiveRefresh.js'
import { useBandSpaceNavigation } from '../composables/useBandSpaceNavigation.js'
import { usePendingActionResumer } from '../composables/usePendingAction.js'
import { BAND_SPACE_ROUTES, SECTION_NAMES } from '../constants/bandSpace.js'
import { useBandSpaceStore } from '../store/bandSpace/bandSpace.js'
import { BAND_SPACE_CREATE_ACTION, bandSpaceCreateName } from '../utils/bandSpaceCreateAction.js'
import { formatDateLong } from '../utils/date.js'
import MenuBand from '../views/Global/MenuBand.vue'
import BandSidebar from './BandSpace/BandSidebar.vue'
import CommandPalette from './BandSpace/CommandPalette.vue'
import SkipLink from './SkipLink.vue'

const bandSpaceStore = useBandSpaceStore()
const route = useRoute()
const toast = useToast()
const { t } = useI18n()

const { currentSpace, setLastSpaceId, handleRedirect } = useBandSpaceNavigation()

const deletionScheduledFor = computed(() => currentSpace.value?.deletion_scheduled_datetime ?? null)

// A page that fills the viewport (meta.fillViewport) gets the screen's height and scrolls inside itself;
// when the header goes (useBandLayoutFocus says when), it gets the whole screen and no padding. Any
// other page in « Plein écran » keeps a narrow margin.
const { fillsViewport, fillsHeight, chromeHidden } = useBandLayoutFocus()
const contentClass = computed(() => {
  if (fillsViewport.value) {
    return chromeHidden.value
      ? 'h-dvh flex flex-col overflow-hidden'
      : 'h-[calc(100dvh-4rem)] px-5 py-4 lg:px-7 lg:py-5 flex flex-col gap-3 overflow-hidden'
  }
  if (chromeHidden.value) return 'p-3 md:p-4 flex flex-col gap-4'
  const height = fillsHeight.value ? 'min-h-[calc(100dvh-4rem)]' : ''

  return `px-6 py-8 md:px-12 lg:pl-8 lg:pr-20 flex flex-col gap-8 ${height}`
})

const isLoading = ref(true)
const hasError = ref(false)
// A space in the URL that is not in the member's list (#1304), decided once the list is loaded.
const isOutsider = ref(false)
const paletteVisible = ref(false)

/**
 * Bound here rather than globally on purpose: outside a band space there is nothing for the palette
 * to search, and swallowing the browser's own Ctrl+K on the rest of the site would be a regression.
 */
function handleSearchShortcut(event) {
  if (event.key?.toLowerCase() !== 'k' || !(event.ctrlKey || event.metaKey)) {
    return
  }
  // No space of the member's in the URL means no space to search, so leave the shortcut alone.
  if (!currentSpace.value) {
    return
  }

  event.preventDefault()
  paletteVisible.value = true
}

// Desktop sidebar collapse state — persists across reloads and drives the
// --band-sidebar-width CSS variable so the aside, the navbar logo zone,
// and any future consumer stay in sync via one declaration.
const SIDEBAR_COLLAPSED_KEY = 'bandSidebarCollapsed'
const SIDEBAR_WIDTH_EXPANDED = '11rem'
const SIDEBAR_WIDTH_COLLAPSED = '4rem'

const sidebarCollapsed = ref(false)
try {
  sidebarCollapsed.value = window.localStorage.getItem(SIDEBAR_COLLAPSED_KEY) === '1'
} catch {
  // localStorage may throw in privacy modes — fall back to expanded.
}

watch(
  sidebarCollapsed,
  (collapsed) => {
    document.documentElement.style.setProperty(
      '--band-sidebar-width',
      collapsed ? SIDEBAR_WIDTH_COLLAPSED : SIDEBAR_WIDTH_EXPANDED
    )
    try {
      window.localStorage.setItem(SIDEBAR_COLLAPSED_KEY, collapsed ? '1' : '0')
    } catch {
      // ignore
    }
  },
  { immediate: true }
)

// Page title based on current space and route. The pipe goes in as a parameter because vue-i18n
// reads a literal one as a plural separator.
const TITLE_SEPARATOR = '|'
const pageTitle = computed(() => {
  const spaceName = currentSpace.value?.name
  const routeName = route.name
  const section = SECTION_NAMES[routeName] || t('band_space.module_name.band_space')

  if (spaceName) {
    return t('band_space.layout.page_title_with_space', {
      section,
      space: spaceName,
      separator: TITLE_SEPARATOR
    })
  }
  return t('band_space.layout.page_title', { section, separator: TITLE_SEPARATOR })
})

// Not through unhead, which would put the default title back over the next page's.
useTitle(pageTitle)

// A rename, a role change or a scheduled deletion of the open space reaches the header, the sidebar
// and the deletion banner, which all read the space list. Quietly: a blip keeps the list on screen.
useBandSpaceLiveRefresh({
  bandSpaceId: () => route.params.id ?? null,
  modules: ['settings'],
  refresh: () => bandSpaceStore.loadMyBandSpaces({ quiet: true })
})

onMounted(() => {
  loadSpaces()
  window.addEventListener('keydown', handleSearchShortcut)
})

// Creating a space a visitor started before signing up (#1304). Answered at once: on /band a member who has
// spaces is redirected while the list loads, and the dialog lives in the store, so it follows them. A member at
// the limit still gets the dialog, whose submit shows the server's refusal.
usePendingActionResumer(BAND_SPACE_CREATE_ACTION, (payload) => ({
  label: t('band_space.selector.create'),
  resume: () => bandSpaceStore.openCreateModal(bandSpaceCreateName(payload))
}))

function checkMembership() {
  isOutsider.value = Boolean(route.params.id) && !currentSpace.value
}

onUnmounted(() => {
  window.removeEventListener('keydown', handleSearchShortcut)
  // Left with the browser's Back button: the next visit to /band must not find the create dialog open.
  bandSpaceStore.closeCreateModal()
})

async function loadSpaces() {
  isLoading.value = true
  hasError.value = false

  try {
    await bandSpaceStore.loadMyBandSpaces()

    if (route.name === BAND_SPACE_ROUTES.INDEX) {
      handleRedirect()
    } else {
      checkMembership()
    }
  } catch (error) {
    hasError.value = true
    toast.add({
      severity: 'error',
      summary: t('band_space.common.error'),
      detail: t('band_space.layout.load_spaces_error'),
      life: 5000
    })
  } finally {
    isLoading.value = false
  }
}

function retry() {
  loadSpaces()
}

// Watch for route changes
watch(
  () => route.name,
  (newName) => {
    if (isLoading.value || hasError.value) return

    if (newName === BAND_SPACE_ROUTES.INDEX) {
      handleRedirect()
    }
  }
)

// Watch for space ID changes in URL and save to localStorage
watch(
  () => route.params.id,
  (newId) => {
    if (newId) {
      setLastSpaceId(newId)
    }

    if (isLoading.value || hasError.value) return

    checkMembership()
  },
  { immediate: true }
)
</script>
