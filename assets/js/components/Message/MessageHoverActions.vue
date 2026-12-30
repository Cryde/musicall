<template>
  <!-- Beside the message and out of the flow, so nothing moves when they show (#1661). While a menu or the
       picker is open, only its own message keeps them. -->
  <div
    class="absolute top-1/2 flex -translate-y-1/2 transition-opacity duration-150"
    :class="[
      alignEnd ? 'right-full flex-row-reverse pr-1.5' : 'left-full pl-1.5',
      overlay
        ? 'opacity-100'
        : 'opacity-0 group-hover/message:opacity-100 group-focus-visible/message:opacity-100 has-focus-visible:opacity-100 in-data-overlay-open:pointer-events-none in-data-overlay-open:opacity-0!'
    ]"
  >
    <button
      v-for="button in buttons"
      :key="button.icon"
      v-tooltip.top="{ value: overlay ? null : button.label, showDelay: TOOLTIP_DELAY_MS }"
      type="button"
      class="inline-flex size-8 cursor-pointer items-center justify-center rounded-full text-surface-600 transition-colors hover:bg-surface-200 hover:text-surface-900 aria-expanded:bg-surface-200 dark:text-surface-300 dark:hover:bg-surface-700 dark:hover:text-surface-0 dark:aria-expanded:bg-surface-700"
      :class="button.class"
      :aria-label="button.label"
      :aria-haspopup="button.popup"
      :aria-expanded="button.opens && overlay === button.opens"
      @click="handleClick(button, $event)"
      @focus="showTooltipOnKeyboardFocus"
      @blur="hideTooltip"
    >
      <i class="pi" :class="button.icon" aria-hidden="true" />
    </button>
  </div>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { hideTooltip, showTooltipOnKeyboardFocus } from '../../utils/keyboardTooltip.js'
import { REPLY_ICON } from '../../utils/messageActionItems.js'

/** Long enough for the mouse to cross the buttons without a label under each. */
const TOOLTIP_DELAY_MS = 250

/**
 * What a mouse or a keyboard finds beside a message: react, reply, and « ⋮ » for everything else. Its parent
 * is `relative` and as wide as the message, inside the list's `group/message`.
 */
const props = defineProps({
  canReact: { type: Boolean, default: false },
  canReply: { type: Boolean, default: false },
  hasMenu: { type: Boolean, default: false },
  /** 'menu' or 'picker' while one of them is open over this message. */
  overlay: { type: String, default: null },
  /** A message of the reader's own sits on the right, so its buttons go on its left. */
  alignEnd: { type: Boolean, default: false }
})

const emit = defineEmits([
  'reply',
  // 'menu' or 'picker', and the click whose button it opens from.
  'toggle-overlay'
])

const { t } = useI18n()

// From the message outwards.
const buttons = computed(() =>
  [
    props.canReact && {
      icon: 'pi-face-smile',
      label: t('band_space_chat.reaction.add'),
      popup: 'dialog',
      opens: 'picker'
    },
    props.canReply && {
      icon: REPLY_ICON,
      label: t('band_space_chat.reply.action'),
      // Hidden by the list while one of its messages is edited, so that does not redraw every message.
      class: 'in-data-editing:hidden'
    },
    props.hasMenu && {
      icon: 'pi-ellipsis-v',
      label: t('message.thread.more_actions'),
      popup: 'menu',
      opens: 'menu'
    }
  ].filter(Boolean)
)

function handleClick({ opens }, event) {
  // Opening something redraws the button, and PrimeVue then forgets the tooltip it was about to show.
  hideTooltip(event)
  if (opens) emit('toggle-overlay', opens, event)
  else emit('reply')
}
</script>
