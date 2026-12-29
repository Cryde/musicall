<template>
  <div
    v-if="canAdd || reactions.length > 0"
    ref="row"
    class="mt-1 flex flex-wrap items-center gap-1"
    :class="{ 'justify-end': alignEnd }"
  >
    <button
      v-for="reaction in reactions"
      :key="reaction.key"
      v-tooltip.top="namesInSheet ? null : reactorNames(reaction, viewerId).join('\n')"
      type="button"
      class="inline-flex items-center gap-1 rounded-full border px-2 py-0.5 text-xs leading-5 transition-colors"
      :class="[
        reaction.has_reacted
          ? 'border-primary-700 bg-primary-50 text-primary-800 dark:border-primary-400 dark:bg-primary-950 dark:text-primary-200'
          : 'border-surface-300 bg-surface-100 text-surface-700 hover:bg-surface-200 dark:border-surface-600 dark:bg-surface-700 dark:text-surface-200 dark:hover:bg-surface-600',
        { 'select-none [-webkit-touch-callout:none]': namesInSheet }
      ]"
      :data-reaction-key="reaction.key"
      :aria-pressed="reaction.has_reacted"
      :aria-label="reactionPillLabel(reaction, viewerId)"
      @click="handleToggle(reaction.key)"
      @focus="showTooltipOnKeyboardFocus"
      @blur="hideTooltip"
    >
      <span aria-hidden="true">{{ reaction.emoji }}</span>
      <span aria-hidden="true">{{ reaction.count }}</span>
    </button>

    <!-- Always in the DOM so it stays reachable by keyboard and by a screen reader, and only
         revealed on hover or focus so a quiet conversation is not a column of smileys. Left out where
         the message's actions sheet carries the reactions instead. -->
    <button
      v-if="canAdd"
      type="button"
      class="inline-flex h-6 w-6 items-center justify-center rounded-full text-surface-600 transition-opacity hover:bg-surface-200 dark:text-surface-300 dark:hover:bg-surface-600"
      :class="
        isPickerOpen
          ? 'opacity-100'
          : 'opacity-0 focus-visible:opacity-100 group-hover/message:opacity-100'
      "
      :aria-label="t('band_space_chat.reaction.add')"
      aria-haspopup="dialog"
      :aria-expanded="isPickerOpen"
      @click="handleOpenPicker"
    >
      <i class="pi pi-face-smile text-sm" aria-hidden="true" />
    </button>

    <Popover v-if="canAdd" ref="pickerRef" @show="isPickerOpen = true" @hide="handlePickerHidden">
      <!-- Watched for size: the popover is placed again whenever the full picker grows it. -->
      <div ref="pickerContent">
        <div class="flex gap-1" role="group" :aria-label="t('band_space_chat.reaction.choose')">
          <button
            v-for="choice in QUICK_REACTIONS"
            :key="choice.key"
            type="button"
            class="inline-flex h-9 w-9 items-center justify-center rounded-lg text-lg transition-colors hover:bg-surface-100 dark:hover:bg-surface-700"
            :aria-label="chatReactionLabel(choice.key)"
            :aria-pressed="isHeld(choice.key)"
            @click="handlePick(choice.key)"
          >
            <span aria-hidden="true">{{ choice.emoji }}</span>
          </button>
          <!-- Any other emoji (#1477): the full picker opens under the row, in the same popover. -->
          <button
            type="button"
            class="inline-flex h-9 w-9 items-center justify-center rounded-lg text-surface-600 transition-colors hover:bg-surface-100 dark:text-surface-300 dark:hover:bg-surface-700"
            :aria-label="t('band_space_chat.reaction.more')"
            :aria-expanded="isFullPickerOpen"
            @click="isFullPickerOpen = !isFullPickerOpen"
          >
            <i class="pi pi-plus text-sm" aria-hidden="true" />
          </button>
        </div>
        <!-- The picker's own CSS is unlayered, so the utilities need their `!` to beat it. -->
        <EmojiPickerPanel v-if="isFullPickerOpen" class="!mt-2 !shadow-none" @select="handlePickCharacter" />
      </div>
    </Popover>

    <ChatReactorsSheet
      v-if="namesInSheet && namesKey"
      v-model:visible="isNamesOpen"
      :reaction="namesReaction"
      :viewer-id="viewerId"
    />
  </div>
</template>

<script setup>
import { useResizeObserver } from '@vueuse/core'
import Popover from 'primevue/popover'
import { computed, defineAsyncComponent, onBeforeUnmount, ref, useTemplateRef, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useLongPress } from '../../../composables/useLongPress.js'
import {
  chatReactionLabel,
  QUICK_REACTIONS,
  reactionKeyFor
} from '../../../constants/chatReactions.js'
import { useUserSecurityStore } from '../../../store/user/security.js'
import { hasReacted } from '../../../utils/chatReactionToggle.js'
import { reactionPillLabel, reactorNames } from '../../../utils/chatReactors.js'
import ChatReactorsSheet from './ChatReactorsSheet.vue'

// Loaded on the first « + », not with every conversation: few reactions need more than the quick picks.
const EmojiPickerPanel = defineAsyncComponent(() => import('../../Global/EmojiPickerPanel.vue'))

const props = defineProps({
  reactions: { type: Array, default: () => [] },
  /** A message of the viewer's own sits on the right, so its reactions line up under it. */
  alignEnd: { type: Boolean, default: false },
  /** The « + » and its picker; false where a sheet offers the reactions (a touch screen has no hover). */
  canAdd: { type: Boolean, default: true }
})

// The conversation that owns the message decides what a toggle calls.
const emit = defineEmits(['toggle', 'picker-toggled'])

const { t } = useI18n()
const userSecurityStore = useUserSecurityStore()
const pickerRef = ref(null)
const isPickerOpen = ref(false)
const isFullPickerOpen = ref(false)

// Who is reading, named « Toi » among the people behind a pill (#1476).
const viewerId = computed(() => userSecurityStore.userProfile?.id ?? null)
// No hover to show a tooltip with, so who reacted goes in a sheet a long press opens instead.
const namesInSheet = computed(() => !props.canAdd)

function isHeld(emojiKey) {
  return hasReacted(props.reactions, emojiKey)
}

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
  if (!namesInSheet.value || !emojiKey) return false
  openNames(emojiKey)
  return true
})

