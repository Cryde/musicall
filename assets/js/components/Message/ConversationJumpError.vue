<template>
  <Message severity="warn" closable class="m-2 pointer-coarse:[&_.p-message-close-button]:size-11!" @close="dismiss">{{ message }}</Message>
</template>

<script setup>
import Message from 'primevue/message'
import { MESSAGES_ID } from '../../constants/conversationLayout.js'
import { focusWhenLost } from '../../utils/lostFocus.js'

/** Over the messages of either conversation: the one asked for could not be shown. */
defineProps({
  message: { type: String, required: true }
})

const emit = defineEmits(['dismiss'])

function dismiss() {
  emit('dismiss')
  focusWhenLost(MESSAGES_ID)
}
</script>
