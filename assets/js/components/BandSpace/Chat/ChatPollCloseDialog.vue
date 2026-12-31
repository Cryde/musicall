<template>
  <Dialog
    v-model:visible="visible"
    modal
    :header="t('band_space_chat.poll_close.header')"
    :closable="!isClosing"
    :close-on-escape="!isClosing"
    v-bind="sheetDialog"
  >
    <p class="m-0 text-[0.9375rem]">{{ t('band_space_chat.poll_close.text') }}</p>
    <p v-if="missingNames" class="m-0 mt-2 text-[0.8125rem] text-surface-600 dark:text-surface-300">
      {{ t('band_space_chat.poll_close.not_answered', { names: missingNames }) }}
    </p>

    <template #footer>
      <Button
        :label="t('band_space_chat.poll_close.cancel')"
        class="max-md:min-h-11"
        severity="secondary"
        text
        :disabled="isClosing"
        @click="visible = false"
      />
      <BusyButton
        :label="t('band_space_chat.poll_close.confirm')"
        class="max-md:min-h-11"
        :busy="isClosing"
        @click="emit('confirm')"
      />
    </template>
  </Dialog>
</template>

<script setup>
import Button from 'primevue/button'
import Dialog from 'primevue/dialog'
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { useSheetDialog } from '../../../composables/useSheetDialog.js'
import { notAnsweredNames } from '../../../utils/chatPoll.js'
import BusyButton from '../../Global/BusyButton.vue'

/** « Clôturer le sondage ? » (#1645): there is no reopening, so whoever has not answered yet is named. */
const props = defineProps({
  poll: { type: Object, required: true },
  viewerId: { type: String, default: null },
  isClosing: { type: Boolean, default: false }
})

const emit = defineEmits(['confirm'])
const visible = defineModel('visible', { type: Boolean, default: false })

const { t } = useI18n()
const sheetDialog = useSheetDialog('28rem')

const missingNames = computed(() => notAnsweredNames(props.poll, props.viewerId))
</script>
