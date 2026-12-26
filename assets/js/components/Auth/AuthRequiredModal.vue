<template>
  <Dialog
    :visible="visible"
    modal
    :header="title"
    :style="{ width: '28rem' }"
    @update:visible="close"
  >
    <p class="text-surface-700 dark:text-surface-300 mb-6">
      {{ displayMessage }}
    </p>

    <SignupOptions :return-path="returnPath" @navigate="emit('update:visible', false)" />
  </Dialog>
</template>

<script setup>
import { trackUmamiEvent } from '@jaseeey/vue-umami-plugin'
import { useEventListener } from '@vueuse/core'
import Dialog from 'primevue/dialog'
import { computed, nextTick, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import SignupOptions from './SignupOptions.vue'

const props = defineProps({
  visible: {
    type: Boolean,
    default: false
  },
  variant: {
    type: String,
    default: 'default' // 'see_more', 'contact', 'post_announce', 'default'
  },
  musicianName: {
    type: String,
    default: null
  },
  message: {
    type: String,
    default: ''
  },
  // Where signing in brings the visitor back when it is not this page, e.g. the page that resumes their action.
  returnPath: {
    type: String,
    default: null
  }
})

const emit = defineEmits(['update:visible'])
const { t } = useI18n()

let openedFrom = null
watch(
  () => props.visible,
  (isOpen) => {
    if (isOpen) openedFrom = document.activeElement
  },
  { immediate: true }
)

// Some pages unmount the prompt as it closes, before the dialog can hand the focus back by itself.
function close() {
  const opener = openedFrom
  openedFrom = null
  emit('update:visible', false)
  nextTick(() => opener?.focus())
}

// Every open PrimeVue dialog closes on Escape, the one this prompt was opened over included: caught before they
// hear it, so Escape gives the visitor back what they were writing.
useEventListener(
  () => (props.visible ? document : null),
  'keydown',
  (event) => {
    if (event.key !== 'Escape' || event.isComposing) return
    event.stopPropagation()
    close()
  },
  { capture: true }
)

// What the account is for, when the visitor was stopped in the middle of something.
const TITLE_KEYS = {
  contact: 'auth_modal.title_contact',
  post_announce: 'auth_modal.title_post_announce'
}
const title = computed(() => t(TITLE_KEYS[props.variant] ?? 'auth_modal.title'))

const displayMessage = computed(() => {
  // If a custom message is provided, use it
  if (props.message) {
    return props.message
  }

  // Otherwise, use variant-based messages
  switch (props.variant) {
    case 'see_more':
      return t('auth_modal.see_more')
    case 'contact':
      return props.musicianName
        ? t('auth_modal.contact_musician', { name: props.musicianName })
        : t('auth_modal.contact')
    case 'post_announce':
      return t('auth_modal.post_announce')
    default:
      return t('auth_modal.default')
  }
})

watch(
  () => props.visible,
  (newValue, oldValue) => {
    if (newValue) {
      trackUmamiEvent('auth-modal-shown', { variant: props.variant })
    } else if (oldValue) {
      trackUmamiEvent('auth-modal-closed', { variant: props.variant })
    }
  }
)
</script>
