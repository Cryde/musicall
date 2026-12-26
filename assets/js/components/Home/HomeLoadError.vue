<template>
  <div
    role="alert"
    class="flex flex-col items-center gap-3 rounded-2xl border border-surface-200 dark:border-surface-700 bg-surface-0 dark:bg-surface-900 px-5 py-10 text-center"
  >
    <p class="m-0 text-surface-700 dark:text-surface-200">{{ message }}</p>
    <Button :label="t('home.retry')" icon="pi pi-refresh" severity="secondary" size="small" @click="retry" />
  </div>
</template>

<script setup>
import Button from 'primevue/button'
import { useI18n } from 'vue-i18n'

/** In place of a homepage list that could not be loaded. */
const props = defineProps({
  message: { type: String, required: true },
  /** The heading of the list, which takes the focus on a retry. */
  headingId: { type: String, required: true }
})

const emit = defineEmits(['retry'])

const { t } = useI18n()

// The button leaves with the error: without this, a keyboard user restarts from the top of the page.
function retry() {
  document.getElementById(props.headingId)?.focus({ preventScroll: true })
  emit('retry')
}
</script>
