<template>
  <!-- Mounted in App.vue so any page can use it, at the bottom where it covers nothing being edited. -->
  <Toast
    :group="ACTION_TOAST_GROUP"
    position="bottom-center"
    :breakpoints="{ '420px': { width: '92vw' } }"
    :pt="PT"
  >
    <template #message="{ message }">
      <div class="flex min-w-0 flex-1 items-center justify-between gap-3">
        <p class="m-0 min-w-0 text-sm">{{ message.detail }}</p>
        <Button
          v-if="message.data.isAvailable()"
          :label="message.data.label"
          size="small"
          text
          :class="ACTION_CLASS"
          @click="handleAction(message)"
        />
      </div>
    </template>
  </Toast>
</template>

<script setup>
import Button from 'primevue/button'
import Toast from 'primevue/toast'
import { useToast } from 'primevue/usetoast'
import { ACTION_TOAST_GROUP } from '../../composables/useActionToast.js'

// Raised above a bar, it leaves an empty strip under it that must not catch the clicks.
const PT = {
  root: { class: 'pointer-events-none' },
  message: ({ props: { message } }) => ({
    class: 'pointer-events-auto',
    style: message.raisedBy > 0 ? { marginBottom: `${message.raisedBy}px` } : null
  })
}

// The toast is dark on the light theme and light on the dark one, so the button's own blue is lost on it.
const ACTION_CLASS =
  'shrink-0 text-primary-300! hover:bg-surface-800! dark:text-primary-700! dark:hover:bg-surface-100!'

const toast = useToast()

function handleAction(message) {
  toast.remove(message)
  message.data.run()
}
</script>
