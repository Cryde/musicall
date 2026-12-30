<template>
  <div class="flex flex-wrap items-center gap-x-3 gap-y-1.5 text-sm">
    <!-- No alert: the messages are a live region already, and a page of photos can fail together. -->
    <span>{{ message }}</span>
    <button
      :id="buttonId"
      type="button"
      class="touch-target inline-flex min-h-8 items-center gap-1.5 rounded-full border border-current/60 px-3 text-xs font-semibold transition-colors hover:bg-current/10 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-current"
      @click="emit('retry')"
    >
      <i class="pi pi-refresh text-xs!" aria-hidden="true" />
      {{ t('errors.retry') }}
    </button>
  </div>
</template>

<script setup>
import { useI18n } from 'vue-i18n'

/** In place of a photo or a sound of the conversation that could not be loaded: nobody deleted it (#1665). */
defineProps({
  message: { type: String, required: true },
  /** For the parent to give it the focus of what it replaces. */
  buttonId: { type: String, required: true }
})

const emit = defineEmits(['retry'])

const { t } = useI18n()
</script>
