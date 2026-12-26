<template>
  <!-- A container, as the fields go on one row by the room the card has, not the window. -->
  <form
    class="@container flex flex-col gap-4 rounded-2xl border border-surface-200 dark:border-surface-700 bg-surface-0 dark:bg-surface-900 p-5 sm:p-6"
    aria-labelledby="home-start-title"
    novalidate
    @submit.prevent="submit"
  >
    <div class="flex flex-col gap-1">
      <h2 id="home-start-title" tabindex="-1" class="m-0 outline-none text-xl sm:text-2xl font-semibold tracking-tight text-surface-900 dark:text-surface-0">
        {{ startTitle(questions) }}
      </h2>
      <p class="m-0 text-surface-700 dark:text-surface-300">{{ startPromise(knownCity) }}</p>
    </div>

    <!-- Aligned at the top on one row, so an error stays under its own field without moving the others. -->
    <div class="flex flex-col @[44rem]:flex-row @[44rem]:items-start gap-2.5 @[44rem]:gap-3">
      <template v-if="questions.asksInstrument">
        <div class="flex flex-col gap-1 min-w-0 @[44rem]:flex-[1.3]">
          <label id="home-start-instrument-label" :for="INSTRUMENT_ID" :class="LABEL">{{ t('home.member.start.instrument') }}</label>
          <HomeLoadError v-if="hasListFailed" inline :message="t('home.member.start.instruments_load_error')" heading-id="home-start-title" @retry="loadInstruments" />
          <Select
            v-else
            v-model="instrument"
            :options="instrumentStore.instruments"
            option-label="musician_name"
            filter
            :filter-placeholder="t('home.search_form.instrument_filter')"
            :label-id="INSTRUMENT_ID"
            aria-labelledby="home-start-instrument-label"
            :placeholder="t('home.member.start.instrument_placeholder')"
            :loading="instrumentStore.instruments.length === 0"
            :invalid="instrumentError !== null"
            :pt="{ label: { 'aria-describedby': instrumentError ? 'home-start-instrument-error' : undefined } }"
            class="w-full"
          />
          <small v-if="instrumentError" id="home-start-instrument-error" :class="ERROR">{{ instrumentError }}</small>
        </div>
        <!-- Shown on the profile beside the instrument, which the server refuses without it. -->
        <div v-if="instrument" class="flex flex-col gap-1 min-w-0 @[44rem]:w-48 @[44rem]:shrink-0">
          <label id="home-start-level-label" :for="LEVEL_ID" :class="LABEL">{{ t('home.member.start.level') }}</label>
          <Select
            v-model="skillLevel"
            :options="levelOptions"
            option-label="label"
            option-value="value"
            :label-id="LEVEL_ID"
            aria-labelledby="home-start-level-label"
            :placeholder="t('home.member.start.level_placeholder')"
            :invalid="levelError !== null"
            :pt="{ label: { 'aria-describedby': levelError ? 'home-start-level-error' : undefined } }"
            class="w-full"
          />
          <small v-if="levelError" id="home-start-level-error" :class="ERROR">{{ levelError }}</small>
        </div>
      </template>
      <div v-if="questions.asksCity" class="flex flex-col gap-1 min-w-0 @[44rem]:flex-1">
        <label :for="CITY_ID" :class="LABEL">{{ t('home.member.start.city') }}</label>
        <CityAutoComplete
          ref="cityField"
          v-model="city"
          :input-id="CITY_ID"
          :placeholder="t('home.member.start.city_placeholder')"
          :invalid="cityError !== null"
          :pt="{ pcInputText: { root: { 'aria-describedby': cityError ? 'home-start-city-error' : undefined } } }"
        />
        <small v-if="cityError" id="home-start-city-error" :class="ERROR">{{ cityError }}</small>
      </div>
      <!-- Down by the height of a label, to sit beside the fields. -->
      <Button
        type="submit"
        :label="t('home.member.start.submit')"
        severity="info"
        :loading="isChecking || isSaving"
        class="@max-[44rem]:w-full shrink-0 @[44rem]:mt-6 @[44rem]:h-[2.625rem]"
      />
    </div>
    <p v-if="saveFailed" role="alert" :class="['m-0', ERROR]">{{ t('home.member.start.save_failed') }}</p>

    <div class="flex flex-col @[44rem]:flex-row @[44rem]:items-baseline @[44rem]:justify-between gap-2.5 @[44rem]:gap-6 text-sm">
      <span class="text-surface-600 dark:text-surface-300">{{ t('home.member.start.kept') }}</span>
      <button type="button" class="self-start font-semibold text-primary hover:underline cursor-pointer" :disabled="isChecking || isSaving" @click="$emit('skip')">
        {{ t('home.member.start.skip') }}
      </button>
    </div>
  </form>
