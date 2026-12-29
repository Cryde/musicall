<template>
  <ol class="m-0 flex list-none flex-col gap-1.5 px-3 pt-0.5 pb-3">
    <li
      v-for="option in rankedOptions(poll)"
      :key="option.id"
      class="relative flex overflow-hidden rounded-[0.5625rem] border px-2.5 text-sm"
      :class="highlightOf(option) ? ['min-h-11 py-1.5', highlightOf(option).border] : 'min-h-9 border-transparent py-1'"
    >
      <span class="sr-only">{{ pollOptionLabel(option, viewerId) }}</span>
      <span
        v-if="highlightOf(option)"
        class="absolute inset-y-0 left-0"
        :class="highlightOf(option).bar"
        :style="{ width: `${pollShare(poll, option)}%` }"
      />
      <span class="relative flex min-w-0 flex-1 items-center gap-2.5" aria-hidden="true">
        <span
          v-if="option.rank"
          class="w-5 shrink-0 text-center text-[0.8125rem] font-bold text-surface-600 tabular-nums dark:text-surface-300"
        >
          {{ option.rank }}
        </span>
        <ChatPollOptionText
          :option="option"
          :viewer-id="viewerId"
          :class="{ 'font-bold': highlightOf(option) }"
        />
        <ChatPollOptionVotes :option="option" />
      </span>
    </li>
  </ol>
</template>

<script setup>
import { pollOptionLabel, pollShare, rankedOptions } from '../../../utils/chatPoll.js'
import ChatPollOptionText from './ChatPollOptionText.vue'
import ChatPollOptionVotes from './ChatPollOptionVotes.vue'

/**
 * The answers of a closed poll, most chosen first (#1645). Only a result marks its winners, and only a date
 * poll the slots that went to the agenda (#1646).
 */
defineProps({
  /** A closed `poll`, or a `poll_result`. */
  poll: { type: Object, required: true },
  viewerId: { type: String, default: null }
})

const WINNER = { border: 'border-primary', bar: 'bg-primary-100 dark:bg-primary-400/20' }
const KEPT = { border: 'border-emerald-500', bar: 'bg-emerald-100 dark:bg-emerald-400/20' }

function highlightOf(option) {
  if (option.is_winner) return WINNER

  return option.slot?.is_kept ? KEPT : null
}
</script>
