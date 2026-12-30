<template>
  <article
    ref="card"
    class="max-w-full overflow-hidden rounded-xl border border-surface-300 bg-surface-0 text-surface-900 dark:border-surface-700 dark:bg-surface-900 dark:text-surface-0"
    :class="isFolded ? 'w-[21.25rem]' : 'w-[26.25rem]'"
    :aria-labelledby="questionId"
  >
    <button
      v-if="isFolded"
      :id="foldToggleId"
      type="button"
      class="flex min-h-11 w-full cursor-pointer items-center gap-2.5 rounded-xl px-3 py-2 text-left text-sm focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-primary-500"
      aria-expanded="false"
      @click="setUnfolded(true)"
    >
      <i class="pi pi-lock text-[0.8125rem]! text-surface-600 dark:text-surface-300" aria-hidden="true" />
      <span class="min-w-0 flex-1">
        <span :id="questionId" class="block truncate font-semibold">{{ poll.question }}</span>
        <small class="block truncate text-[0.78125rem] text-surface-600 dark:text-surface-300">
          {{ t('band_space_chat.poll.closed_count', poll.answered.length) }}
        </small>
      </span>
      <i class="pi pi-chevron-down text-[0.8125rem]! text-surface-600 dark:text-surface-300" aria-hidden="true" />
    </button>

    <template v-else>
      <div class="px-3.5 pt-3 pb-2.5">
        <ChatReplyQuote v-if="message.reply_to" :quote="message.reply_to" @open="emit('open-reply')" />
        <p class="m-0 mb-1 flex items-center gap-1.5 text-xs font-semibold text-surface-600 dark:text-surface-300">
          <i class="pi pi-chart-bar text-xs!" aria-hidden="true" />
          {{ isDates ? t('band_space_chat.poll.kind_dates') : t('band_space_chat.poll.kind') }}
          <span v-if="isClosed" class="ml-auto rounded-full bg-surface-100 px-2 py-0.5 dark:bg-surface-800">
            {{ t('band_space_chat.poll.closed') }}
          </span>
        </p>
        <p :id="questionId" class="m-0 text-base leading-snug font-bold [overflow-wrap:anywhere]">{{ poll.question }}</p>
        <p v-if="!isClosed" class="m-0 mt-0.5 text-[0.8125rem] text-surface-600 dark:text-surface-300">
          {{ rule }}
        </p>
        <p
          v-if="poll.are_results_hidden"
          class="m-0 mt-1.5 flex items-start gap-2 text-[0.8125rem] text-surface-600 dark:text-surface-300"
        >
          <i class="pi pi-eye-slash pt-0.5 text-[0.8125rem]" aria-hidden="true" />
          {{ t('band_space_chat.poll.results_hidden') }}
        </p>
      </div>

      <ChatPollRanking v-if="isClosed" :poll="poll" :viewer-id="viewerId" />
      <div v-else class="flex flex-col gap-1.5 px-3 pt-0.5 pb-3">
        <div
          class="flex flex-col gap-1.5"
          :role="poll.allows_multiple ? 'group' : 'radiogroup'"
          :aria-labelledby="questionId"
          @keydown="moveBetweenOptions"
        >
          <button
            v-for="option in poll.options"
            :key="option.id"
            type="button"
            class="relative flex min-h-11 w-full cursor-pointer items-center gap-2.5 overflow-hidden rounded-[0.5625rem] border px-2.5 py-1.5 text-left text-sm transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary-500"
            :class="[
              option.is_my_vote
                ? 'border-primary'
                : 'border-surface-300 hover:border-surface-400 dark:border-surface-700 dark:hover:border-surface-500',
              { 'border-dashed': option.is_none }
            ]"
            :role="poll.allows_multiple ? 'checkbox' : 'radio'"
            :aria-checked="option.is_my_vote"
            :aria-label="pollOptionLabel(option, viewerId)"
            :tabindex="poll.allows_multiple || option.id === radioTabStopId ? 0 : -1"
            @click="vote(option)"
          >
            <span
              class="absolute inset-y-0 left-0 bg-primary-100 transition-[width] duration-200 ease-out motion-reduce:transition-none dark:bg-primary-400/20"
              :style="{ width: `${pollShare(poll, option)}%` }"
            />
            <span
              class="relative inline-flex size-5 shrink-0 items-center justify-center border-[1.5px]"
              :class="[
                poll.allows_multiple ? 'rounded-[0.3125rem]' : 'rounded-full',
                option.is_my_vote
                  ? 'border-primary bg-primary text-primary-contrast'
                  : 'border-surface-500 bg-surface-0 dark:border-surface-400 dark:bg-surface-950'
              ]"
            >
              <i v-if="option.is_my_vote" class="pi pi-check text-[0.6875rem]" />
            </span>
            <ChatPollOptionText
              :option="option"
              :viewer-id="viewerId"
              class="relative"
              :class="option.is_none ? 'text-surface-600 dark:text-surface-300' : 'font-semibold'"
            />
            <ChatPollOptionVotes v-if="option.vote_count !== null" :option="option" />
          </button>
        </div>

        <!-- Its own long press pastes: the message's actions stay out of it. -->
        <form
          v-if="isAddingOption && canAdd"
          class="flex items-center gap-2"
          @submit.prevent="addOption({ label: newOption.trim() })"
          @pointerdown.stop
          @contextmenu.stop
        >
          <InputText
            :id="newOptionId"
            v-model="newOption"
            class="h-11 min-w-0 flex-1 text-base! select-text"
            :maxlength="POLL_OPTION_MAX_LENGTH"
            :aria-label="t('band_space_chat.poll.new_option')"
            :placeholder="t('band_space_chat.poll.new_option_placeholder')"
            @keydown.esc.stop="closeOptionForm"
          />
          <Button
            type="submit"
            class="h-11 shrink-0"
            :label="t('band_space_chat.poll.add')"
            :loading="isSavingOption"
            :disabled="!newOption.trim() || isSavingOption"
          />
        </form>
        <button
          v-else-if="canAdd"
          :id="addOptionId"
          type="button"
          :aria-haspopup="isDates ? 'dialog' : undefined"
          class="inline-flex min-h-11 cursor-pointer items-center gap-2 self-start rounded px-0.5 text-sm font-semibold text-primary focus-visible:outline-2 focus-visible:outline-primary-500"
          @click="openOptionForm"
        >
          <i class="pi pi-plus text-xs" aria-hidden="true" />
          {{ isDates ? t('band_space_chat.poll.add_slot') : t('band_space_chat.poll.add_option') }}
        </button>
      </div>

      <ChatPollFooter :poll="poll" :viewer-id="viewerId">
        <button
          v-if="poll.can_close"
          type="button"
          :class="FOOTER_ACTION_CLASS"
          aria-haspopup="dialog"
          @click="isCloseDialogOpen = true"
        >
          {{ t('band_space_chat.poll.close') }}
        </button>
        <button
          v-else-if="isClosed"
          :id="foldToggleId"
          type="button"
          :class="FOOTER_ACTION_CLASS"
          aria-expanded="true"
          @click="setUnfolded(false)"
        >
          {{ t('band_space_chat.poll.fold') }}
        </button>
      </ChatPollFooter>
    </template>

    <!-- Out of the open card, which is gone by the time they leave. Built on the first opening. -->
    <template v-if="isCloseDialogOpen !== null">
      <ChatDatePollCloseDialog
        v-if="isDates"
        v-model:visible="isCloseDialogOpen"
        :poll="poll"
        :viewer-id="viewerId"
        :is-busy="isClosing"
        @show-results="showResults"
        @close-poll="closePoll"
        @after-hide="focusWhenLost(foldToggleId)"
      />
      <ChatPollCloseDialog
        v-else
        v-model:visible="isCloseDialogOpen"
        :poll="poll"
        :viewer-id="viewerId"
        :is-closing="isClosing"
        @confirm="closePoll()"
        @after-hide="focusWhenLost(foldToggleId)"
      />
    </template>
    <!-- Gone once closed, which starts the next slot from an empty calendar. -->
    <ChatPollSlotAddDialog
      v-if="isSlotDialogOpen !== null"
      v-model:visible="isSlotDialogOpen"
      :band-space-id="bandSpaceId"
      :is-saving="isSavingOption"
      @add="(slot) => addOption({ slot })"
      @after-hide="isSlotDialogOpen = null"
    />
  </article>
