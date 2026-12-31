<template>
  <div
    v-if="reactions.length > 0"
    ref="row"
    class="mt-1 flex flex-wrap items-center gap-1 pointer-coarse:gap-y-4.5"
    :class="{ 'justify-end': alignEnd }"
  >
    <button
      v-for="reaction in reactions"
      :key="reaction.key"
      v-tooltip.top="namesInSheet ? null : reactorNames(reaction, viewerId).join('\n')"
      type="button"
      class="touch-target inline-flex items-center gap-1 rounded-full border px-2 py-0.5 text-xs leading-5 transition-colors"
      :class="[
        reaction.has_reacted
          ? 'border-primary-700 bg-primary-50 text-primary-800 dark:border-primary-400 dark:bg-primary-950 dark:text-primary-200'
          : 'border-surface-300 bg-surface-100 text-surface-700 not-aria-disabled:hover:bg-surface-200 dark:border-surface-600 dark:bg-surface-700 dark:text-surface-200 dark:not-aria-disabled:hover:bg-surface-600',
        { 'select-none [-webkit-touch-callout:none]': namesInSheet }
      ]"
      :data-reaction-key="reaction.key"
      :aria-pressed="reaction.has_reacted"
      :aria-disabled="!canToggle"
      :aria-label="reactionPillLabel(reaction, viewerId)"
      @click="canToggle && emit('toggle', reaction.key)"
      @focus="showTooltipOnKeyboardFocus"
      @blur="hideTooltip"
    >
      <span aria-hidden="true">{{ reaction.emoji }}</span>
      <span aria-hidden="true">{{ reaction.count }}</span>
    </button>

    <ChatReactorsSheet
      v-if="namesInSheet && namesKey"
      v-model:visible="isNamesOpen"
      :reaction="namesReaction"
      :viewer-id="viewerId"
    />
  </div>
</template>

<script setup>
import { computed, ref, useTemplateRef, watch } from 'vue'
import { useLongPress } from '../../../composables/useLongPress.js'
import { useUserSecurityStore } from '../../../store/user/security.js'
import { reactionPillLabel, reactorNames } from '../../../utils/chatReactors.js'
import { hideTooltip, showTooltipOnKeyboardFocus } from '../../../utils/keyboardTooltip.js'
import ChatReactorsSheet from './ChatReactorsSheet.vue'

/** The reactions a message already has. Adding one is MessageReactionPicker's, or the sheet's. */
const props = defineProps({
  reactions: { type: Array, default: () => [] },
  /** A message of the viewer's own sits on the right, so its reactions line up under it. */
  alignEnd: { type: Boolean, default: false },
  /** No hover to show a tooltip with, so who reacted goes in a sheet a long press opens instead. */
  namesInSheet: { type: Boolean, default: false },
  /** Without it they stay readable, names included, and a click changes nothing. */
  canToggle: { type: Boolean, default: false }
})

// The conversation that owns the message decides what a toggle calls.
const emit = defineEmits(['toggle'])

const userSecurityStore = useUserSecurityStore()

// Who is reading, named « Toi » among the people behind a pill (#1476).
const viewerId = computed(() => userSecurityStore.userProfile?.id ?? null)

// Read back from the row by key, so an open sheet follows a reaction that changes while it is open,
// and closes when the last person takes theirs back.
const namesKey = ref(null)
const isNamesOpen = ref(false)
const namesReaction = computed(
  () => props.reactions.find((reaction) => reaction.key === namesKey.value) ?? null
)
watch(namesReaction, (reaction) => {
  if (!reaction) isNamesOpen.value = false
})

function openNames(emojiKey) {
  namesKey.value = emojiKey
  isNamesOpen.value = true
}

useLongPress(useTemplateRef('row'), (event) => {
  const emojiKey = event.target.closest?.('[data-reaction-key]')?.dataset.reactionKey
  if (!props.namesInSheet || !emojiKey) return false
  openNames(emojiKey)
  return true
})
</script>
