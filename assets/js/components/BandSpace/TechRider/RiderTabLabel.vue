<template>
  <span class="flex items-center gap-2">
    <span>{{ label }} {{ separator() }} {{ count }}</span>
    <template v-if="errorCount > 0">
      <i class="pi pi-exclamation-circle text-red-600 dark:text-red-400" aria-hidden="true" />
      <span class="sr-only">, {{ t('band_space_tech_rider.patch_list.error_count', errorCount) }}</span>
    </template>
  </span>
</template>

<script setup>
import { useI18n } from 'vue-i18n'
import { separator } from '../../../i18n/formatLocale.js'

/** A tab over a list of rows: its name, how many rows or channels, and whether one of them is wrong. */
defineProps({
  label: { type: String, required: true },
  count: { type: Number, required: true },
  errorCount: { type: Number, default: 0 }
})

const { t } = useI18n()
</script>
