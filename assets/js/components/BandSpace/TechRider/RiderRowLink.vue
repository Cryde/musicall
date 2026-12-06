<template>
  <!-- The plot element a row came from, so both screens show the link (#1466). -->
  <span
    v-if="elementName"
    class="shrink-0 pl-1 text-primary-600 dark:text-primary-300"
    :title="t('band_space_tech_rider.patch_grid.linked_to', { element: elementName })"
  >
    <i class="pi pi-link text-xs" aria-hidden="true" />
    <span class="sr-only">{{ t('band_space_tech_rider.patch_grid.linked_to', { element: elementName }) }}</span>
  </span>
</template>

<script setup>
import { useI18n } from 'vue-i18n'

defineProps({
  /** The element's name, or null when the row is linked to nothing still on the plot. */
  elementName: { type: String, default: null }
})

const { t } = useI18n()
</script>
