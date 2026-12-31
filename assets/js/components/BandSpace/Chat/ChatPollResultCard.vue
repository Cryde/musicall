<template>
  <article
    class="w-[26.25rem] max-w-full overflow-hidden rounded-xl border border-surface-300 bg-surface-0 text-surface-900 dark:border-surface-700 dark:bg-surface-900 dark:text-surface-0"
    :aria-label="t('band_space_chat.poll_result.label', { question: result.question })"
  >
    <div class="px-3.5 pt-3 pb-2.5">
      <ChatReplyQuote v-if="message.reply_to" :quote="message.reply_to" @open="emit('open-reply')" />
      <p class="m-0 flex items-center gap-1.5 text-xs font-semibold text-surface-600 dark:text-surface-300">
        <i class="pi pi-check-circle text-xs!" aria-hidden="true" />
        {{ t('band_space_chat.poll_result.kind') }}
      </p>
      <p v-if="!hasAnswers" class="m-0 mt-1 text-base leading-snug font-bold">
        {{ t('band_space_chat.poll_result.none') }}
      </p>
    </div>

    <ChatPollRanking :poll="result" :viewer-id="viewerId" />

    <ChatPollFooter :poll="result" :viewer-id="viewerId" />

    <div
      v-if="!readOnly && (hasAnswers || offersDates)"
      class="flex flex-wrap gap-2 border-t border-surface-200 px-3 pt-2.5 pb-3 dark:border-surface-700"
    >
      <Button
        v-if="offersDates"
        class="h-9 flex-auto whitespace-nowrap max-md:h-11 pointer-coarse:h-11"
        :label="t('band_space_chat.poll_result.propose_dates')"
        icon="pi pi-calendar-plus"
        size="small"
        aria-haspopup="dialog"
        @click="emit('propose-dates')"
      />
      <!-- Nothing to do came out of a poll nobody answered: the message's own actions still make a task of it. -->
      <BusyButton
        v-if="hasAnswers"
        class="h-9 flex-auto whitespace-nowrap max-md:h-11 pointer-coarse:h-11"
        :label="t('band_space_chat.poll_result.create_task')"
        icon="pi pi-check-square"
        severity="secondary"
        size="small"
        outlined
        :busy="isTaskPending"
        @click="emit('create-task')"
      />
    </div>
  </article>
</template>

<script setup>
import Button from 'primevue/button'
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { useUserSecurityStore } from '../../../store/user/security.js'
import { isDatePoll } from '../../../utils/chatPoll.js'
import BusyButton from '../../Global/BusyButton.vue'
import ChatPollFooter from './ChatPollFooter.vue'
import ChatPollRanking from './ChatPollRanking.vue'
import ChatReplyQuote from './ChatReplyQuote.vue'

/** What the band decided (#1645), under the quote of its poll, and the next step any member can take. */
const props = defineProps({
  /** A ChatMessage carrying `poll_result`. */
  message: { type: Object, required: true },
  isTaskPending: { type: Boolean, default: false },
  /** The space is pending deletion: the server refuses every write. */
  readOnly: { type: Boolean, default: false }
})

const emit = defineEmits(['open-reply', 'create-task', 'propose-dates'])

const { t } = useI18n()
const userSecurityStore = useUserSecurityStore()

const result = computed(() => props.message.poll_result)
const hasAnswers = computed(() => result.value.answered.length > 0)
const offersDates = computed(() => !isDatePoll(result.value))
const viewerId = computed(() => userSecurityStore.userProfile?.id)
</script>
