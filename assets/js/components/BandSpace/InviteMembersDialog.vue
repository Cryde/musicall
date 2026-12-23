<template>
  <Dialog
    v-model:visible="isVisible"
    modal
    :header="t('band_space.alone.title')"
    v-bind="sheetDialog"
    :closable="!isSending"
    :closeOnEscape="!isSending"
  >
    <p class="m-0 mb-4 text-surface-600 dark:text-surface-300">{{ t('band_space.alone.how') }}</p>
    <InviteMembersForm
      v-model:sending="isSending"
      :band-space-id="bandSpaceId"
      keep-sent
      autofocus
      @invited="emit('invited', $event)"
    />
  </Dialog>
</template>

<script setup>
import Dialog from 'primevue/dialog'
import { useI18n } from 'vue-i18n'
import { useSheetDialog } from '../../composables/useSheetDialog.js'
import InviteMembersForm from './InviteMembersForm.vue'

defineProps({
  bandSpaceId: { type: String, required: true }
})

const emit = defineEmits(['invited'])

const isVisible = defineModel('visible', { type: Boolean, default: false })
const isSending = defineModel('sending', { type: Boolean, default: false })

const { t } = useI18n()
const sheetDialog = useSheetDialog('25rem')
</script>
