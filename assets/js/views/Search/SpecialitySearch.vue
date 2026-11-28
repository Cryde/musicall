<template>
  <div class="flex flex-col gap-3 md:gap-8">
    <SearchPageHeader
      :title="t(config.text.heading)"
      :crumb="t(SERVICE_KINDS[kind].search.menuKey)"
      in-directory
      :cta-label="t('search.service.offer_services')"
      :cta-lead="t(config.text.cta)"
      :cta-link="t('search.service.cta_link')"
    />

    <ServiceKindRow :current="kind" />

    <!-- The filters search on their own as they change. -->
    <SearchFilterBar :active-count="activeChips.length" @clear="clearFilters">
      <Select
        v-model="filters.speciality"
        :options="specialityOptions"
        option-label="label"
        option-value="value"
        show-clear
        :placeholder="t('search.service.speciality')"
        :aria-label="t('search.service.speciality')"
        class="w-full lg:w-52"
      />
      <SearchWhereField v-model:city="filters.city" v-model:radius="filters.radius" />
      <Select
        v-model="filters.style"
        :options="styleStore.styles || []"
        option-label="name"
        data-key="id"
        filter
        show-clear
        :placeholder="t('search.service.style')"
        :aria-label="t('search.service.style')"
        class="w-full lg:w-48"
      />
      <!-- Widens a search around a city; without one every member is already found. -->
      <label v-if="config.hasOnline" class="inline-flex items-center gap-2 text-sm cursor-pointer lg:ml-1">
        <ToggleSwitch v-model="filters.online" />
        {{ t(config.text.online) }}
      </label>
    </SearchFilterBar>

    <SearchFilterChips :chips="activeChips" />

    <!-- No count without an answer: « Aucun photographe » under the skeletons, or over an error, read as an empty search. -->
    <h2 v-if="!isLoading && !hasError" class="font-semibold text-surface-900 dark:text-surface-0" aria-live="polite">
      {{ t(SERVICE_KINDS[kind].search.countKey, { count: totalItems }, totalItems) }}
    </h2>

    <Message v-if="hasError" severity="error" :closable="false">{{ t('search.service.error') }}</Message>

    <div v-if="isLoading" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 md:gap-8">
      <Skeleton v-for="n in 4" :key="n" height="17rem" border-radius="1rem" />
    </div>

    <template v-else-if="results.length">
      <div
        class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 md:gap-8 items-stretch transition-opacity"
        :class="{ 'opacity-60': isRefreshing }"
        :aria-busy="isRefreshing"
      >
        <SpecialitySearchCard
          v-for="result in results"
          :key="result.username"
          :result="result"
          :page-route="SERVICE_KINDS[kind].pageRoute"
          :speciality-keys="config.specialityKeys"
          :unit-keys="config.unitKeys"
          :days="config.daysField ? result[config.daysField] : null"
          :searched-style-id="filters.style?.id ?? null"
        />
      </div>
      <div v-if="hasMore" class="flex justify-center md:mb-9">
        <Button
          :label="t(config.text.loadMore)"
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
      :title="t(config.text.emptyTitle)"
      :text="t(config.text.emptyText)"
      :can-clear="hasFilters"
      @clear="clearFilters"
    />
  </div>
</template>

<script setup>
import { useTitle } from '@vueuse/core'
import Button from 'primevue/button'
import Message from 'primevue/message'
import Select from 'primevue/select'
import Skeleton from 'primevue/skeleton'
import ToggleSwitch from 'primevue/toggleswitch'
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import serviceSearchApi from '../../api/service/serviceSearch.js'
import SearchEmptyState from '../../components/Search/Service/SearchEmptyState.vue'
import SearchFilterBar from '../../components/Search/Service/SearchFilterBar.vue'
import SearchFilterChips from '../../components/Search/Service/SearchFilterChips.vue'
import SearchPageHeader from '../../components/Search/Service/SearchPageHeader.vue'
import SearchWhereField from '../../components/Search/Service/SearchWhereField.vue'
import ServiceKindRow from '../../components/Search/Service/ServiceKindRow.vue'
import { SERVICE_KINDS } from '../../constants/serviceKinds.js'
import { SPECIALITY_SEARCHES } from '../../constants/specialitySearches.js'
import { useStyleStore } from '../../store/attribute/style.js'
import { createSearchAutoRun } from '../../utils/searchAutoRun.js'
import {
  emptySpecialityFilters,
  specialityFiltersFromUrlQuery,
  specialitySearchParams,
  specialitySearchUrlQuery
} from '../../utils/specialitySearch.js'
import SpecialitySearchCard from './SpecialitySearchCard.vue'

/** The searches by speciality (#1410, #1411), on the teacher search's model, drawn like the musician search (#1456). */
const props = defineProps({
  /** A ServiceKind value of SPECIALITY_SEARCHES, from the route. */
  kind: { type: String, required: true }
})

