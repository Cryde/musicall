<template>
  <section class="flex flex-col gap-2 min-w-0" :aria-label="label">
    <div class="flex flex-wrap items-center gap-2 min-h-9">
      <slot name="toolbar">
        <span
          class="text-xs px-2 py-0.5 rounded bg-surface-100 dark:bg-surface-800 text-surface-700 dark:text-surface-200"
          :class="isFull ? 'text-red-700 dark:text-red-300' : ''"
        >
          {{ count }} / {{ maxRows }}
        </span>
        <slot name="actions" />
      </slot>
    </div>

    <Message v-if="isFull && !readOnly" severity="warn" :closable="false" size="small">
      {{ t('band_space_tech_rider.patch_grid.limit_reached', { max: maxRows }) }}
    </Message>

    <Message v-for="(message, index) in listErrors" :key="index" severity="error" :closable="false" size="small">
      {{ message }}
    </Message>

    <p v-if="readOnly && count === 0" class="text-sm text-surface-600 dark:text-surface-300 py-3">
      {{ t('band_space_tech_rider.patch_grid.no_rows') }}
    </p>
    <slot v-else />
  </section>
</template>

<script setup>
import Message from 'primevue/message'
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'

/**
 * What a rider grid shows around its table (#1467): the count against the limit, the limit reached,
 * the messages about the whole list, and « Aucune ligne » for an empty read only list. The `toolbar`
 * slot replaces the count, the `actions` slot follows it.
 */
const props = defineProps({
  label: { type: String, required: true },
  count: { type: Number, required: true },
  maxRows: { type: Number, required: true },
  readOnly: { type: Boolean, default: false },
  listErrors: { type: Array, default: () => [] }
})

const { t } = useI18n()

const isFull = computed(() => props.count >= props.maxRows)
</script>
