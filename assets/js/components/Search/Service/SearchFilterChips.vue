<template>
  <!-- One row that scrolls sideways on a phone, as on the musician search. -->
  <div
    v-if="chips.length"
    class="flex items-center gap-2 md:flex-wrap max-md:overflow-x-auto max-md:-mx-6 max-md:px-6 [scrollbar-width:none] [&_.p-chip]:shrink-0"
  >
    <span class="shrink-0 text-sm text-surface-500 dark:text-surface-400">{{ t('search.service.active_filters') }}</span>
    <Chip
      v-for="chip in chips"
      :key="chip.key"
      :label="chip.label"
      :icon="chip.icon"
      removable
      class="text-sm"
      @remove="chip.remove()"
    />
  </div>
</template>

<script setup>
import Chip from 'primevue/chip'
import { useI18n } from 'vue-i18n'

/** « Filtres actifs : » under a pro search's filters (#1456), each one removed by its ×. */
defineProps({
  /** `{ key, label, icon?, remove }` each, in the order of the filters. */
  chips: { type: Array, required: true }
})

const { t } = useI18n()
</script>
