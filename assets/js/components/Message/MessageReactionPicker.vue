<template>
  <!-- Above the message, so the text box stays in view. -->
  <PopoverAbove
    ref="popover"
    class="rounded-xl! before:hidden! after:hidden!"
    :pt="{ content: { class: 'p-1.5!' } }"
    @show="focusFirstEmoji"
    @hide="emit('hide', message.id)"
  >
    <div ref="content">
      <div class="flex gap-0.5" role="group" :aria-label="t('band_space_chat.reaction.choose')">
        <button
          v-for="choice in QUICK_REACTIONS"
          :key="choice.key"
          type="button"
          class="inline-flex size-9 cursor-pointer items-center justify-center rounded-lg text-lg transition-colors hover:bg-surface-200 dark:hover:bg-surface-700"
          :class="{ 'bg-primary-100 dark:bg-primary-950': hasReacted(message.reactions, choice.key) }"
          :aria-label="chatReactionLabel(choice.key)"
          :aria-pressed="hasReacted(message.reactions, choice.key)"
          @click="pick(choice.key)"
        >
          <span aria-hidden="true">{{ choice.emoji }}</span>
        </button>
        <!-- Any other emoji (#1477): the full picker opens under the row, in the same popover. -->
        <button
          type="button"
          class="inline-flex size-9 cursor-pointer items-center justify-center rounded-lg text-surface-600 transition-colors hover:bg-surface-200 dark:text-surface-300 dark:hover:bg-surface-700"
          :aria-label="t('band_space_chat.reaction.more')"
          :aria-expanded="isFullPickerOpen"
          @click="isFullPickerOpen = !isFullPickerOpen"
        >
          <i class="pi pi-plus text-sm" aria-hidden="true" />
        </button>
      </div>
      <!-- As wide as the row, nine to a line like it, and on its background: no box in the box. The `!` is
           for the picker's own CSS, unlayered. -->
      <EmojiPickerPanel
        v-if="isFullPickerOpen"
        :per-line="9"
        class="mt-1.5! w-full! shadow-none! [--v3-picker-bg:var(--p-popover-background)]!"
        @select="(character) => pick(reactionKeyFor(character))"
      />
    </div>
  </PopoverAbove>
</template>

<script setup>
import { defineAsyncComponent, ref, useTemplateRef } from 'vue'
import { useI18n } from 'vue-i18n'
import {
  chatReactionLabel,
  QUICK_REACTIONS,
  reactionKeyFor
} from '../../constants/chatReactions.js'
import { hasReacted } from '../../utils/chatReactionToggle.js'
import PopoverAbove from '../Global/PopoverAbove.js'

// Loaded on the first « + », not with every conversation: few reactions need more than the quick picks.
const EmojiPickerPanel = defineAsyncComponent(() => import('../Global/EmojiPickerPanel.vue'))

/** The emojis a mouse or a keyboard adds to a message: the quick picks, then any other. */
defineProps({
  message: { type: Object, required: true }
})

const emit = defineEmits(['react', 'hide'])

const { t } = useI18n()
const popover = useTemplateRef('popover')
const content = useTemplateRef('content')
const isFullPickerOpen = ref(false)

/** At the end of the page, it is out of reach of the Tab that follows the button. */
function focusFirstEmoji() {
  content.value.querySelector('button').focus()
}

function pick(emojiKey) {
  emit('react', emojiKey)
  popover.value.target.focus()
  popover.value.hide()
}

defineExpose({
  show: (button) => {
    // It opens on the quick picks each time, never on a full picker left open.
    isFullPickerOpen.value = false
    popover.value.show({ currentTarget: button })
  },
  hide: () => popover.value.hide()
})
</script>
