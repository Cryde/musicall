<template>
  <div class="flex items-center justify-between gap-2.5 border-t border-surface-200 px-3 py-1 dark:border-surface-700">
    <button
      type="button"
      class="min-h-9 cursor-pointer rounded px-0.5 text-[0.8125rem] text-surface-600 underline decoration-surface-300 underline-offset-3 focus-visible:outline-2 focus-visible:outline-primary-500 max-md:min-h-11 pointer-coarse:min-h-11 dark:text-surface-300 dark:decoration-surface-600"
      aria-haspopup="dialog"
      @click="isVotersOpen = true"
    >
      {{ t('band_space_chat.poll.answered_count', { total: pollMemberCount(poll) }, poll.answered.length) }}
    </button>
    <slot />

    <!-- Built on the first opening, not with every poll of the conversation. -->
    <ChatPollVotersDialog
      v-if="isVotersOpen !== null"
      v-model:visible="isVotersOpen"
      :poll="poll"
      :viewer-id="viewerId"
    />
  </div>
</template>

<script setup>
import { ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { pollMemberCount } from '../../../utils/chatPoll.js'
import { windowOnDemand } from '../../Global/windowOnDemand.js'

const ChatPollVotersDialog = windowOnDemand(() => import('./ChatPollVotersDialog.vue'))

/** How many members answered, opening « Qui a voté », then what the card holding it can do. */
defineProps({
  /** A `poll`, or a `poll_result`. */
  poll: { type: Object, required: true },
  viewerId: { type: String, default: null }
})

const { t } = useI18n()
const isVotersOpen = ref(null)
</script>
