<template>
  <div role="alert" :class="inline ? INLINE : CARD">
    <p :class="['m-0 text-surface-700 dark:text-surface-200', inline && 'text-sm']">{{ message }}</p>
    <Button :label="t('home.retry')" icon="pi pi-refresh" severity="secondary" size="small" @click="retry" />
  </div>
</template>

<script setup>
import Button from 'primevue/button'
import { useI18n } from 'vue-i18n'

const CARD =
  'flex flex-col items-center gap-3 rounded-2xl border border-surface-200 dark:border-surface-700 bg-surface-0 dark:bg-surface-900 px-5 py-10 text-center'
const INLINE = 'flex flex-wrap items-center justify-between gap-x-4 gap-y-2'

/** In place of a homepage list that could not be loaded. */
const props = defineProps({
  message: { type: String, required: true },
  /** The heading of the list, which takes the focus on a retry. */
  headingId: { type: String, required: true },
  /** For a list inside a panel or a tile, which already frames it. */
  inline: { type: Boolean, default: false }
})

const emit = defineEmits(['retry'])

const { t } = useI18n()

// The button leaves with the error: without this, a keyboard user restarts from the top of the page.
function retry() {
  document.getElementById(props.headingId)?.focus({ preventScroll: true })
  emit('retry')
}
</script>
