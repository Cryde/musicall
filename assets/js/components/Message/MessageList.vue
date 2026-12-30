<template>
  <!-- `relative` keeps the visually hidden texts inside: out of it, a jump also scrolls the panel around
       and slides the bars above the list out of view.
       A keyboard stops on the list, then on one message: see useMessageKeyboard(). -->
  <div
    :id="MESSAGES_ID"
    ref="messagesContainer"
    class="@container relative flex-1 overflow-y-auto p-4 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-primary-500"
    role="log"
    tabindex="0"
    :aria-label="conversation.label"
    :aria-describedby="keyboardHintId"
    :data-overlay-open="isMenuOrPickerOpen ? '' : null"
    :data-editing="editingId === null ? null : ''"
    @keydown="handleKeydown"
  >
    <p :id="keyboardHintId" hidden>{{ t('message.list.keyboard_hint') }}</p>
    <div ref="messagesContent" class="space-y-4">
      <!-- A spinner rather than `loading`, here and below: that disables the button, which loses the focus. -->
      <div v-if="conversation.hasOlder" class="flex justify-center">
        <Button
          :label="t('message.list.load_older')"
          severity="secondary"
          outlined
          size="small"
          class="pointer-coarse:min-h-11!"
          data-load-past="older"
          :icon="conversation.isLoadingOlder ? SPINNER : undefined"
          :aria-busy="conversation.isLoadingOlder"
          @click="loadOlder($event.currentTarget)"
        />
      </div>
      <Message v-if="conversation.loadOlderError" severity="error" :closable="false">
        {{ conversation.loadOlderError }}
      </Message>

      <!-- One block per burst (#1031): the author and the time belong to the block, and only the bubbles
           repeat inside it. -->
      <template v-for="(block, blockIndex) in messageBlocks" :key="block.messages[0]['@id']">
        <!-- Dated only when the conversation resumes after a silence, so a busy exchange is marked once at
             its start rather than every time the speaker changes. -->
        <p
          v-if="needsTimeSeparator(messageBlocks[blockIndex - 1], block)"
          class="mb-2 text-center text-xs text-surface-500 dark:text-surface-400"
        >
          <time :datetime="block.messages[0].creation_datetime">
            {{ absoluteDate(block.messages[0].creation_datetime, today) }}
          </time>
        </p>

        <div class="flex gap-3">
          <ChatPresenceAvatar
            v-if="conversation.showsAuthors && !block.isMine"
            :username="block.author.username"
            :display-name="block.author.displayName"
            :picture-url="block.author.pictureUrl"
            :online="block.author.isOnline"
            class="mt-1"
          />

          <div
            class="flex min-w-0 flex-1 flex-col gap-1"
            :class="block.isMine ? 'items-end' : 'items-start'"
          >
            <!-- Your own side says it is you: no picture, and your name for a screen reader only. -->
            <template v-if="conversation.showsAuthors">
              <span v-if="block.isMine" class="sr-only">{{ block.author.displayName }}</span>
              <div
                v-else
                class="max-w-full truncate text-xs font-semibold text-surface-700 dark:text-surface-200"
              >
                <UserName
                  :username="block.author.username"
                  :display-name="block.author.displayName"
                  variant="tooltip"
                />
                <span v-if="block.author.isOnline" class="sr-only">{{ t('message.list.online') }}</span>
              </div>
            </template>

            <div
              v-for="({ message, ids }, index) in block.rows"
              :id="elementIdOf(message.id)"
              :key="message['@id']"
              :data-message="message.id"
              role="article"
              tabindex="-1"
              :aria-label="block.author.displayName"
              :aria-describedby="descriptionIdsOf(message)"
              class="group/message flex flex-col rounded-2xl transition-shadow duration-300 focus-visible:outline-2 focus-visible:outline-primary-500"
              :class="[
                widthOf(message),
                { 'ring-2 ring-primary-500': ids.includes(highlightedMessageId) }
              ]"
            >
              <slot name="above" :message="message" />
              <ChatMessageBubble
                :message="message"
                :element-id="elementIdOf(message.id)"
                :is-mine="block.isMine"
                :deleted-count="ids.length"
                :today="today"
                :corner-classes="bubbleCornerClasses(index, block.rows.length, block.isMine)"
                :is-editing="editingId === message.id"
                :image-src="message.image ? conversation.imageUrl(message.image.file_id) : null"
                :image-preview-src="message.image ? conversation.imagePreviewUrl(message.image.file_id) : null"
                :load-voice-note="conversation.loadVoiceNote"
                :actions-in-sheet="actionsInSheet"
                v-bind="buttonsOf(message)"
                :overlay="overlayOf(message)"
                @react="(emojiKey) => react(message, emojiKey)"
                @reply="act('reply', message)"
                @open-reply="conversation.jumpTo(message.reply_to.id)"
                @toggle-overlay="(kind, event) => toggleOverlay(kind, message, event)"
                @open-actions="openSheet(message)"
              >
                <ChatMessageEditBox
                  v-model="editContent"
                  :members="conversation.mentionableMembers"
                  :is-saving="isSaving"
                  :error="saveError"
                  :can-save="hasEditChanges"
                  @save="saveEdit"
                  @cancel="cancelEdit"
                />
                <!-- Under another name than the loop's: reading that one here would re-render every
                     bubble each time the list does. -->
                <template #attachments="{ message: shown }">
                  <slot name="attachments" :message="shown" />
                </template>
              </ChatMessageBubble>
            </div>

            <!-- When the last of them was sent. A screen reader hears the time of each with the message. -->
            <p
              class="mx-1 text-xs text-surface-500 dark:text-surface-400"
              :class="{ 'text-right': block.isMine }"
            >
              <time :datetime="block.messages.at(-1).creation_datetime" aria-hidden="true">
                {{ timeOfDay(block.messages.at(-1).creation_datetime) }}
              </time>
              <template v-if="conversation.receipt && blockIndex === messageBlocks.length - 1">
                <span aria-hidden="true"> · </span>{{ conversation.receipt }}
              </template>
            </p>
          </div>
        </div>
      </template>

      <!-- Reading a window up the history (#1039, #1380): the conversation goes on below it, and the way
           back to the present stays in reach however far the reader has scrolled. -->
      <template v-if="conversation.hasNewer">
        <Message v-if="conversation.loadNewerError" severity="error" :closable="false">
          {{ conversation.loadNewerError }}
        </Message>
        <div class="flex justify-center">
          <Button
            :label="t('message.list.load_newer')"
            severity="secondary"
            outlined
            size="small"
            class="pointer-coarse:min-h-11!"
            data-load-past="newer"
            :icon="conversation.isLoadingNewer ? SPINNER : undefined"
            :aria-busy="conversation.isLoadingNewer"
            @click="loadNewer($event.currentTarget)"
          />
        </div>
        <div class="sticky bottom-0 flex justify-center pb-1">
          <Button
            :label="t('message.list.back_to_latest')"
            icon="pi pi-arrow-down"
            size="small"
            rounded
            class="shadow-md pointer-coarse:min-h-11!"
            @click="returnToLatest"
          />
        </div>
      </template>

      <ChatNewMessagesButton :count="newBelowCount" @show="showNewMessages" />
    </div>
    <span ref="endOfList" tabindex="-1" class="sr-only" />

    <ReportDialog
      v-if="isReportVisible !== null"
      v-model:visible="isReportVisible"
      :target-type="conversation.reportTargetType"
      :target-id="reportedMessageId"
    />

    <MessageActionsSheet
      v-if="actionsInSheet"
      v-model:visible="isSheetOpen"
      :message="overlayMessage"
      :quote="overlayMessage ? replyQuoteFromMessage(overlayMessage, conversation.authorOf) : null"
      :can-react="overlayActions.canReact"
      :items="overlayMessage ? messageActionItems(overlayMessage, overlayActions) : []"
      @react="(emojiKey) => react(overlayMessage, emojiKey)"
      @act="(action) => act(action, overlayMessage)"
    />
    <!-- One of each for the whole list, drawn again for each message: PrimeVue does not move an open one. -->
    <template v-else-if="overlayMessage">
      <MessageActionsMenu
        ref="menu"
        :key="`menu-${overlayMessage.id}`"
        :message="overlayMessage"
        :items="messageMenuItems(overlayMessage, overlayActions)"
        @act="(action) => act(action, overlayMessage)"
        @hide="(messageId) => closeOverlay('menu', messageId)"
      />
      <MessageReactionPicker
        ref="picker"
        :key="`picker-${overlayMessage.id}`"
        :message="overlayMessage"
        @react="(emojiKey) => react(overlayMessage, emojiKey)"
        @hide="(messageId) => closeOverlay('picker', messageId)"
      />
    </template>
  </div>
</template>

<script setup>
import { useTimeoutFn } from '@vueuse/core'
import Button from 'primevue/button'
import Message from 'primevue/message'
import { computed, nextTick, onMounted, ref, useId, useTemplateRef, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useChatMessageActions } from '../../composables/useChatMessageActions.js'
import { useConversationScroll } from '../../composables/useConversationScroll.js'
import { useLongPressHint } from '../../composables/useLongPressHint.js'
import { useMessageKeyboard } from '../../composables/useMessageKeyboard.js'
import { useMessageOverlay } from '../../composables/useMessageOverlay.js'
import { useToday } from '../../composables/useToday.js'
import {
  MESSAGE_WIDTH,
  MESSAGES_ID,
  POLL_WIDTH,
  WIDTH_BESIDE_ACTIONS
} from '../../constants/conversationLayout.js'
import absoluteDate, { timeOfDay } from '../../helper/date/absolute-date.js'
import { isPollMessage } from '../../utils/chatPoll.js'
import { replyQuoteFromMessage } from '../../utils/chatReply.js'
import { messageRows } from '../../utils/deletedMessageRuns.js'
import { focusWhenLost } from '../../utils/lostFocus.js'
import { messageActionItems, messageMenuItems } from '../../utils/messageActionItems.js'
import { bubbleCornerClasses } from '../../utils/messageBubbleCorners.js'
import { groupMessages, needsTimeSeparator } from '../../utils/messageGrouping.js'
import ChatMessageBubble from '../BandSpace/Chat/ChatMessageBubble.vue'
import ChatMessageEditBox from '../BandSpace/Chat/ChatMessageEditBox.vue'
import ChatNewMessagesButton from '../BandSpace/Chat/ChatNewMessagesButton.vue'
import ChatPresenceAvatar from '../BandSpace/Chat/ChatPresenceAvatar.vue'
import { windowOnDemand } from '../Global/windowOnDemand.js'
import UserName from '../User/UserName.vue'
import MessageActionsMenu from './MessageActionsMenu.vue'
import MessageActionsSheet from './MessageActionsSheet.vue'
import MessageReactionPicker from './MessageReactionPicker.vue'

const ReportDialog = windowOnDemand(() => import('../Report/ReportDialog.vue'))

/**
 * The messages of a conversation, a direct one or a band's (#1658). No store inside: useDirectConversation()
 * and useBandConversation() describe theirs in the same terms, and what only one of them shows comes in the
 * `above` and `attachments` slots, each given the message.
 *
 * Mounted once there are messages to show, and again after each load that replaces them.
 */
const props = defineProps({
  conversation: { type: Object, required: true }
})

/** A message was picked to answer, so whoever holds the composer can put the reader in it. */
const emit = defineEmits(['reply'])

const SPINNER = 'pi pi-spin pi-spinner'
/** Long enough for a screen reader to have passed over what was just added. */
const SILENCE_MS = 1000

const { t } = useI18n()
const today = useToday()
const { dismiss: dismissLongPressHint } = useLongPressHint()
const keyboardHintId = useId()
const messagesContainer = useTemplateRef('messagesContainer')
const messagesContent = useTemplateRef('messagesContent')
const isReportVisible = ref(null)
const reportedMessageId = ref(null)

const messageBlocks = computed(() =>
  groupMessages(
    props.conversation.messages,
    (message) => props.conversation.authorOf(message).id
  ).map((block) => ({
    ...block,
    rows: messageRows(block.messages),
    author: props.conversation.authorOf(block.messages[0]),
    isMine: props.conversation.isMine(block.messages[0])
  }))
)

const { actionsInSheet, overlay, overlayMessage, openOverlay, closeOverlay, overlayOf } =
  useMessageOverlay(() => props.conversation.messages)
const overlays = { menu: useTemplateRef('menu'), picker: useTemplateRef('picker') }

const overlayActions = computed(() =>
  overlayMessage.value
    ? props.conversation.allowedActions(overlayMessage.value, editingId.value !== null)
    : {}
)
const isMenuOrPickerOpen = computed(() => overlay.value === 'menu' || overlay.value === 'picker')
const isSheetOpen = computed({
  get: () => overlay.value === 'sheet',
  set: () => closeOverlay('sheet', overlayMessage.value?.id)
})

/** The long press is known from here on. */
function openSheet(message) {
  dismissLongPressHint()
  openOverlay('sheet', message)
}

async function toggleOverlay(kind, message, { currentTarget: button }) {
  if (overlayOf(message) === kind) {
    overlays[kind].value.hide()
    return
  }
  openOverlay(kind, message)
  // PrimeVue never places what is shown as it mounts.
  await nextTick()
  overlays[kind].value?.show(button)
}

const {
  editingId,
  editContent,
  isSaving,
  saveError,
  hasEditChanges,
  startEdit,
  cancelEdit,
  saveEdit,
  copyText,
  confirmDelete
} = useChatMessageActions({
  messages: () => props.conversation.messages,
  edit: props.conversation.editMessage,
  remove: deleteMessage,
  reactionError: () => props.conversation.reactionError
})

/** Beside another deleted one, both become one row: whoever was on this one stays there. */
async function deleteMessage(messageId) {
  await props.conversation.deleteMessage(messageId)
  focusWhenLost(elementIdOf(messageId))
}

/**
 * Which buttons a message has; what its menu holds is only drawn once it opens. Edited or not, the answer is
 * the same: `data-editing` hides the reply buttons, where a changed prop would redraw every message.
 */
function buttonsOf(message) {
  const allowed = props.conversation.allowedActions(message, false)

  return {
    canReact: allowed.canReact,
    canReply: allowed.canReply,
    hasMenu: messageMenuItems(message, allowed).length > 0
  }
}

/** By the `key` of messageActionItems(), so an action is wired once for the buttons, the menu and the sheet. */
const ACTIONS = {
  reply: handleReply,
  copy: copyText,
  edit: handleEdit,
  pin: (message) => props.conversation.togglePin(message),
  createTask: (message) => props.conversation.createTask(message),
  report: openReport,
  delete: confirmDelete
}

/**
 * The message takes the focus first: the menu and its entry are about to go, and the dialog some of these
 * open gives it back, as it closes, to what had it when it opened.
 */
function act(action, message) {
  giveFocusTo(message.id)
  ACTIONS[action](message)
}

function react(message, emojiKey) {
  props.conversation.toggleReaction(message.id, emojiKey)
  // Taking back the only one takes its button away.
  focusWhenLost(elementIdOf(message.id))
}

function handleReply(message) {
  props.conversation.startReply(message)
  emit('reply')
}

// A reply and an edit don't mix (#1377): the edit box takes over, and the reply goes.
function handleEdit(message) {
  props.conversation.cancelReply()
  startEdit(message)
}

function openReport(message) {
  reportedMessageId.value = message.id
  isReportVisible.value = true
}

/** The edit box takes the whole list, and the messages around it keep their own width. */
function widthOf(message) {
  if (editingId.value === message.id) return 'w-full'
  if (!actionsInSheet.value) return WIDTH_BESIDE_ACTIONS
  return isPollMessage(message) ? POLL_WIDTH : MESSAGE_WIDTH
}

/** The message a deleted one is shown with, by id: only those that are not the first of their row. */
const rowIdOfMessage = computed(
  () =>
    new Map(
      messageBlocks.value.flatMap(({ rows }) =>
        rows.flatMap(({ ids: [rowId, ...others] }) => others.map((id) => [id, rowId]))
      )
    )
)

function elementIdOf(messageId) {
  return `message-${rowIdOfMessage.value.get(messageId) ?? messageId}`
}

/** What is read of a message that takes the focus, after its author. An id not on the page is ignored. */
function descriptionIdsOf(message) {
  const elementId = elementIdOf(message.id)
  return `${elementId}-text ${elementId}-cards ${elementId}-time`
}

function giveFocusTo(messageId) {
  document.getElementById(elementIdOf(messageId))?.focus({ preventScroll: true })
}

// Deleted by its author under the reader's focus: it may have joined the row of the one before.
watch(messageBlocks, () => {
  const messageId = document.activeElement?.closest('[data-message]')?.dataset.message
  if (messageId) focusWhenLost(elementIdOf(messageId))
})

// Saved, given up, or its message gone: the box had the focus.
watch(editingId, (messageId, previousId) => {
  if (messageId === null) focusWhenLost(elementIdOf(previousId))
})

const {
  newBelowCount,
  scrollToLatest,
  loadAbove,
  loadBelow,
  holdForOverlay,
  highlightedMessageId,
  focusMessage
} = useConversationScroll({
  container: messagesContainer,
  content: messagesContent,
  messages: () => props.conversation.messages,
  isAtTail: () => props.conversation.isAtTail,
  isMine: props.conversation.isMine,
  onSeeingLatest: props.conversation.setSeeingLatest,
  onApproachingEnd: loadAhead,
  focusRequest: () => props.conversation.focusRequest,
  elementIdOf
})

watch(isMenuOrPickerOpen, holdForOverlay)

const { handleKeydown } = useMessageKeyboard(messagesContainer, useTemplateRef('endOfList'))

// The list reads out what it receives, which a page of the history is not. Set by hand: a binding would redraw every
// message held.
const { start: readOutSoon, stop: staySilent } = useTimeoutFn(
  () => messagesContainer.value?.removeAttribute('aria-live'),
  SILENCE_MS,
  { immediate: false }
)

/**
 * A reader on the button stays on the message that was at that end, which keeps its place on screen: what was
 * loaded is one arrow away, and the button is out of view, or gone.
 */
async function loadPast(edge, load, button) {
  const messageId = props.conversation.messages.at(edge).id
  staySilent()
  messagesContainer.value?.setAttribute('aria-live', 'off')
  try {
    await load()
  } finally {
    readOutSoon()
  }
  const hasLoaded = props.conversation.messages.at(edge)?.id !== messageId
  if (button && hasLoaded && [button, document.body].includes(document.activeElement)) {
    giveFocusTo(messageId)
  }
}

/** `button` is the one pressed, null when they load by themselves. */
function loadOlder(button = null) {
  if (props.conversation.isLoadingOlder) return
  loadPast(0, () => loadAbove(props.conversation.loadOlder), button)
}

function loadNewer(button = null) {
  if (props.conversation.isLoadingNewer) return
  loadPast(-1, () => loadBelow(props.conversation.loadNewer), button)
}

/**
 * Before the reader gets there. Not after a failure: the button is there to try again. Nor from the button itself,
 * which the Tab key only passes over.
 */
function loadAhead(end) {
  if (document.activeElement?.closest(`[data-load-past="${end}"]`)) return
  const { hasOlder, loadOlderError, hasNewer, loadNewerError } = props.conversation
  if (end === 'older' && hasOlder && !loadOlderError) loadOlder()
  if (end === 'newer' && hasNewer && !loadNewerError) loadNewer()
}

function focusNewestWhenLost() {
  return focusWhenLost(elementIdOf(props.conversation.messages.at(-1)?.id))
}

async function returnToLatest() {
  await props.conversation.returnToLatest()
  focusNewestWhenLost()
}

function showNewMessages() {
  scrollToLatest()
  focusNewestWhenLost()
}

onMounted(() => {
  // The conversation can open on a message it was asked to show, rather than on its newest one.
  if (props.conversation.focusRequest) {
    focusMessage(props.conversation.focusRequest.messageId)

    return
  }
  scrollToLatest()
})

// Sending is the one case where the reader is moved without being asked: they wrote it, so they mean
// to see it, even if they were up in the history a moment ago.
defineExpose({ scrollToLatest })
</script>
