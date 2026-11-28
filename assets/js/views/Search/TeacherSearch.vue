<template>
  <div class="flex flex-col gap-3 md:gap-8">
    <SearchPageHeader
      :title="t('search.teacher.heading')"
      :crumb="t('menu.search_teachers')"
      in-directory
      :cta-label="t('search.teacher.offer_lessons')"
      :cta-lead="t('search.teacher.teacher_cta')"
      :cta-link="t('search.teacher.teacher_cta_link')"
    />

    <ServiceKindRow current="teaching" />

    <!-- The filters search on their own as they change (#1075). -->
    <SearchFilterBar :active-count="activeChips.length" @clear="clearFilters">
      <Select
        v-model="filters.instrument"
        :options="teacherSearchStore.instruments"
        option-label="name"
        data-key="id"
        filter
        show-clear
        :placeholder="t('search.teacher.instrument')"
        :aria-label="t('search.teacher.instrument')"
        class="w-full lg:w-48"
      />
      <SearchWhereField v-model:city="filters.city" v-model:radius="filters.radius" />
      <Select
        v-model="filters.level"
        :options="levelOptions"
        option-label="label"
        option-value="value"
        show-clear
        :placeholder="t('search.teacher.level')"
        :aria-label="t('search.teacher.level')"
        class="w-full lg:w-40"
      />
      <Select
        v-model="filters.ageGroup"
        :options="ageGroupOptions"
        option-label="label"
        option-value="value"
        show-clear
        :placeholder="t('search.teacher.age_group')"
        :aria-label="t('search.teacher.age_group')"
        class="w-full lg:w-40"
      />
      <!-- Widens a search around a city; without one every teacher is already found. -->
      <label class="inline-flex items-center gap-2 text-sm cursor-pointer lg:ml-1">
        <ToggleSwitch v-model="filters.online" />
        {{ t('search.teacher.online') }}
      </label>
      <label class="inline-flex items-center gap-2 text-sm cursor-pointer">
        <ToggleSwitch v-model="filters.freeTrial" />
        {{ t('search.teacher.free_trial') }}
      </label>
    </SearchFilterBar>

    <SearchFilterChips :chips="activeChips" />

    <!-- No count without an answer: « Aucun prof » under the skeletons, or over an error, read as an empty search. -->
    <div v-if="!isLoading && !hasError" class="flex flex-wrap items-center gap-3">
      <h2 class="font-semibold text-surface-900 dark:text-surface-0" aria-live="polite">
        {{ resultsHeading }}
      </h2>
      <div class="flex items-center gap-2 ml-auto">
        <span id="teacher-search-sort" class="text-sm text-surface-600 dark:text-surface-400">{{ t('search.teacher.sort_label') }}</span>
        <SelectButton
          :model-value="shownOrder"
          :options="orderOptions"
          option-label="label"
          option-value="value"
          :allow-empty="false"
          aria-labelledby="teacher-search-sort"
          size="small"
          @update:model-value="filters.order = $event"
        />
      </div>
    </div>

    <Message v-if="hasError" severity="error" :closable="false">{{ t('search.teacher.error') }}</Message>

    <div v-if="isLoading" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 md:gap-8">
      <Skeleton v-for="n in 4" :key="n" height="17rem" border-radius="1rem" />
    </div>

    <template v-else-if="teacherSearchStore.teachers.length">
      <div
        class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 md:gap-8 items-stretch transition-opacity"
        :class="{ 'opacity-60': isRefreshing }"
        :aria-busy="isRefreshing"
      >
        <TeacherSearchCard
          v-for="teacher in teacherSearchStore.teachers"
          :key="teacher.username"
          :teacher="teacher"
          :instrument-slug="searchedInstrumentSlug"
          :is-playing="playingUsername === teacher.username"
          @toggle-listen="toggleListen(teacher.username)"
        />
      </div>
      <div v-if="teacherSearchStore.hasMore" class="flex justify-center md:mb-9">
        <Button
          :label="t('search.teacher.load_more')"
          :icon="isLoadingMore ? 'pi pi-spin pi-spinner' : 'pi pi-arrow-down'"
          :loading="isLoadingMore"
          severity="secondary"
          size="large"
          @click="loadMore"
        />
      </div>
    </template>

    <SearchEmptyState
      v-else-if="!hasError"
      :title="t('search.teacher.empty_title')"
      :text="t('search.teacher.empty_text')"
      :can-clear="hasFilters"
      @clear="clearFilters"
    />
  </div>
</template>

<script setup>
defineOptions({ name: 'TeacherSearch' })

import { trackUmamiEvent } from '@jaseeey/vue-umami-plugin'
import { useTitle } from '@vueuse/core'
import Button from 'primevue/button'
import Message from 'primevue/message'
import Select from 'primevue/select'
import SelectButton from 'primevue/selectbutton'
import Skeleton from 'primevue/skeleton'
import ToggleSwitch from 'primevue/toggleswitch'
import { computed, onActivated, onDeactivated, onMounted, reactive, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import SearchEmptyState from '../../components/Search/Service/SearchEmptyState.vue'
import SearchFilterBar from '../../components/Search/Service/SearchFilterBar.vue'
import SearchFilterChips from '../../components/Search/Service/SearchFilterChips.vue'
import SearchPageHeader from '../../components/Search/Service/SearchPageHeader.vue'
import SearchWhereField from '../../components/Search/Service/SearchWhereField.vue'
import ServiceKindRow from '../../components/Search/Service/ServiceKindRow.vue'
import { getAgeGroupLabel, getStudentLevelLabel } from '../../constants/teacherProfile.js'
import { intlLocale } from '../../i18n/formatLocale.js'
import { useTeacherSearchStore } from '../../store/search/teacher.js'
import { createSearchAutoRun } from '../../utils/searchAutoRun.js'
import { activeSearchFilters } from '../../utils/teacherResults.js'
import { loadNextResultsPage } from '../../utils/teacherResultsNavigation.js'
import {
  effectiveOrder,
  emptyTeacherFilters,
  instrumentOf,
  TEACHER_AGE_GROUPS,
  TEACHER_LEVELS,
  TEACHER_ORDERS,
  teacherFiltersFromUrlQuery,
  teacherSearchParams,
  teacherSearchUrlQuery
} from '../../utils/teacherSearch.js'
import TeacherSearchCard from './TeacherSearchCard.vue'

const { t } = useI18n()
const route = useRoute()
const router = useRouter()
const teacherSearchStore = useTeacherSearchStore()

const ORDER_LABEL_KEYS = {
  distance: 'search.teacher.sort.distance',
  price: 'search.teacher.sort.price',
  free_trial: 'search.teacher.sort.free_trial'
}
// By whether an instrument, then a city, is searched.
const COUNT_KEYS = {
  none_none: 'search.teacher.count',
  instrument_none: 'search.teacher.count_instrument',
  none_city: 'search.teacher.count_city',
  instrument_city: 'search.teacher.count_instrument_city'
}
const TITLE_KEYS = {
  none_none: 'search.teacher.title',
  instrument_none: 'search.teacher.title_instrument',
  none_city: 'search.teacher.title_city',
  instrument_city: 'search.teacher.title_instrument_city'
}

const filters = reactive(emptyTeacherFilters())

const isLoading = ref(true)
const isRefreshing = ref(false)
const isLoadingMore = ref(false)
const hasError = ref(false)
const playingUsername = ref(null)

const levelOptions = computed(() =>
  TEACHER_LEVELS.map((level) => ({ value: level, label: getStudentLevelLabel(level) }))
)
const ageGroupOptions = computed(() =>
  TEACHER_AGE_GROUPS.map((group) => ({ value: group, label: getAgeGroupLabel(group) }))
)
// The nearest first only once there is a city: a disabled button looked selected (#1314).
const orderOptions = computed(() =>
  TEACHER_ORDERS.filter((order) => order !== 'distance' || filters.city).map((order) => ({
    value: order,
    label: t(ORDER_LABEL_KEYS[order])
  }))
)
// What the list on screen was searched with, not the filters being changed.
const searchedInstrumentSlug = computed(() => teacherSearchStore.filters?.instrument?.slug ?? null)
// No city and no order asked: the newest first, which no button names.
const shownOrder = computed(() => effectiveOrder(filters.order, !!filters.city))

// « Filtres actifs » (#1456): the filters the search reads as set, each with its words and its ×.
const CHIPS = {
  instrument: { label: (filter) => filter.name, remove: () => (filters.instrument = null) },
  city: {
    label: (filter) =>
      t('search.service.where_value', { city: filter.city, radius: filter.radius }),
    icon: 'pi pi-map-marker',
    remove: () => (filters.city = null)
  },
  level: {
    label: (filter) => getStudentLevelLabel(filter.level),
    remove: () => (filters.level = null)
  },
  age_group: {
    label: (filter) => getAgeGroupLabel(filter.ageGroup),
    remove: () => (filters.ageGroup = null)
  },
  online: { label: () => t('search.teacher.online'), remove: () => (filters.online = false) },
  free_trial: {
    label: () => t('search.teacher.free_trial'),
    remove: () => (filters.freeTrial = false)
  }
}
const activeChips = computed(() =>
  activeSearchFilters(filters).map((filter) => ({
    key: filter.key,
    label: CHIPS[filter.key].label(filter),
    icon: CHIPS[filter.key].icon,
    remove: CHIPS[filter.key].remove
  }))
)

/**
 * Which of the instrument and the city are searched, and how a sentence names them: the heading and the title read the
 * way the server's meta does (TeacherSearchMetaDataProvider).
 */
const landing = computed(() => {
  const name = filters.instrument?.name
  return {
    variant: `${name ? 'instrument' : 'none'}_${filters.city ? 'city' : 'none'}`,
    params: { instrument: name ? instrumentOf(name, intlLocale()) : null, city: filters.city?.name }
  }
})

const resultsHeading = computed(() => {
  const count = teacherSearchStore.totalItems
  return t(COUNT_KEYS[landing.value.variant], { ...landing.value.params, count }, count)
})

// English names the instrument first: « Bass teacher », not « bass teacher ».
const capitalized = (text) => text.charAt(0).toLocaleUpperCase(intlLocale()) + text.slice(1)

const pageTitle = computed(() =>
  capitalized(t(TITLE_KEYS[landing.value.variant], landing.value.params))
)
// Not put back on unmount: the cached page unmounts after the next page has set its own title.
const documentTitle = useTitle(pageTitle, { restoreOnUnmount: false })

// --- Searching -------------------------------------------------------------------------------------------

const autoRun = createSearchAutoRun({ refresh: refreshResults, record: recordSettledSearch })
const filtersKey = computed(() => JSON.stringify(teacherSearchParams(filters)))
const hasFilters = computed(() => filtersKey.value !== '{}')
// What the list on screen was searched with: filling the filters from the address searches right after.
let searchedKey = null
// Only the latest refresh lifts the dimming, as only its answer shows.
let refreshToken = 0
// Kept alive while a visitor opens a teacher: a hidden search must not search, nor write its filters onto
// another page's address.
const isActive = ref(true)

onActivated(() => {
  isActive.value = true
  // Back from a teacher, whose page set its own title while this one was hidden.
  documentTitle.value = pageTitle.value
})
onDeactivated(() => {
  isActive.value = false
  autoRun.cancel()
  playingUsername.value = null
})

onMounted(async () => {
  const instrumentsLoaded = teacherSearchStore.loadInstruments().catch(() => {
    // Without the list the instrument filter is empty; the search itself still works.
  })
  // Only an instrument in the address needs the list before searching: its slug becomes an id.
  if (route.query.instrument) await instrumentsLoaded
  Object.assign(filters, teacherFiltersFromUrlQuery(route.query, teacherSearchStore.instruments))
  searchedKey = filtersKey.value
  try {
    await teacherSearchStore.search(filters)
  } catch {
    hasError.value = true
  }
  isLoading.value = false
})

async function refreshResults() {
  const token = ++refreshToken
  searchedKey = filtersKey.value
  isRefreshing.value = true
  hasError.value = false
  let applied = false
  try {
    applied = await teacherSearchStore.search(filters)
  } catch (error) {
    if (token === refreshToken) hasError.value = true
    throw error
  } finally {
    if (token === refreshToken) isRefreshing.value = false
  }
  if (!applied || !isActive.value) return
  playingUsername.value = null
  router.replace({ query: teacherSearchUrlQuery(filters) })
}

function recordSettledSearch() {
  trackUmamiEvent('teacher-search', {
    instrument: filters.instrument?.slug ?? null,
    city: filters.city?.name ?? null,
    results: teacherSearchStore.totalItems
  })
}

watch(filtersKey, (key) => {
  if (!isActive.value || isLoading.value || key === searchedKey) return
  autoRun.changed()
})

async function loadMore() {
  // The page after the one on screen, so a refresh still on its way lands first.
  await autoRun.settleNow()
  isLoadingMore.value = true
  try {
    await loadNextResultsPage(teacherSearchStore)
  } catch {
    hasError.value = true
  } finally {
    isLoadingMore.value = false
  }
}

function clearFilters() {
  Object.assign(filters, emptyTeacherFilters())
}

function toggleListen(username) {
  playingUsername.value = playingUsername.value === username ? null : username
}
</script>
