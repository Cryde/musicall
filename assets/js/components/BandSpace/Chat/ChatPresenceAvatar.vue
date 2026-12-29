<template>
  <span class="relative inline-flex shrink-0 self-start">
    <Avatar :username="username" :display-name="displayName" :picture-url="pictureUrl" size="md" />
    <OnlineDot v-if="online" />
  </span>
</template>

<script setup>
import Avatar from '../../User/Avatar.vue'
import OnlineDot from '../../User/OnlineDot.vue'

/** A member's picture, marked when they have the chat open (#1040). */
defineProps({
  username: { type: String, required: true },
  displayName: { type: String, default: null },
  pictureUrl: { type: String, default: null },
  online: { type: Boolean, default: false }
})
</script>
