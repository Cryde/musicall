<template>
  <div class="flex min-w-0 flex-col" :class="isMine ? 'items-end' : 'items-start'">
    <!-- The edit box, which the list owns, takes the bubble's place so the conversation keeps its
         shape around it (#966). -->
    <slot v-if="isEditing" />

    <!-- A tombstone keeps its place in the block, muted and never coloured by side: what is left
         is the fact that somebody wrote here, not the message (#967). -->
    <div
      v-else-if="message.is_deleted"
      :id="`${elementId}-text`"
      class="rounded-2xl bg-surface-100 px-4 py-2 text-sm italic text-surface-600 dark:bg-surface-800 dark:text-surface-300"
      :class="cornerClasses"
    >
      {{ t('band_space_chat.message_list.deleted', deletedCount) }}
    </div>

    <template v-else>
      <!-- Shown without hovering: that a message was edited is part of what it says, and the bar above
           the list says what is pinned, this says which one. -->
      <p
        v-if="message.is_pinned || message.update_datetime"
        class="mx-1 my-0.5 flex gap-2 text-[11px] leading-4 text-surface-600 dark:text-surface-400"
      >
        <span v-if="message.is_pinned" class="inline-flex items-center gap-1">
          <i class="pi pi-bookmark-fill text-[10px]!" aria-hidden="true" />
          {{ t('band_space_chat.pin.pinned') }}
        </span>
        <span v-if="message.update_datetime">{{ t('band_space_chat.message_list.edited') }}</span>
      </p>

      <!-- The bubble, then its cards under it on the same side (#1555): a card has a frame of its own,
           and inside the bubble it was a box in a box. With the actions in a sheet, a long press or a
           context menu on either opens it, and the press is not also a text selection or the image
           preview's click. -->
      <div
        ref="pressable"
        class="relative flex min-w-0 max-w-full flex-col gap-1 text-left text-sm break-words"
        :class="[
          isMine ? 'items-end' : 'items-start',
          { 'select-none [-webkit-touch-callout:none]': actionsInSheet }
        ]"
      >
        <div
          v-if="!isCardOnlyMessage(message)"
          :id="`${elementId}-text`"
          class="min-w-0 max-w-full rounded-2xl px-4 py-2"
          :class="[
            isMine
              ? 'bg-primary-700 text-white [&_a]:text-white [&_a]:underline [&_.chat-mention]:font-semibold [&_.chat-mention]:text-white [&_.chat-mention]:underline [&_.chat-mention]:decoration-white/40'
              : 'bg-surface-100 dark:bg-surface-700 text-surface-900 dark:text-surface-0 [&_a]:text-primary-700 dark:[&_a]:text-primary-300 [&_a]:underline [&_.chat-mention]:font-semibold [&_.chat-mention]:text-primary-700 dark:[&_.chat-mention]:text-primary-300',
            cornerClasses
          ]"
        >
          <ChatReplyQuote
            v-if="message.reply_to"
            :quote="message.reply_to"
            :is-mine="isMine"
            @open="emit('open-reply')"
          />
          <ChatMessageImage
            v-if="message.image && imageSrc"
            :image="message.image"
            :src="imageSrc"
            :preview-src="imagePreviewSrc"
          />
          <ChatMessageVoiceNote v-if="message.voice_note && loadVoiceNote" :voice-note="message.voice_note" :fetch-blob="loadVoiceNote" />
          <!-- A message can carry no text (#971), and an empty line here would pad the bubble. -->
          <div v-if="message.content" v-html="autoLink(message.content)" />
        </div>
        <slot name="attachments" :message="message" />
        <!-- For the message that takes the focus, which its cards are otherwise left out of. -->
        <span v-if="cardsText" :id="`${elementId}-cards`" hidden>{{ cardsText }}</span>

        <!-- A keyboard or a screen reader opens the sheet from here: out of sight until focused, since a
             finger opens it with a long press, and over the message, whose place it must not take. -->
        <button
          v-if="actionsInSheet && hasActions"
          type="button"
          class="sr-only focus-visible:not-sr-only focus-visible:absolute! focus-visible:top-1 focus-visible:right-1 focus-visible:rounded-full focus-visible:bg-surface-200 focus-visible:px-2 focus-visible:py-0.5 focus-visible:text-[11px] focus-visible:text-surface-900 dark:focus-visible:bg-surface-700 dark:focus-visible:text-surface-0"
          @click="emit('open-actions')"
        >
          {{ t('message.actions.open') }}
        </button>
        <MessageHoverActions
          v-else-if="hasActions"
          :can-react="canReact"
          :can-reply="canReply"
          :has-menu="hasMenu"
          :overlay="overlay"
          :align-end="isMine"
          @reply="emit('reply')"
          @toggle-overlay="(kind, event) => emit('toggle-overlay', kind, event)"
        />
      </div>
    </template>

    <!-- To the eye, the time is under the group. -->
    <time v-if="!isEditing" :id="`${elementId}-time`" class="sr-only" :datetime="message.creation_datetime">
      {{ absoluteDate(message.creation_datetime, today) }}
    </time>

    <!-- A sibling of the bubble, never markup injected into its `v-html`: the preview is built by the
         client from the link, not sent by the server (#975). -->
    <MusicLinkPreview :content="message.content" :align-end="isMine" />

    <ChatMessageReactions
      :reactions="message.reactions"
      :align-end="isMine"
      :names-in-sheet="actionsInSheet"
      :can-toggle="canReact"
      @toggle="(emojiKey) => emit('react', emojiKey)"
    />
  </div>
</template>

<script setup>
import { computed, useTemplateRef } from 'vue'
import { useI18n } from 'vue-i18n'
import { useLongPress } from '../../../composables/useLongPress.js'
import absoluteDate from '../../../helper/date/absolute-date.js'
import { autoLink } from '../../../utils/autoLink.js'
import { isCardOnlyMessage } from '../../../utils/cardOnlyMessage.js'
import { messageCardsText } from '../../../utils/messageCardsText.js'
import MessageHoverActions from '../../Message/MessageHoverActions.vue'
import MusicLinkPreview from '../../Message/MusicLinkPreview.vue'
import ChatMessageImage from './ChatMessageImage.vue'
import ChatMessageReactions from './ChatMessageReactions.vue'
import ChatMessageVoiceNote from './ChatMessageVoiceNote.vue'
import ChatReplyQuote from './ChatReplyQuote.vue'

/**
 * One message of a conversation, the band chat's or a direct one (#1244). No store inside: the list
 * that holds it says what the viewer may do and answers what they did. The list also wraps it in a
 * `group/message` element, which the hover reveals of its buttons key on.
 */
const props = defineProps({
  message: { type: Object, required: true },
  /** The list's element for this message, which its text, its cards and its time describe. */
  elementId: { type: String, required: true },
  isMine: { type: Boolean, default: false },
  /** How many deleted messages this one stands for, itself included: see messageRows(). */
  deletedCount: { type: Number, default: 1 },
  /** From useToday(). */
  today: { type: Number, required: true },
  /** From bubbleCornerClasses(), which needs the message's place in its block. */
  cornerClasses: { type: String, default: '' },
  isEditing: { type: Boolean, default: false },
  imageSrc: { type: String, default: null },
  imagePreviewSrc: { type: String, default: null },
  /** Fetches a voice note as a blob; null where the conversation has none. */
  loadVoiceNote: { type: Function, default: null },
  /** The conversation decides on each of these, a deleted message included: see its allowedActions(). */
  canReact: { type: Boolean, default: false },
  canReply: { type: Boolean, default: false },
  /** Whether anything else can be done with it: see messageMenuItems(). */
  hasMenu: { type: Boolean, default: false },
  /** 'menu' or 'picker' while the list has one of them open over this message. */
  overlay: { type: String, default: null },
  /**
   * Where there is no hover to reveal them, the buttons beside the message leave for a sheet the list
   * opens on `open-actions`.
   */
  actionsInSheet: { type: Boolean, default: false }
})

const emit = defineEmits([
  'react',
  'reply',
  'open-reply',
  // 'menu' or 'picker', and the click whose button the list opens it from.
  'toggle-overlay',
  'open-actions'
])

const { t } = useI18n()

const cardsText = computed(() => messageCardsText(props.message))
const hasActions = computed(() => props.canReact || props.canReply || props.hasMenu)

useLongPress(useTemplateRef('pressable'), () => {
  if (!props.actionsInSheet || !hasActions.value) return false
  emit('open-actions')
  return true
})
</script>
