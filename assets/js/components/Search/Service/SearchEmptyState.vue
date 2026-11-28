<template>
  <div class="flex flex-col items-center justify-center gap-3 py-12 px-4 text-center bg-surface-50 dark:bg-surface-800 rounded-2xl">
    <span class="w-20 h-20 mb-3 rounded-full inline-flex items-center justify-center bg-surface-200 dark:bg-surface-700">
      <i class="pi pi-search text-4xl text-surface-500 dark:text-surface-400" aria-hidden="true" />
    </span>
    <p class="m-0 text-xl font-semibold text-surface-900 dark:text-surface-0">{{ title }}</p>
    <p class="m-0 max-w-md text-surface-600 dark:text-surface-300">{{ text }}</p>
    <Button
      v-if="canClear"
      :label="t('search.service.clear_filters')"
      severity="secondary"
      outlined
      size="small"
      @click="emit('clear')"
    />
  </div>
</template>

<script setup>
import Button from 'primevue/button'
import { useI18n } from 'vue-i18n'

/** A pro search that found nobody (#1456), drawn like the musician search's. */
defineProps({
  title: { type: String, required: true },
  text: { type: String, required: true },
  /** Whether a filter is set, which the button clears. */
  canClear: { type: Boolean, default: false }
})

const emit = defineEmits(['clear'])

const { t } = useI18n()
</script>
