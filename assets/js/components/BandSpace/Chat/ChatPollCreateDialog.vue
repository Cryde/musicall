<template>
  <Dialog
    v-model:visible="visible"
    modal
    :header="followed ? t('band_space_chat.poll_create.dates_header') : t('band_space_chat.poll_create.header')"
    :closable="!isSending"
    :close-on-escape="!isSending"
    v-bind="sheetDialog"
  >
    <form :id="formId" class="flex flex-col gap-5" @submit.prevent="send" @keydown.enter="keepFromSending">
      <Message v-if="error" severity="error" :closable="false">{{ error }}</Message>

      <SelectButton
        v-if="!followed"
        v-model="kind"
        :options="Object.keys(KINDS)"
        :allow-empty="false"
        fluid
        :aria-label="t('band_space_chat.poll_create.kind')"
      >
        <template #option="{ option }">
          <i class="pi" :class="KINDS[option].icon" aria-hidden="true" />
          {{ t(KINDS[option].labelKey) }}
        </template>
      </SelectButton>

      <template v-if="kind === 'dates'">
        <div class="flex flex-col gap-1.5">
          <label :for="eventNameId" class="text-sm font-semibold">{{ t('band_space_chat.poll_create.event_name') }}</label>
          <InputText
            :id="eventNameId"
            v-model="draft.title"
            :autofocus="!draft.title"
            class="w-full"
            :maxlength="POLL_QUESTION_MAX_LENGTH"
            :placeholder="t('band_space_chat.poll_create.event_name_placeholder')"
            :aria-describedby="`${eventNameId}-hint`"
          />
          <small :id="`${eventNameId}-hint`" class="text-[0.8125rem] text-surface-600 dark:text-surface-300">
            {{
              followed?.answer
                ? t('band_space_chat.poll_create.event_name_from', { answer: followed.answer })
                : t('band_space_chat.poll_create.event_name_hint')
            }}
          </small>
        </div>
        <ChatPollSlotPicker v-model:rows="draft.rows" :band-space-id="bandSpaceId" />
      </template>

      <template v-else>
        <div class="flex flex-col gap-1.5">
          <label :for="questionId" class="text-sm font-semibold">{{ t('band_space_chat.poll_create.question') }}</label>
          <InputText
            :id="questionId"
            v-model="draft.question"
            autofocus
            class="w-full"
            :maxlength="POLL_QUESTION_MAX_LENGTH"
            :placeholder="t('band_space_chat.poll_create.question_placeholder')"
            @keydown.enter="focusOption(0)"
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
              @keydown.enter="goToNextOption(index)"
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
      </template>

      <div class="flex flex-col gap-3.5">
        <div v-for="setting in KINDS[kind].settings" :key="setting.field" class="flex items-center gap-3">
          <label :for="`${id}-${setting.field}`" class="min-w-0 flex-1">
            <span class="block">{{ t(setting.labelKey) }}</span>
            <small class="block text-[0.8125rem] text-surface-600 dark:text-surface-300">{{ t(setting.hintKey) }}</small>
          </label>
          <ToggleSwitch v-model="draft.settings[setting.field]" :input-id="`${id}-${setting.field}`" class="shrink-0" />
        </div>
        <p v-if="kind === 'dates'" class="m-0 text-[0.8125rem] text-surface-600 dark:text-surface-300">
          {{ t('band_space_chat.poll_create.none_note') }}
        </p>
      </div>
    </form>

    <template #footer>
      <Button
        :label="t('band_space_chat.poll_create.cancel')"
        severity="secondary"
        text
        :disabled="isSending"
        @click="visible = false"
      />
      <BusyButton
        type="submit"
        :form="formId"
        :label="t('band_space_chat.poll_create.send')"
        icon="pi pi-send"
        :busy="isSending"
        :disabled="!pollToSend"
      />
    </template>
  </Dialog>
</template>

