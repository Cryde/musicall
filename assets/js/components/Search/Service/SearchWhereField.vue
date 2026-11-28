<template>
  <div class="w-full lg:w-auto">
    <button
      type="button"
      class="p-select w-full lg:w-52 h-[2.625rem] flex items-center gap-2 px-3 text-left"
      :aria-label="t('search.service.where_aria', { place: label })"
      :aria-expanded="isOpen"
      aria-haspopup="dialog"
      @click="(event) => panel.toggle(event)"
    >
      <i class="pi pi-map-marker text-sm text-surface-500" aria-hidden="true" />
      <span :class="['flex-1 truncate', city ? 'text-surface-900 dark:text-surface-0' : 'text-surface-500 dark:text-surface-400']">
        {{ label }}
      </span>
      <i class="pi pi-chevron-down text-surface-500 text-sm" aria-hidden="true" />
    </button>
    <Popover ref="panel" @show="isOpen = true" @hide="handleHide">
      <div class="flex flex-col gap-3 w-72">
        <label :for="`${id}-city`" class="text-sm font-medium">{{ t('search.service.where') }}</label>
        <CityAutoComplete
          ref="cityField"
          v-model="draft"
          :input-id="`${id}-city`"
          :placeholder="t('search.service.city_placeholder')"
          @blur="cityField?.pickFirstSuggestion()"
        />
        <span :id="`${id}-radius`" class="text-sm font-medium">{{ t('search.service.radius') }}</span>
        <SelectButton
          v-model="radius"
          :options="radiusOptions"
          option-label="label"
          option-value="value"
          :allow-empty="false"
          :aria-labelledby="`${id}-radius`"
          class="w-full [&_.p-togglebutton]:flex-1"
        />
        <Button
          v-if="city"
          :label="t('search.service.clear_city')"
          icon="pi pi-times"
          severity="secondary"
          text
          size="small"
          class="self-start"
          @click="clear"
        />
      </div>
    </Popover>
  </div>
</template>

<script setup>
import Button from 'primevue/button'
import Popover from 'primevue/popover'
import SelectButton from 'primevue/selectbutton'
import { computed, ref, useId, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { TEACHER_RADII } from '../../../utils/teacherSearch.js'
import CityAutoComplete from '../../Global/CityAutoComplete.vue'

/** « Où » on a pro search (#1456): a city and the distance around it, every kind offering the same radii. */
const city = defineModel('city', { type: Object, default: null })
const radius = defineModel('radius', { type: Number, required: true })

const { t } = useI18n()
const id = useId()
const panel = ref(null)
const cityField = ref(null)
const isOpen = ref(false)
// The field's own value: the typed text until a city is picked.
const draft = ref(city.value)

const radiusOptions = computed(() =>
  TEACHER_RADII.map((value) => ({
    value,
    label: t('search.service.radius_option', { radius: value })
  }))
)
const label = computed(() =>
  city.value
    ? t('search.service.where_value', { city: city.value.name, radius: radius.value })
    : t('search.service.anywhere')
)

// A city counts once picked, not while it is typed.
watch(draft, (value) => {
  if (value && typeof value === 'object') city.value = value
  else if (!value) city.value = null
})
// Set from outside: the address on the way in, a cleared chip, « Effacer les filtres ».
watch(city, (value) => {
  if (value !== draft.value) draft.value = value
})

async function handleHide() {
  isOpen.value = false
  await cityField.value?.pickFirstSuggestion()
}

function clear() {
  draft.value = null
  panel.value.hide()
}
</script>
