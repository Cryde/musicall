<template>
  <form
    class="flex flex-col gap-3 rounded-xl border border-primary-200 dark:border-surface-700 bg-primary-50 dark:bg-surface-900 p-4"
    aria-labelledby="home-member-city-title"
    @submit.prevent="submit"
  >
    <div class="flex flex-col gap-1">
      <label id="home-member-city-title" :for="CITY_ID" class="font-semibold text-surface-900 dark:text-surface-0">
        {{ t('home.member.city_prompt.label') }}
      </label>
      <span class="text-sm text-surface-700 dark:text-surface-300">
        {{ t('home.member.city_prompt.intro') }}
      </span>
    </div>
    <div class="flex flex-col sm:flex-row sm:items-start gap-2">
      <div class="flex flex-col gap-1 min-w-0 sm:flex-1">
        <CityAutoComplete
          ref="cityField"
          v-model="city"
          :input-id="CITY_ID"
          :placeholder="t('home.member.city_prompt.placeholder')"
          :invalid="cityError !== null"
          :pt="{ pcInputText: { root: { 'aria-describedby': cityError ? 'home-member-city-error' : undefined } } }"
        />
        <small v-if="cityError" id="home-member-city-error" class="text-sm text-red-700 dark:text-red-400">{{ cityError }}</small>
      </div>
      <div class="flex gap-2">
        <Button type="submit" :label="t('home.member.city_prompt.save')" :loading="isChecking || isSaving" />
        <Button v-if="cancellable" type="button" :label="t('home.member.city_prompt.cancel')" severity="secondary" :disabled="isSaving" @click="$emit('cancel')" />
      </div>
    </div>
    <small class="text-surface-600 dark:text-surface-300">{{ t('home.member.city_prompt.hint') }}</small>
    <small v-if="saveFailed" role="alert" class="text-red-700 dark:text-red-400">{{ t('home.member.city_prompt.error') }}</small>
  </form>
</template>

<script setup>
import Button from 'primevue/button'
import { nextTick, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRequiredCity } from '../../../composables/useRequiredCity.js'
import CityAutoComplete from '../../Global/CityAutoComplete.vue'

/** Asks a member for their city on the home (#1079), which the page saves as their profile location. */
const CITY_ID = 'home-member-city'

const props = defineProps({
  /** The city the member already gave, when they change it. */
  currentCity: { type: Object, default: null },
  /** Offered when the member changes a city they already gave. */
  cancellable: { type: Boolean, default: false },
  isSaving: { type: Boolean, default: false },
  saveFailed: { type: Boolean, default: false }
})

const emit = defineEmits(['answer', 'cancel'])

const { t } = useI18n()

const { city, cityField, cityError, resolveCity } = useRequiredCity(props.currentCity)
const isChecking = ref(false)

// Only when the member asked to change it: the page's own question must not take the focus as it loads.
onMounted(() => {
  if (props.cancellable) focusCity()
})

function focusCity() {
  document.getElementById(CITY_ID)?.focus()
}

async function submit() {
  if (isChecking.value || props.isSaving) return

  isChecking.value = true
  const pickedCity = await resolveCity()
  isChecking.value = false

  if (pickedCity) {
    emit('answer', pickedCity)
  } else if (cityError.value) {
    await nextTick()
    focusCity()
  }
}
</script>