</template>

<script setup>
import Button from 'primevue/button'
import Select from 'primevue/select'
import { computed, nextTick, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRequiredCity } from '../../../composables/useRequiredCity.js'
import { useInstrumentStore } from '../../../store/attribute/instrument.js'
import { startPromise, startTitle } from '../../../utils/memberStart.js'
import { skillLevelOptions } from '../../../utils/skillLevel.js'
import CityAutoComplete from '../../Global/CityAutoComplete.vue'
import HomeLoadError from '../HomeLoadError.vue'

/**
 * In the search's place while the home does not know what the member plays, or where (#1608): it asks
 * for what is missing, and the page saves it. The button always answers, saying what it lacks.
 */
const LABEL = 'text-sm font-medium text-surface-900 dark:text-surface-0'
const ERROR = 'text-sm text-red-700 dark:text-red-400'

const INSTRUMENT_ID = 'home-start-instrument'
const LEVEL_ID = 'home-start-level'
const CITY_ID = 'home-start-city'

const props = defineProps({
  /** See `startQuestions`. */
  questions: { type: Object, required: true },
  /** The city of the profile, when only the instrument is missing. */
  knownCity: { type: Object, default: null },
  isSaving: { type: Boolean, default: false },
  saveFailed: { type: Boolean, default: false }
})

const emit = defineEmits(['answer', 'skip'])

const { t } = useI18n()
const instrumentStore = useInstrumentStore()

const instrument = ref(null)
const skillLevel = ref(null)
const { city, cityField, cityError, resolveCity } = useRequiredCity()
const instrumentError = ref(null)
const levelError = ref(null)
const isChecking = ref(false)
const hasListFailed = ref(false)

const levelOptions = computed(() => skillLevelOptions())

watch(instrument, () => {
  instrumentError.value = null
})
watch(skillLevel, () => {
  levelError.value = null
})

async function loadInstruments() {
  hasListFailed.value = false
  try {
    await instrumentStore.loadInstruments()
  } catch {
    hasListFailed.value = true
  }
}

onMounted(() => {
  if (instrumentStore.instruments.length === 0) loadInstruments()
})

function checkInstrument() {
  if (!instrument.value) instrumentError.value = t('home.member.start.instrument_missing')
  else if (!skillLevel.value) levelError.value = t('home.member.start.level_missing')
}

async function submit() {
  if (isChecking.value || props.isSaving) return

  const { asksInstrument, asksCity } = props.questions
  isChecking.value = true
  if (asksInstrument) checkInstrument()
  const pickedCity = asksCity ? await resolveCity() : null
  isChecking.value = false

  if (instrumentError.value || levelError.value || (asksCity && !pickedCity)) {
    await nextTick()
    focusFirstError()
    return
  }
  emit('answer', {
    instrument: asksInstrument ? instrument.value : null,
    skillLevel: asksInstrument ? skillLevel.value : null,
    city: pickedCity
  })
}

// The field's error is read out with it.
function focusFirstError() {
  const field = [
    [instrumentError, INSTRUMENT_ID],
    [levelError, LEVEL_ID],
    [cityError, CITY_ID]
  ].find(([error]) => error.value)
  if (field) document.getElementById(field[1])?.focus()
}
</script>
