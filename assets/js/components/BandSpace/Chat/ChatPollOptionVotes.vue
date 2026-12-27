<template>
  <span class="relative flex shrink-0 items-center gap-2.5">
    <ChatAvatarStack
      v-if="option.voters.length > 0"
      :people="option.voters.slice(0, MAX_AVATARS)"
      :hidden-count="Math.max(0, option.voters.length - MAX_AVATARS)"
    />
    <span class="min-w-[1ch] text-right font-bold tabular-nums">{{ option.vote_count }}</span>
  </span>
</template>

<script setup>
import ChatAvatarStack from './ChatAvatarStack.vue'

/** Who chose an answer of a poll and how many, at the end of its row. */
defineProps({
  option: { type: Object, required: true }
})

const MAX_AVATARS = 4
</script>
