<template>
  <form
    class="flex flex-col gap-3 rounded-2xl border border-surface-200 dark:border-surface-700 bg-surface-50 dark:bg-surface-950 p-3 sm:p-4"
    role="search"
    :aria-label="t('home.search_form.aria_label')"
    @submit.prevent="submit"
  >
    <SelectButton
      v-model="lookingFor"
      :options="lookingForOptions"
      option-label="label"
      option-value="value"
      :allow-empty="false"
      :aria-label="t('home.search_form.looking_for_aria_label')"
      class="w-full sm:w-auto sm:self-start max-w-full max-sm:[&_.p-togglebutton]:flex-1"
    >
      <template #option="{ option }">
        <span class="sm:hidden">{{ option.short }}</span>
        <span class="hidden sm:inline">{{ option.label }}</span>
      </template>
    </SelectButton>

    <!-- On a phone the labels are read out but not shown: the placeholders already say what goes where. -->
    <div class="flex flex-col md:flex-row md:flex-wrap gap-2 sm:gap-3 md:items-end">
      <div class="flex flex-col gap-1 flex-1 min-w-0">
        <label id="home-search-instrument" class="max-sm:sr-only text-sm font-medium text-surface-700 dark:text-surface-200">
          {{ t('home.search_form.instrument') }}
        </label>
        <Select
          v-model="instrument"
          :options="instrumentStore.instruments"
          option-label="musician_name"
          filter
          show-clear
          :placeholder="t('home.search_form.instrument_placeholder')"
          aria-labelledby="home-search-instrument"
          :loading="instrumentStore.instruments.length === 0"
          class="w-full"
        />
      </div>
      <div class="flex flex-col gap-1 flex-1 min-w-0">
        <label for="home-search-city" class="max-sm:sr-only text-sm font-medium text-surface-700 dark:text-surface-200">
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
      <!-- Under the field on a phone, on its own line under the whole row from md: the column is too narrow there. -->
      <small v-if="cityError" id="home-search-city-error" role="alert" class="md:order-last md:basis-full text-sm text-red-700 dark:text-red-400">
        {{ cityError }}
      </small>
      <Button
        type="submit"
        :label="t('home.search_form.submit')"
        icon="pi pi-search"
        severity="info"
        :loading="isCityLoading || isSubmitting"
        :disabled="isCityLoading || isSubmitting"
        class="md:h-[2.625rem] shrink-0"
      />
    </div>
  </form>
</template>

<script setup>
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
const { t } = useI18n()

// A phone gets the short labels, so the two options fit on one line.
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

const lookingFor = ref(LOOKING_FOR_MUSICIAN)
const instrument = ref(null)
const city = ref(null)
const cityField = ref(null)
const isCityLoading = ref(false)
const isSubmitting = ref(false)
const cityError = ref(null)

watch(city, () => {
  cityError.value = null
})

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
