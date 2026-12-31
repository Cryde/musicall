<template>
  <div
    v-if="isShown"
    class="flex shrink-0 items-center gap-3 bg-surface-100 pr-2 pl-4 short:hidden text-[0.8125rem] leading-[1.125rem] text-surface-700 dark:bg-surface-800 dark:text-surface-200"
  >
    <p class="m-0 flex-1">{{ t('message.list.long_press_hint') }}</p>
    <Button
      icon="pi pi-times"
      severity="secondary"
      text
      rounded
      size="small"
      class="size-11! shrink-0"
      :aria-label="t('message.list.long_press_dismiss')"
      @click="close"
    />
  </div>
</template>

<script setup>
import Button from 'primevue/button'
import { useI18n } from 'vue-i18n'
import { useLongPressHint } from '../../composables/useLongPressHint.js'
import { MESSAGES_ID } from '../../constants/conversationLayout.js'
import { focusWhenLost } from '../../utils/lostFocus.js'

/** Above the text box of a conversation: nothing else says that a message has actions on a phone (#1674). */
const { t } = useI18n()
const { isShown, dismiss } = useLongPressHint()

function close() {
  dismiss()
  focusWhenLost(MESSAGES_ID)
}
</script>