const { t } = useI18n()
const route = useRoute()
const router = useRouter()
const styleStore = useStyleStore()

const config = computed(() => SPECIALITY_SEARCHES[props.kind])
const specialities = computed(() => Object.keys(config.value.specialityKeys))
const idPrefix = computed(() => `${props.kind}-search`)

const filters = reactive(emptySpecialityFilters())

const results = ref([])
const totalItems = ref(0)
const currentPage = ref(1)
const hasMore = computed(() => results.value.length < totalItems.value)
const isLoading = ref(true)
const isRefreshing = ref(false)
const isLoadingMore = ref(false)
const hasError = ref(false)

const specialityOptions = computed(() =>
  specialities.value.map((speciality) => ({
    value: speciality,
    label: t(config.value.specialityKeys[speciality])
  }))
)
// « Filtres actifs » (#1456). « À distance aussi » only widens a search around a city, so alone it is not one.
const activeChips = computed(() =>
  [
    filters.speciality && {
      key: 'speciality',
      label: t(config.value.specialityKeys[filters.speciality]),
      remove: () => (filters.speciality = null)
    },
    filters.city && {
      key: 'city',
      label: t('search.service.where_value', { city: filters.city.name, radius: filters.radius }),
      icon: 'pi pi-map-marker',
      remove: () => (filters.city = null)
    },
    filters.style && {
      key: 'style',
      label: filters.style.name,
      remove: () => (filters.style = null)
    },
    filters.city &&
      filters.online && {
        key: 'online',
        label: t(config.value.text.online),
        remove: () => (filters.online = false)
      }
  ].filter(Boolean)
)

useTitle(() => t(config.value.text.title), { restoreOnUnmount: false })

const autoRun = createSearchAutoRun({ refresh: refreshResults, record: () => {} })
const filtersKey = computed(() => JSON.stringify(specialitySearchParams(filters)))
const hasFilters = computed(() => filtersKey.value !== '{}')
// What the list on screen was searched with: filling the filters from the address searches right after.
let searchedKey = null
// Only the latest refresh lifts the dimming, as only its answer shows.
let refreshToken = 0
// The filters search as they change, so two answers can cross: only the latest one shows.
let latestRequest = 0
// A search answering after the visitor left must not write onto another address.
let isActive = true

/** `params` from specialitySearchParams(); a page past the first is added to the list. Whether its answer shows. */
async function search(params) {
  const request = ++latestRequest
  const data = await serviceSearchApi.search(config.value.apiRoute, params)
  if (request !== latestRequest) return false

  const page = params.page ?? 1
  results.value = page > 1 ? [...results.value, ...data.member] : data.member
  totalItems.value = data.totalItems
  currentPage.value = page
  return true
}

/** The filters the address holds, then the search: on the way in, and when the menu switches kind. */
async function start() {
  isLoading.value = true
  hasError.value = false
  autoRun.cancel()
  const stylesLoaded = (
    styleStore.styles?.length ? Promise.resolve() : styleStore.loadStyles()
  ).catch(() => {
    // Without the list the style filter is empty; the search itself still works.
  })
  // Only a style in the address needs the list before searching: its slug becomes an id.
  if (route.query.style) await stylesLoaded
  Object.assign(
    filters,
    specialityFiltersFromUrlQuery(route.query, styleStore.styles || [], specialities.value)
  )
  // Only a kind given remotely is searched that way.
  if (!config.value.hasOnline) filters.online = false
  searchedKey = filtersKey.value
  try {
    await search(specialitySearchParams(filters))
  } catch {
    hasError.value = true
  }
  isLoading.value = false
}

onMounted(start)
watch(() => props.kind, start)
onBeforeUnmount(() => {
  isActive = false
  autoRun.cancel()
})

async function refreshResults() {
  const token = ++refreshToken
  searchedKey = filtersKey.value
  isRefreshing.value = true
  hasError.value = false
  let applied = false
  try {
    applied = await search(specialitySearchParams(filters))
  } catch (error) {
    if (token === refreshToken) hasError.value = true
    throw error
  } finally {
    if (token === refreshToken) isRefreshing.value = false
  }
  if (!applied || !isActive) return
  router.replace({ query: specialitySearchUrlQuery(filters) })
}

watch(filtersKey, (key) => {
  if (isLoading.value || key === searchedKey) return
  autoRun.changed()
})

async function loadMore() {
  // The page after the one on screen, so a refresh still on its way lands first.
  await autoRun.settleNow()
  isLoadingMore.value = true
  try {
    await search(specialitySearchParams(filters, currentPage.value + 1))
  } catch {
    hasError.value = true
  } finally {
    isLoadingMore.value = false
  }
}

function clearFilters() {
  Object.assign(filters, emptySpecialityFilters())
}
</script>
