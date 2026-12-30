<template>
  <BottomSheet v-model:visible="visible" :title="t('message.actions.open')">
    <template #header>
      <!-- The sheet can cover the message it is about. -->
      <div v-if="message" class="min-w-0 flex-1 text-sm">
        <p class="m-0 truncate text-surface-600 dark:text-surface-300">
          <span class="font-semibold text-surface-900 dark:text-surface-0">{{ quote.author_display_name }}</span>
          ·
          <time :datetime="message.creation_datetime">{{ absoluteDate(message.creation_datetime) }}</time>
        </p>
        <p class="m-0 truncate text-surface-700 dark:text-surface-200">{{ replyQuoteText(quote, t) }}</p>
      </div>
    </template>

    <template v-if="message">
      <div v-if="canReact" class="flex justify-between gap-1 px-4 pb-3" role="group" :aria-label="t('band_space_chat.reaction.choose')">
        <!-- Nine buttons share the row, so they shrink on a narrow phone rather than overflow it, and take the finger
             above and below instead. -->
        <button
          v-for="choice in QUICK_REACTIONS"
          :key="choice.key"
          type="button"
          class="relative inline-flex aspect-square min-w-0 max-w-10 flex-1 items-center justify-center rounded-full text-xl transition-colors after:absolute after:inset-x-0 after:-inset-y-2"
          :class="hasReacted(message.reactions, choice.key) ? 'bg-primary-100 ring-2 ring-primary dark:bg-primary-950' : 'bg-surface-100 hover:bg-surface-200 dark:bg-surface-800 dark:hover:bg-surface-700'"
          :aria-label="chatReactionLabel(choice.key)"
          :aria-pressed="hasReacted(message.reactions, choice.key)"
          @click="close(() => emit('react', choice.key))"
        >
          <span aria-hidden="true">{{ choice.emoji }}</span>
        </button>
        <!-- Any other emoji (#1477): the full picker opens under the row. -->
        <button
          type="button"
          class="relative inline-flex aspect-square min-w-0 max-w-10 flex-1 items-center justify-center rounded-full bg-surface-100 text-surface-700 transition-colors after:absolute after:inset-x-0 after:-inset-y-2 hover:bg-surface-200 dark:bg-surface-800 dark:text-surface-200 dark:hover:bg-surface-700"
          :aria-label="t('band_space_chat.reaction.more')"
          :aria-expanded="isFullPickerOpen"
          @click="isFullPickerOpen = !isFullPickerOpen"
        >
          <i class="pi pi-plus" aria-hidden="true" />
        </button>
      </div>
      <!-- The picker's own CSS is unlayered, so the utilities need their `!` to beat it. -->
      <EmojiPickerPanel
        v-if="isFullPickerOpen"
        class="!mx-4 !mb-3 !w-auto !shadow-none"
        @select="(character) => close(() => emit('react', reactionKeyFor(character)))"
      />

      <ul class="m-0 list-none divide-y divide-surface-200 border-t border-surface-200 p-0 dark:divide-surface-700 dark:border-surface-700">
        <li v-for="item in items" :key="item.key">
          <SheetAction
            :icon="item.icon"
            :danger="item.isDanger"
            :disabled="item.isDisabled"
            @click="close(() => emit('act', item.key))"
          >
            {{ t(item.labelKey) }}
          </SheetAction>
        </li>
      </ul>
    </template>
  </BottomSheet>
</template>

<script setup>
import { defineAsyncComponent, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import {
  chatReactionLabel,
  QUICK_REACTIONS,
  reactionKeyFor
} from '../../constants/chatReactions.js'
import absoluteDate from '../../helper/date/absolute-date.js'
import { hasReacted } from '../../utils/chatReactionToggle.js'
import { replyQuoteText } from '../../utils/chatReply.js'
import BottomSheet from '../Global/BottomSheet.vue'
import SheetAction from '../Global/SheetAction.vue'

// Loaded on the first « + », not with every conversation: few reactions need more than the quick picks.
const EmojiPickerPanel = defineAsyncComponent(() => import('../Global/EmojiPickerPanel.vue'))

/**
 * What a long press on a message opens where there is no hover, in a direct conversation and in the band
 * chat: the reactions, then messageActionItems(). The conversation does the work; this only asks.
 */
defineProps({
  message: { type: Object, default: null },
  /** The message as a reply would quote it: who wrote it, and its first words. */
  quote: { type: Object, default: null },
  canReact: { type: Boolean, default: false },
  items: { type: Array, default: () => [] }
})

const emit = defineEmits(['react', 'act'])

const visible = defineModel('visible', { type: Boolean, default: false })

const { t } = useI18n()
const isFullPickerOpen = ref(false)

// The sheet opens on its row of actions each time, never on a picker left open.
watch(visible, (isVisible) => {
  if (!isVisible) isFullPickerOpen.value = false
})

function close(then) {
  visible.value = false
  then()
}
</script>
