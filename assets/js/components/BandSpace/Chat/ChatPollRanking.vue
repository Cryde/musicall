<template>
  <ol class="m-0 flex list-none flex-col gap-1.5 px-3 pt-0.5 pb-3">
    <li
      v-for="option in rankedOptions(poll)"
      :key="option.id"
      class="relative flex overflow-hidden rounded-[0.5625rem] border px-2.5 text-sm"
      :class="option.is_winner ? 'min-h-11 border-primary py-1.5' : 'min-h-9 border-transparent py-1'"
    >
      <span class="sr-only">{{ pollOptionLabel(option, viewerId) }}</span>
      <span
        v-if="option.is_winner"
        class="absolute inset-y-0 left-0 bg-primary-100 dark:bg-primary-400/20"
        :style="{ width: `${pollShare(poll, option)}%` }"
      />
      <span class="relative flex min-w-0 flex-1 items-center gap-2.5" aria-hidden="true">
        <span
          v-if="option.rank"
          class="w-5 shrink-0 text-center text-[0.8125rem] font-bold text-surface-600 tabular-nums dark:text-surface-300"
        >
          {{ option.rank }}
        </span>
        <span
          class="min-w-0 flex-1 leading-tight [overflow-wrap:anywhere]"
          :class="{ 'font-bold': option.is_winner }"
        >
          {{ option.label }}
          <small
            v-if="option.added_by"
            class="block text-[0.78125rem] text-surface-600 dark:text-surface-300"
          >{{ addedByLabel(option, viewerId) }}</small>
        </span>
        <ChatPollOptionVotes :option="option" />
      </span>
    </li>
  </ol>
</template>

<script setup>
import { addedByLabel, pollOptionLabel, pollShare, rankedOptions } from '../../../utils/chatPoll.js'
import ChatPollOptionVotes from './ChatPollOptionVotes.vue'

/** The answers of a closed poll, most chosen first (#1645). Only a result marks its winners. */
defineProps({
  /** A closed `poll`, or a `poll_result`. */
  poll: { type: Object, required: true },
  viewerId: { type: String, default: null }
})
</script>