<script setup>
import Button from 'primevue/button'
import Dialog from 'primevue/dialog'
import InputText from 'primevue/inputtext'
import Message from 'primevue/message'
import SelectButton from 'primevue/selectbutton'
import ToggleSwitch from 'primevue/toggleswitch'
import { computed, nextTick, ref, useId } from 'vue'
import { useI18n } from 'vue-i18n'
import { useSheetDialog } from '../../../composables/useSheetDialog.js'
import { useBandSpaceChatStore } from '../../../store/bandSpace/bandSpaceChat.js'
import { datePollFromDraft, emptyDatePollDraft } from '../../../utils/chatDatePollDraft.js'
import {
  POLL_MAX_OPTIONS,
  POLL_MIN_OPTIONS,
  POLL_OPTION_MAX_LENGTH,
  POLL_QUESTION_MAX_LENGTH
} from '../../../utils/chatPoll.js'
import { emptyPollDraft, pollFromDraft } from '../../../utils/chatPollDraft.js'
import { chatSendErrorMessage } from '../../../utils/chatSendError.js'
import BusyButton from '../../Global/BusyButton.vue'
import ChatPollSlotPicker from './ChatPollSlotPicker.vue'

/**
 * « Nouveau sondage » (#1644), on a question or on dates (#1646). Closing it keeps what was typed until the
 * poll is sent, like the text of a message.
 */
const props = defineProps({
  bandSpaceId: { type: String, required: true },
  /**
   * The poll whose result asks for a date, `{ messageId, answer }`: « Proposer des dates » alone, in reply
   * to it. `answer` is what it decided, null on a tie.
   */
  followed: { type: Object, default: null }
})

const emit = defineEmits(['sent'])
const visible = defineModel('visible', { type: Boolean, default: false })

const HIDES_RESULTS = {
  field: 'hides_results',
  labelKey: 'band_space_chat.poll_create.hides_results',
  hintKey: 'band_space_chat.poll_create.hides_results_hint'
}
const KINDS = {
  question: {
    icon: 'pi-chart-bar',
    labelKey: 'band_space_chat.poll_create.kind_question',
    settings: [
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
      HIDES_RESULTS
    ],
    emptyDraft: emptyPollDraft,
    pollFrom: pollFromDraft
  },
  dates: {
    icon: 'pi-calendar',
    labelKey: 'band_space_chat.poll_create.kind_dates',
    settings: [
      {
        field: 'allows_member_options',
        labelKey: 'band_space_chat.poll_create.allows_member_slots',
        hintKey: 'band_space_chat.poll_create.allows_member_options_hint'
      },
      HIDES_RESULTS
    ],
    emptyDraft: () => emptyDatePollDraft(props.followed?.answer ?? ''),
    pollFrom: datePollFromDraft
  }
}

const { t } = useI18n()
const sheetDialog = useSheetDialog('33rem')
const chatStore = useBandSpaceChatStore()

const id = useId()
const formId = `${id}-form`
const questionId = `${id}-question`
const eventNameId = `${id}-event-name`
const optionId = (index) => `${id}-option-${index}`

const kind = ref(props.followed ? 'dates' : 'question')
/** One of each kind, so that a look at the other tab loses nothing. */
const drafts = ref({ question: KINDS.question.emptyDraft(), dates: KINDS.dates.emptyDraft() })
const draft = computed(() => drafts.value[kind.value])
const error = ref('')
const isSending = ref(false)
const pollToSend = computed(() => KINDS[kind.value].pollFrom(draft.value))

/** Enter in a field would send a poll half written to the whole band. */
function keepFromSending(event) {
  if (event.target.matches('input')) event.preventDefault()
}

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
  if (!pollToSend.value || isSending.value) return

  error.value = ''
  isSending.value = true
  try {
    const { question, poll } = pollToSend.value
    await chatStore.sendPoll(props.bandSpaceId, question, poll, props.followed?.messageId)
  } catch (e) {
    error.value = chatSendErrorMessage(e)
    return
  } finally {
    isSending.value = false
  }

  drafts.value[kind.value] = KINDS[kind.value].emptyDraft()
  visible.value = false
  emit('sent')
}
</script>
