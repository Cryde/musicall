<template>
  <div class="flex flex-col gap-3 min-w-0">
    <div v-if="items.length > 1" class="flex items-center gap-2">
      <span :id="`${uid}-section`" class="text-xs">{{ t('band_space_tech_rider.patch_dock.section') }}</span>
      <Select
        :model-value="currentItem.id"
        :options="items"
        option-label="title"
        option-value="id"
        size="small"
        :aria-labelledby="`${uid}-section`"
        @update:model-value="(id) => (chosenId = id)"
      />
    </div>

    <div
      v-if="!currentItem"
      class="flex flex-wrap items-center gap-3 rounded-lg border border-dashed border-surface-300 dark:border-surface-600 p-3 text-sm"
    >
      <span class="text-surface-600 dark:text-surface-300">{{ noneText }}</span>
      <Button
        v-if="!readOnly"
        :label="createLabel"
        icon="pi pi-plus"
        size="small"
        :loading="isCreating"
        @click="emit('create')"
      />
    </div>
    <slot v-else :item="currentItem" />
  </div>
</template>

<script setup>
import Button from 'primevue/button'
import Select from 'primevue/select'
import { computed, useId } from 'vue'
import { useI18n } from 'vue-i18n'

/**
 * One list of the plot's dock (#1467): the first section of its type, a picker when the rider has
 * several, and the offer to create one when it has none.
 */
const props = defineProps({
  /** The rider's sections of this type, in position order. */
  items: { type: Array, required: true },
  noneText: { type: String, required: true },
  createLabel: { type: String, required: true },
  isCreating: { type: Boolean, default: false },
  readOnly: { type: Boolean, default: false }
})

const emit = defineEmits(['create'])

/** The section picked, or null for the first. */
const chosenId = defineModel('chosenId', { type: String, default: null })

const { t } = useI18n()
const uid = useId()

const currentItem = computed(
  () => props.items.find((item) => item.id === chosenId.value) ?? props.items[0] ?? null
)
</script>