</template>

<script setup>
import Button from 'primevue/button'
import InputText from 'primevue/inputtext'
import { useToast } from 'primevue/usetoast'
import { computed, ref, useId, useTemplateRef, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { apiErrorDetail } from '../../../api/utils/apiErrorDetail.js'
import { useBandSpaceChatStore } from '../../../store/bandSpace/bandSpaceChat.js'
import { useUserSecurityStore } from '../../../store/user/security.js'
import {
  canAddOption,
  isDatePoll,
  POLL_OPTION_MAX_LENGTH,
  pollOptionLabel,
  pollShare
} from '../../../utils/chatPoll.js'
import { focusWhenLost } from '../../../utils/lostFocus.js'
import { windowOnDemand } from '../../Global/windowOnDemand.js'
import ChatPollFooter from './ChatPollFooter.vue'
import ChatPollOptionText from './ChatPollOptionText.vue'
import ChatPollOptionVotes from './ChatPollOptionVotes.vue'
import ChatPollRanking from './ChatPollRanking.vue'
import ChatReplyQuote from './ChatReplyQuote.vue'

const ChatDatePollCloseDialog = windowOnDemand(() => import('./ChatDatePollCloseDialog.vue'))
const ChatPollCloseDialog = windowOnDemand(() => import('./ChatPollCloseDialog.vue'))
const ChatPollSlotAddDialog = windowOnDemand(() => import('./ChatPollSlotAddDialog.vue'))

/**
 * A question the band votes on (#1644), or dates (#1646), in place of the message's bubble: it says the
 * question, and what it answers. Once closed it folds to one line, its result being a message of its own (#1645).
 */
const props = defineProps({
  /** A ChatMessage carrying `poll`. */
  message: { type: Object, required: true },
  bandSpaceId: { type: String, required: true }
})

const emit = defineEmits(['open-reply'])

const FOOTER_ACTION_CLASS =
  'min-h-9 shrink-0 cursor-pointer rounded px-0.5 text-[0.8125rem] font-semibold text-primary focus-visible:outline-2 focus-visible:outline-primary-500 max-md:min-h-11 pointer-coarse:min-h-11'

const { t } = useI18n()
const toast = useToast()
const chatStore = useBandSpaceChatStore()
const userSecurityStore = useUserSecurityStore()

const id = useId()
const questionId = `${id}-question`
const newOptionId = `${id}-new-option`
const addOptionId = `${id}-add-option`
const foldToggleId = `${id}-fold`

const card = useTemplateRef('card')
const poll = computed(() => props.message.poll)
const viewerId = computed(() => userSecurityStore.userProfile?.id)
const isClosed = computed(() => poll.value.closed_datetime !== null)
const isDates = computed(() => isDatePoll(poll.value))
const rule = computed(() => {
  if (isDates.value) return t('band_space_chat.poll.tick_dates')

  return poll.value.allows_multiple
    ? t('band_space_chat.poll.multiple_answers')
    : t('band_space_chat.poll.single_answer')
})

const isUnfolded = ref(false)
const isFolded = computed(() => isClosed.value && !isUnfolded.value)

function setUnfolded(unfolded) {
  isUnfolded.value = unfolded
  focusWhenLost(foldToggleId)
}

const isCloseDialogOpen = ref(null)
const isClosing = ref(false)

async function whileClosing(write, failure) {
  isClosing.value = true
  try {
    await write()
  } catch (error) {
    announceFailure(failure, error)
  } finally {
    isClosing.value = false
  }
}

/** @param {object} [keptSlots] what a date poll puts in the agenda (#1646) */
function closePoll(keptSlots) {
  return whileClosing(
    () => chatStore.closePoll(props.bandSpaceId, props.message.id, keptSlots),
    t('band_space_chat.poll.close_failed')
  )
}

function showResults() {
  return whileClosing(
    () => chatStore.showPollResults(props.bandSpaceId, props.message.id),
    t('band_space_chat.poll.show_results_failed')
  )
}

// Whoever closed it: another member may do so while the viewer is being asked, or is on an answer.
watch(isClosed, () => {
  if (isCloseDialogOpen.value) isCloseDialogOpen.value = false
  if (isSlotDialogOpen.value) isSlotDialogOpen.value = false
  if (card.value?.contains(document.activeElement)) focusWhenLost(foldToggleId)
})

async function vote(option) {
  try {
    await chatStore.votePoll(props.bandSpaceId, props.message.id, option.id)
  } catch (error) {
    announceFailure(t('band_space_chat.poll.vote_failed'), error)
  }
}

/** Radio buttons are one stop for the Tab key, the arrows moving between them. */
const radioTabStopId = computed(
  () => (poll.value.options.find((option) => option.is_my_vote) ?? poll.value.options[0]).id
)

const OPTION_STEP_BY_KEY = { ArrowDown: 1, ArrowRight: 1, ArrowUp: -1, ArrowLeft: -1 }

// Only the focus moves, unlike in a native group: each vote is seen by the whole band.
function moveBetweenOptions(event) {
  const step = OPTION_STEP_BY_KEY[event.key]
  if (!step) return
  event.preventDefault()
  const options = [...event.currentTarget.children]
  const index = options.indexOf(document.activeElement) + step
  options[(index + options.length) % options.length].focus()
}

const canAdd = computed(() => canAddOption(poll.value))
const isAddingOption = ref(false)
const newOption = ref('')
const isSavingOption = ref(false)
const isSlotDialogOpen = ref(null)

function openOptionForm() {
  if (isDates.value) {
    isSlotDialogOpen.value = true
    return
  }
  isAddingOption.value = true
  focusWhenLost(newOptionId)
}

function closeOptionForm() {
  isAddingOption.value = false
  newOption.value = ''
  focusWhenLost(addOptionId)
}

/** @param {{label: string}|{slot: object}} option */
async function addOption(option) {
  if (isSavingOption.value) return

  isSavingOption.value = true
  try {
    await chatStore.addPollOption(props.bandSpaceId, props.message.id, option)
    if (isSlotDialogOpen.value) isSlotDialogOpen.value = false
    closeOptionForm()
  } catch (error) {
    announceFailure(
      isDates.value
        ? t('band_space_chat.poll.add_slot_failed')
        : t('band_space_chat.poll.add_failed'),
      error
    )
  } finally {
    isSavingOption.value = false
  }
}

function announceFailure(summary, error) {
  toast.add({ severity: 'error', summary, detail: apiErrorDetail(error), life: 5000 })
}
</script>
