<template>
  <Dialog
    v-model:visible="visible"
    modal
    :header="t('band_space_chat.poll_create.header')"
    :closable="!chatStore.isSending"
    :close-on-escape="!chatStore.isSending"
    v-bind="sheetDialog"
  >
    <form :id="formId" class="flex flex-col gap-5" @submit.prevent="send">
      <Message v-if="error" severity="error" :closable="false">{{ error }}</Message>

      <div class="flex flex-col gap-1.5">
        <label :for="questionId" class="text-sm font-semibold">{{ t('band_space_chat.poll_create.question') }}</label>
        <InputText
          :id="questionId"
          v-model="draft.question"
          autofocus
          class="w-full"
          :maxlength="POLL_QUESTION_MAX_LENGTH"
          :placeholder="t('band_space_chat.poll_create.question_placeholder')"
          @keydown.enter.prevent="focusOption(0)"
        />
      </div>

      <fieldset class="m-0 flex min-w-0 flex-col gap-2 border-0 p-0">
        <legend class="mb-1.5 p-0 text-sm font-semibold">{{ t('band_space_chat.poll_create.options') }}</legend>
        <div v-for="(_, index) in draft.options" :key="index" class="flex items-center gap-2">
          <InputText
            :id="optionId(index)"
            v-model="draft.options[index]"
            class="min-w-0 flex-1"
            :maxlength="POLL_OPTION_MAX_LENGTH"
            :aria-label="t('band_space_chat.poll_create.option_label', { number: index + 1 })"
            @keydown.enter.prevent="goToNextOption(index)"
          />
          <Button
            v-if="draft.options.length > POLL_MIN_OPTIONS"
            icon="pi pi-times"
            severity="secondary"
            text
            rounded
            :aria-label="t('band_space_chat.poll_create.remove_option', { number: index + 1 })"
            @click="removeOption(index)"
          />
        </div>
        <Button
          v-if="draft.options.length < POLL_MAX_OPTIONS"
          :label="t('band_space_chat.poll_create.add_option')"
          icon="pi pi-plus"
          text
          size="small"
          class="self-start"
          @click="goToNextOption(draft.options.length - 1)"
        />
      </fieldset>

      <div class="flex flex-col gap-3.5">
        <div v-for="setting in SETTINGS" :key="setting.field" class="flex items-center gap-3">
          <label :for="`${id}-${setting.field}`" class="min-w-0 flex-1">
            <span class="block">{{ t(setting.labelKey) }}</span>
            <small class="block text-[0.8125rem] text-surface-600 dark:text-surface-300">{{ t(setting.hintKey) }}</small>
          </label>
          <ToggleSwitch v-model="draft.settings[setting.field]" :input-id="`${id}-${setting.field}`" class="shrink-0" />
        </div>
      </div>
    </form>

    <template #footer>
      <Button
        :label="t('band_space_chat.poll_create.cancel')"
        severity="secondary"
        text
        :disabled="chatStore.isSending"
        @click="visible = false"
      />
      <Button
        type="submit"
        :form="formId"
        :label="t('band_space_chat.poll_create.send')"
        icon="pi pi-send"
        :loading="chatStore.isSending"
        :disabled="!pollToSend || chatStore.isSending"
      />
    </template>
  </Dialog>
</template>

<script setup>
import Button from 'primevue/button'
import Dialog from 'primevue/dialog'
import InputText from 'primevue/inputtext'
import Message from 'primevue/message'
import ToggleSwitch from 'primevue/toggleswitch'
import { computed, nextTick, ref, useId } from 'vue'
import { useI18n } from 'vue-i18n'
import { useSheetDialog } from '../../../composables/useSheetDialog.js'
import { useBandSpaceChatStore } from '../../../store/bandSpace/bandSpaceChat.js'
import {
  POLL_MAX_OPTIONS,
  POLL_MIN_OPTIONS,
  POLL_OPTION_MAX_LENGTH,
  POLL_QUESTION_MAX_LENGTH
} from '../../../utils/chatPoll.js'
import { emptyPollDraft, pollFromDraft } from '../../../utils/chatPollDraft.js'
import { chatSendErrorMessage } from '../../../utils/chatSendError.js'

/**
 * « Nouveau sondage » (#1644). Closing it keeps what was typed until the poll is sent, like the text
 * of a message.
 */
const props = defineProps({
  bandSpaceId: { type: String, required: true }
})

const emit = defineEmits(['sent'])
const visible = defineModel('visible', { type: Boolean, default: false })

const SETTINGS = [
  {
    field: 'allows_multiple',
    labelKey: 'band_space_chat.poll_create.allows_multiple',
    hintKey: 'band_space_chat.poll_create.allows_multiple_hint'
  },
  {
    field: 'allows_member_options',
    labelKey: 'band_space_chat.poll_create.allows_member_options',
    hintKey: 'band_space_chat.poll_create.allows_member_options_hint'
  },
  {
    field: 'hides_results',
    labelKey: 'band_space_chat.poll_create.hides_results',
    hintKey: 'band_space_chat.poll_create.hides_results_hint'
  }
]

const { t } = useI18n()
const sheetDialog = useSheetDialog('33rem')
const chatStore = useBandSpaceChatStore()

const id = useId()
const formId = `${id}-form`
const questionId = `${id}-question`
const optionId = (index) => `${id}-option-${index}`

const draft = ref(emptyPollDraft())
const error = ref('')
const pollToSend = computed(() => pollFromDraft(draft.value))

function focusOption(index) {
  nextTick(() => document.getElementById(optionId(index))?.focus())
}

/** Enter in an answer goes to the one below, which is added when there is none. */
function goToNextOption(index) {
  if (index === draft.value.options.length - 1 && index < POLL_MAX_OPTIONS - 1) {
    draft.value.options.push('')
  }
  focusOption(index + 1)
}

function removeOption(index) {
  draft.value.options.splice(index, 1)
  focusOption(Math.min(index, draft.value.options.length - 1))
}

async function send() {
  if (!pollToSend.value || chatStore.isSending) return

  error.value = ''
  try {
    await chatStore.sendPoll(props.bandSpaceId, pollToSend.value.question, pollToSend.value.poll)
  } catch (e) {
    error.value = chatSendErrorMessage(e)
    return
  }

  draft.value = emptyPollDraft()
  visible.value = false
  emit('sent')
}
</script>
