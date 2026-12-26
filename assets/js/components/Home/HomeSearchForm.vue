<template>
  <!-- A container, because its column has less room at 1024px, beside the hero's cards, than at 768px. -->
  <form
    class="@container flex flex-col gap-3 rounded-2xl border border-surface-200 dark:border-surface-700 bg-surface-50 dark:bg-surface-950 p-3 sm:p-4"
    role="search"
    :aria-label="t('home.search_form.aria_label')"
    @submit.prevent="submit"
  >
    <div class="flex flex-col gap-1.5">
      <!-- Shown with the short options, which read « Un musicien » as « I am one » without it. -->
      <span id="home-search-looking-for" class="@md:hidden text-sm font-medium text-surface-700 dark:text-surface-200">
        {{ t('home.search_form.looking_for') }}
      </span>
      <SelectButton
        v-model="lookingFor"
        :options="lookingForOptions"
        option-label="label"
        option-value="value"
        :allow-empty="false"
        aria-labelledby="home-search-looking-for"
        class="@md:self-start @max-md:[&_.p-togglebutton]:flex-1"
      >
        <template #option="{ option }">
          <span class="@md:hidden">{{ option.short }}</span>
          <span class="hidden @md:inline">{{ option.label }}</span>
        </template>
      </SelectButton>
    </div>

    <!-- Stacked, the labels are read out but not shown: the placeholders already say what goes where. -->
    <div class="flex flex-col @md:flex-row @md:flex-wrap gap-2 sm:gap-3 @md:items-end">
      <div class="flex flex-col gap-1 @md:flex-[1.5] min-w-0">
        <label id="home-search-instrument" class="@max-md:sr-only text-sm font-medium text-surface-700 dark:text-surface-200">
          {{ t('home.search_form.instrument') }}
        </label>
        <Select
          v-model="instrument"
          :options="instrumentStore.instruments"
          option-label="musician_name"
          filter
          :filter-placeholder="t('home.search_form.instrument_filter')"
          show-clear
          :placeholder="t('home.search_form.instrument_placeholder')"
          aria-labelledby="home-search-instrument"
          :loading="instrumentStore.instruments.length === 0"
          class="w-full"
        />
      </div>
      <div class="flex flex-col gap-1 @md:flex-1 min-w-0">
        <label for="home-search-city" class="@max-md:sr-only text-sm font-medium text-surface-700 dark:text-surface-200">
          {{ t('home.search_form.city') }}
        </label>
        <CityAutoComplete
          ref="cityField"
          v-model="city"
          v-model:loading="isCityLoading"
          input-id="home-search-city"
          :placeholder="t('home.search_form.city_placeholder')"
          :invalid="cityError !== null"
          :pt="{ pcInputText: { root: { 'aria-describedby': cityError ? 'home-search-city-error' : undefined } } }"
        />
      </div>
      <!-- On its own line: under the field when stacked, under both fields or the whole row otherwise.
           Under 33rem the three do not fit in a row without cutting the placeholders. -->
      <small v-if="cityError" id="home-search-city-error" role="alert" class="@md:basis-full @[33rem]:order-last text-sm text-red-700 dark:text-red-400">
        {{ cityError }}
      </small>
      <Button
        type="submit"
        :label="t('home.search_form.submit')"
        icon="pi pi-search"
        severity="info"
        :loading="isCityLoading || isSubmitting"
        :disabled="isCityLoading || isSubmitting"
        class="@md:h-[2.625rem] @max-[33rem]:w-full shrink-0"
      />
    </div>
  </form>
</template>

<script setup>
import { whenever } from '@vueuse/core'
import Button from 'primevue/button'
import Select from 'primevue/select'
import SelectButton from 'primevue/selectbutton'
import { computed, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'
import { useInstrumentStore } from '../../store/attribute/instrument.js'
import { isUnresolvedCity } from '../../utils/cityPick.js'
import {
  LOOKING_FOR_BAND,
  LOOKING_FOR_MUSICIAN,
  musicianSearchRoute
} from '../../utils/homeSearch.js'
import CityAutoComplete from '../Global/CityAutoComplete.vue'

/** The homepage's way into the musician search (#1074): it only builds the search page's link. */
const props = defineProps({
  initialLookingFor: { type: String, default: LOOKING_FOR_MUSICIAN },
  initialInstrumentId: { type: String, default: null },
  initialCity: { type: Object, default: null }
})

const { t } = useI18n()

// The short labels, so the two options fit on one line in a narrow column.
const lookingForOptions = computed(() => [
  {
    label: t('home.search_form.looking_for_musician'),
    short: t('home.search_form.looking_for_musician_short'),
    value: LOOKING_FOR_MUSICIAN
  },
  {
    label: t('home.search_form.looking_for_band'),
    short: t('home.search_form.looking_for_band_short'),
    value: LOOKING_FOR_BAND
  }
])

const router = useRouter()
const instrumentStore = useInstrumentStore()

const lookingFor = ref(props.initialLookingFor)
const instrument = ref(null)
const city = ref(props.initialCity)
const cityField = ref(null)
const isCityLoading = ref(false)
const isSubmitting = ref(false)
const cityError = ref(null)

watch(city, () => {
  cityError.value = null
})

// The member home lets them change the city just below the form.
watch(
  () => props.initialCity,
  (initialCity) => {
    city.value = initialCity
  }
)

// Only once: the list can be loaded again later, by the announce modal, over what was picked since.
whenever(
  () => instrumentStore.instruments.find(({ id }) => id === props.initialInstrumentId),
  (initialInstrument) => {
    instrument.value = initialInstrument
  },
  { immediate: true, once: true }
)

onMounted(() => {
  if (instrumentStore.instruments.length === 0) instrumentStore.loadInstruments()
})

async function submit() {
  if (isCityLoading.value || isSubmitting.value) return

  isSubmitting.value = true
  const typedCity = city.value
  try {
    const searchedCity = await cityField.value.pickFirstSuggestion()
    // Searching everywhere instead would pass for results near the city.
    if (isUnresolvedCity(searchedCity)) {
      // Typed over during the lookup: nothing is known about the new text yet.
      if (searchedCity !== typedCity) return
      cityError.value = cityField.value.hasLookupFailed
        ? t('home.search_form.city_lookup_failed')
        : t('home.search_form.city_not_found')
      return
    }
    await router.push(
      musicianSearchRoute({
        lookingFor: lookingFor.value,
        instrument: instrument.value,
        city: searchedCity
      })
    )
  } finally {
    isSubmitting.value = false
  }
}
</script>
