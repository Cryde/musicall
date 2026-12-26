<template>
  <Message
    v-if="message"
    severity="error"
    :closable="false"
    :pt="{ transition: { onAfterEnter: showOnScreen } }"
    class="w-full scroll-mb-4"
  >
    {{ message }}
  </Message>
</template>

<script setup>
import Message from 'primevue/message'

/** What went wrong with a whole form, for the line above its submit button. */
defineProps({
  message: { type: String, default: '' }
})

/** A form sent with Enter from its first field can have its button below the screen. Only once open: the box grows. */
function showOnScreen(box) {
  box.scrollIntoView({ block: 'nearest' })
}
</script>
