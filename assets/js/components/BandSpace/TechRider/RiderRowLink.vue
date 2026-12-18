<template>
  <!-- The plot element a row came from, so both screens show the link (#1466). In the plot's dock it
       selects the element (#1485). Entrée stops here: the cell would take it to go down a row. -->
  <button
    v-if="elementName && selectable"
    type="button"
    class="shrink-0 ml-0.5 p-1 rounded text-primary-600 dark:text-primary-300 hover:bg-primary-100 dark:hover:bg-primary-900/50 focus-visible:outline-2 focus-visible:outline-primary-500"
    :title="t('band_space_tech_rider.patch_grid.select_linked', { element: elementName })"
    :aria-label="t('band_space_tech_rider.patch_grid.select_linked', { element: elementName })"
    @keydown.enter.stop
    @click="emit('select')"
  >
    <i class="pi pi-link text-xs" aria-hidden="true" />
  </button>
  <span
    v-else-if="elementName"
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
  elementName: { type: String, default: null },
  /** A button that selects the element, rather than a mark. */
  selectable: { type: Boolean, default: false }
})

const emit = defineEmits(['select'])

const { t } = useI18n()
</script>
