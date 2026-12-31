<template>
  <Button :icon="busy ? 'pi pi-spin pi-spinner' : icon" :aria-busy="busy" @click="press" />
</template>

<script setup>
import Button from 'primevue/button'

/**
 * A PrimeVue Button that keeps the focus while what it started is under way (#1683). Its own `loading`
 * disables it, and a keyboard user would restart from the top of the page.
 */
const props = defineProps({
  busy: { type: Boolean, default: false },
  icon: { type: String, default: undefined }
})

const emit = defineEmits(['click'])

function press(event) {
  if (props.busy) {
    // A submit button would still send its form.
    event.preventDefault()
    return
  }
  emit('click', event)
}
</script>
