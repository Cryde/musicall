<template>
  <span class="flex items-center -space-x-1.5">
    <span
      v-for="(person, index) in people"
      :key="index"
      class="rounded-full border-2 border-surface-0 dark:border-surface-900"
    >
      <Avatar :username="person.display_name" :picture-url="person.profile_picture_url" size="sm" />
    </span>
    <span
      v-if="hiddenCount > 0"
      class="flex h-6 min-w-6 items-center justify-center rounded-full border-2 border-surface-0 bg-surface-200 px-1 text-[10px] font-semibold text-surface-600 dark:border-surface-900 dark:bg-surface-700 dark:text-surface-300"
    >
      +{{ hiddenCount }}
    </span>
  </span>
</template>

<script setup>
import Avatar from '../../User/Avatar.vue'

/** The first few members on a card of the chat, overlapping, then « +2 » for the others. */
defineProps({
  people: { type: Array, required: true },
  hiddenCount: { type: Number, default: 0 }
})
</script>
