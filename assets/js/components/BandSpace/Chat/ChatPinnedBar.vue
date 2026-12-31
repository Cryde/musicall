<template>
  <section
    v-if="pinnedMessages.length > 0"
    class="flex min-h-9 flex-col border-b border-surface-200 bg-surface-50 dark:border-surface-700 dark:bg-surface-800"
  >
    <button
      :id="toggleId"
      type="button"
      class="flex w-full shrink-0 items-center gap-2 px-4 py-2 text-left text-sm text-surface-700 pointer-coarse:min-h-11 hover:bg-surface-100 dark:text-surface-200 dark:hover:bg-surface-700"
      :aria-expanded="isExpanded"
      aria-controls="chat-pinned-messages"
      :aria-label="toggleLabel"
      @click="toggle"
    >
      <i class="pi pi-bookmark-fill text-primary-700 dark:text-primary-300" aria-hidden="true" />
      <span class="font-medium">{{ headline }}</span>
      <i
        class="pi ml-auto text-xs"
        :class="isExpanded ? 'pi-chevron-up' : 'pi-chevron-down'"
        aria-hidden="true"
      />
    </button>

    <!-- Ten pins take more than a phone's screen: the list scrolls, and the text box stays in view. -->
    <ul v-show="isExpanded" id="chat-pinned-messages" class="max-h-[40dvh] space-y-2 overflow-y-auto px-4 pb-3">
      <li v-for="message in pinnedMessages" :key="message['@id']" class="flex items-start gap-2">
        <!-- A convenience for the mouse only: the button beside it is the control, because the excerpt
             holds links of its own and a button may not contain them (#1039). -->
        <!-- biome-ignore lint/a11y/useKeyWithClickEvents: the « Aller au message » button is the keyboard path -->
        <div class="min-w-0 flex-1 cursor-pointer" @click="handleExcerptClick($event, message)">
          <!-- `truncate` keeps the excerpt to one line, and the sanitizer's `<br>` is neutralised so a
               multi line message cannot push the bar open. -->
          <!-- An attachment-only message has no text to excerpt (#971). -->
          <p
            v-if="message.content === ''"
            class="text-sm italic text-surface-600 dark:text-surface-300"
          >
            {{ t('band_space_chat.pinned_bar.attachment_only') }}
          </p>
          <p
            v-else
            class="truncate text-sm text-surface-900 [&_.chat-mention]:font-semibold [&_a]:text-primary-700 [&_a]:underline dark:text-surface-0 dark:[&_a]:text-primary-300 [&_br]:hidden"
            v-html="autoLink(message.content)"
          />
          <p class="mt-0.5 text-xs text-surface-600 dark:text-surface-300">
            {{ t('band_space_chat.pinned_bar.pinned_by', { author: message.author_display_name, pinner: message.pinned_by_display_name }) }}
          </p>
        </div>

        <button
          type="button"
          class="shrink-0 rounded-full px-2 py-1 text-surface-600 pointer-coarse:size-11 hover:bg-surface-200 dark:text-surface-300 dark:hover:bg-surface-700"
          :aria-label="t('band_space_chat.pinned_bar.go_to', { author: message.author_display_name })"
          :aria-busy="chatStore.jumpingTo === message.id"
          @click="goTo(message)"
        >
          <i
            class="pi text-xs"
            :class="chatStore.jumpingTo === message.id ? 'pi-spin pi-spinner' : 'pi-arrow-right'"
            aria-hidden="true"
          />
        </button>
        <button
          v-if="!readOnly"
          v-tooltip.left="hasNoHover ? null : t('band_space_chat.pinned_bar.unpin_tooltip')"
          type="button"
          class="shrink-0 rounded-full px-2 py-1 text-surface-600 pointer-coarse:size-11 hover:bg-surface-200 aria-busy:opacity-50 dark:text-surface-300 dark:hover:bg-surface-700"
          :aria-busy="chatPin.isPending(message)"
          :aria-label="t('band_space_chat.pinned_bar.unpin', { author: message.author_display_name })"
          @click="unpin(message)"
        >
          <i class="pi pi-bookmark-fill text-xs text-primary-700 dark:text-primary-300" aria-hidden="true" />
        </button>
      </li>
    </ul>
  </section>
</template>

<script setup>
import { computed, ref, useId } from 'vue'
import { useI18n } from 'vue-i18n'
import { useChatPin } from '../../../composables/useChatPin.js'
import { useHasNoHover } from '../../../composables/useIsPhone.js'
import { MESSAGES_ID } from '../../../constants/conversationLayout.js'
import { useBandSpaceChatStore } from '../../../store/bandSpace/bandSpaceChat.js'
import { autoLink } from '../../../utils/autoLink.js'
import { focusWhenLost } from '../../../utils/lostFocus.js'

const props = defineProps({
  bandSpaceId: { type: String, required: true },
  /** The space is pending deletion: the server refuses every write. */
  readOnly: { type: Boolean, default: false }
})

const { t } = useI18n()
const chatStore = useBandSpaceChatStore()
const chatPin = useChatPin(props.bandSpaceId)

// A tap would leave the tooltip open, over the next pin.
const hasNoHover = useHasNoHover()
const toggleId = useId()
const pinnedMessages = computed(() => chatStore.pinnedMessages)

// Null until the member says otherwise, so the bar opens itself for a single pin and stays out of the
// way once the band has several. Their choice wins from then on, including across a refetch.
const manualExpansion = ref(null)
const isExpanded = computed(() => manualExpansion.value ?? pinnedMessages.value.length <= 1)

const headline = computed(() =>
  t('band_space_chat.pinned_bar.headline', pinnedMessages.value.length)
)

// Built from the visible text rather than beside it: a speech input user says what they read, and a
// name that reworded the label would leave them unable to reach the control (WCAG 2.5.3).
const toggleLabel = computed(() =>
  isExpanded.value
    ? t('band_space_chat.pinned_bar.hide', { headline: headline.value })
    : t('band_space_chat.pinned_bar.show', { headline: headline.value })
)

function toggle() {
  manualExpansion.value = !isExpanded.value
}

/** Its row goes, then the whole bar with the last one. */
async function unpin(message) {
  await chatPin.togglePin(message)
  await focusWhenLost(toggleId)
  await focusWhenLost(MESSAGES_ID)
}

/** Wherever the message is in the history, a year back included (#1039). */
function goTo(message) {
  chatStore.jumpToMessage(props.bandSpaceId, message.id)
}

function handleExcerptClick(event, message) {
  if (!event.target.closest('a')) {
    goTo(message)
  }
}
</script>