// PrimeVue's tooltip listens either for hover or for focus, never both, so a keyboard reaching a pill
// replays the hover. Only for a visible focus: a mouse click focuses the pill as well, and the click
// is what hides the tooltip.
function showTooltipOnKeyboardFocus(event) {
  if (event.target.matches(':focus-visible'))
    event.target.dispatchEvent(new MouseEvent('mouseenter'))
}

function hideTooltip(event) {
  event.target.dispatchEvent(new MouseEvent('mouseleave'))
}

function handleOpenPicker(event) {
  pickerRef.value?.toggle(event)
}

function handleToggle(emojiKey) {
  emit('toggle', emojiKey)
}

function handlePick(emojiKey) {
  handleToggle(emojiKey)
  pickerRef.value?.hide()
}

function handlePickCharacter(character) {
  handlePick(reactionKeyFor(character))
}

useResizeObserver(useTemplateRef('pickerContent'), () => pickerRef.value?.alignOverlay())

watch(isPickerOpen, (isOpen) => emit('picker-toggled', isOpen))
// Gone with its message, or with the « + », neither of which hides it first.
watch(
  () => props.canAdd,
  (canAdd) => {
    if (!canAdd) handlePickerHidden()
  }
)
onBeforeUnmount(() => {
  if (isPickerOpen.value) emit('picker-toggled', false)
})

function handlePickerHidden() {
  isPickerOpen.value = false
  isFullPickerOpen.value = false
}
</script>
