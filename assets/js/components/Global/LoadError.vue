<template>
  <div class="flex flex-1 flex-col items-center justify-center gap-4 p-8">
    <Message severity="error" :closable="false">{{ message }}</Message>
    <Button :label="t('errors.retry')" icon="pi pi-refresh" severity="secondary" @click="emit('retry')" />
  </div>
</template>

<script setup>
import Button from 'primevue/button'
import Message from 'primevue/message'
import { useI18n } from 'vue-i18n'

/** In place of a list that could not be loaded, such as the messages of a conversation. */
defineProps({
  message: { type: String, required: true }
})

const emit = defineEmits(['retry'])

const { t } = useI18n()
</script>
