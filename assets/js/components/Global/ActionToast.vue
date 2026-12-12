<template>
  <!-- Mounted in App.vue so any page can use it, at the bottom where it covers nothing being edited. -->
  <Toast :group="ACTION_TOAST_GROUP" position="bottom-center" :breakpoints="{ '420px': { width: '92vw' } }">
    <template #message="{ message }">
      <div class="flex flex-1 flex-wrap items-center justify-between gap-x-3 gap-y-1">
        <p class="m-0">{{ message.detail }}</p>
        <Button
          v-if="message.data.isAvailable()"
          :label="message.data.label"
          size="small"
          text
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

const toast = useToast()

function handleAction(message) {
  toast.remove(message)
  message.data.run()
}
</script>
