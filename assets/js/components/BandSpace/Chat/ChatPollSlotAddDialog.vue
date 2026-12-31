<template>
  <Dialog
    v-model:visible="visible"
    modal
    :header="t('band_space_chat.poll.add_slot')"
    :closable="!isSaving"
    :close-on-escape="!isSaving"
    v-bind="sheetDialog"
  >
    <ChatPollSlotPicker v-model:rows="rows" :band-space-id="bandSpaceId" single />

    <template #footer>
      <Button
        :label="t('band_space_chat.poll_slots.cancel')"
        class="max-md:min-h-11"
        severity="secondary"
        text
        :disabled="isSaving"
        @click="visible = false"
      />
      <BusyButton
        :label="t('band_space_chat.poll_slots.add')"
        class="max-md:min-h-11"
        :busy="isSaving"
        :disabled="!slot"
        @click="emit('add', slot)"
      />
    </template>
  </Dialog>
</template>

<script setup>
import Button from 'primevue/button'
import Dialog from 'primevue/dialog'
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useSheetDialog } from '../../../composables/useSheetDialog.js'
import { slotFromRow } from '../../../utils/chatDatePollDraft.js'
import BusyButton from '../../Global/BusyButton.vue'
import ChatPollSlotPicker from './ChatPollSlotPicker.vue'

/** « Ajouter un créneau » to a date poll that lets the members add some (#1646). */
defineProps({
  bandSpaceId: { type: String, required: true },
  isSaving: { type: Boolean, default: false }
})

const emit = defineEmits(['add'])
const visible = defineModel('visible', { type: Boolean, default: false })

const { t } = useI18n()
const sheetDialog = useSheetDialog('28rem')

const rows = ref([])
const slot = computed(() => (rows.value.length > 0 ? slotFromRow(rows.value[0]) : null))
</script>
