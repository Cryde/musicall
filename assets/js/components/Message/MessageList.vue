<template>
  <!-- `relative` keeps the visually hidden texts inside: out of it, a jump also scrolls the panel around
       and slides the bars above the list out of view. -->
  <div
    ref="messagesContainer"
    class="@container relative flex-1 overflow-y-auto p-4"
    role="log"
    :aria-label="conversation.label"
  >
    <div ref="messagesContent" class="space-y-4">
      <div v-if="conversation.hasOlder" class="flex justify-center">
        <Button
          :label="t('message.list.load_older')"
          severity="secondary"
          outlined
          size="small"
          :loading="conversation.isLoadingOlder"
          @click="loadAbove(conversation.loadOlder)"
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
            {{ absoluteDate(block.messages[0].creation_datetime) }}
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
                class="truncate text-xs font-semibold text-surface-700 dark:text-surface-200"
                :class="MESSAGE_WIDTH"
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
              v-for="(message, index) in block.messages"
              :id="elementIdOf(message.id)"
              :key="message['@id']"
              class="group/message flex flex-col rounded-2xl transition-shadow duration-300"
              :class="[
                widthOf(message),
                { 'ring-2 ring-primary-500': highlightedMessageId === message.id }
              ]"
            >
              <slot name="above" :message="message" />
              <ChatMessageBubble
                :message="message"
                :is-mine="block.isMine"
                :corner-classes="bubbleCornerClasses(index, block.messages.length, block.isMine)"
                :is-editing="editingId === message.id"
                :image-src="message.image ? conversation.imageUrl(message.image.file_id) : null"
                :load-voice-note="conversation.loadVoiceNote"
                :actions-in-sheet="actionsInSheet"
                v-bind="allowedActions(message)"
                v-on="actionListeners(message)"
                @open-actions="openActions(message)"
                @open-reply="conversation.jumpTo(message.reply_to.id)"
                @picker-toggled="holdForPicker"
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
          </div>
        </div>
      </template>

      <p
        v-if="conversation.receipt"
        class="-mt-2 text-xs text-surface-500 dark:text-surface-400"
        :class="messageBlocks.at(-1).isMine ? 'text-right' : 'ml-10'"
      >
        {{ conversation.receipt }}
      </p>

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
            :loading="conversation.isLoadingNewer"
            @click="loadBelow(conversation.loadNewer)"
          />
        </div>
        <div class="sticky bottom-0 flex justify-center pb-1">
          <Button
            :label="t('message.list.back_to_latest')"
            icon="pi pi-arrow-down"
            size="small"
            rounded
            class="shadow-md"
            @click="conversation.returnToLatest()"
          />
        </div>
      </template>

      <ChatNewMessagesButton :count="newBelowCount" @show="scrollToLatest" />
    </div>

    <ReportDialog
      v-model:visible="isReportVisible"
      :target-type="conversation.reportTargetType"
      :target-id="reportedMessageId"
    />

    <MessageActionsSheet
      v-model:visible="isActionsOpen"
      :message="actionsMessage"
      v-bind="actionsMessage ? allowedActions(actionsMessage) : {}"
      v-on="actionListeners(actionsMessage)"
    />
  </div>
</template>

<script setup>
import Button from 'primevue/button'
import Message from 'primevue/message'
import { computed, onMounted, ref, useTemplateRef } from 'vue'
import { useI18n } from 'vue-i18n'
import { useChatMessageActions } from '../../composables/useChatMessageActions.js'
import { useConversationScroll } from '../../composables/useConversationScroll.js'
import { useMessageActionsSheet } from '../../composables/useMessageActionsSheet.js'
import { MESSAGE_WIDTH, POLL_WIDTH } from '../../constants/conversationLayout.js'
import absoluteDate from '../../helper/date/absolute-date.js'
import { isPollMessage } from '../../utils/chatPoll.js'
import { bubbleCornerClasses } from '../../utils/messageBubbleCorners.js'
import { groupMessages, needsTimeSeparator } from '../../utils/messageGrouping.js'
import ChatMessageBubble from '../BandSpace/Chat/ChatMessageBubble.vue'
import ChatMessageEditBox from '../BandSpace/Chat/ChatMessageEditBox.vue'
import ChatNewMessagesButton from '../BandSpace/Chat/ChatNewMessagesButton.vue'
import ChatPresenceAvatar from '../BandSpace/Chat/ChatPresenceAvatar.vue'
import ReportDialog from '../Report/ReportDialog.vue'
import UserName from '../User/UserName.vue'
import MessageActionsSheet from './MessageActionsSheet.vue'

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

const { t } = useI18n()
const messagesContainer = useTemplateRef('messagesContainer')
const messagesContent = useTemplateRef('messagesContent')
const isReportVisible = ref(false)
const reportedMessageId = ref(null)

const messageBlocks = computed(() =>
  groupMessages(
    props.conversation.messages,
    (message) => props.conversation.authorOf(message).id
  ).map((block) => ({
    ...block,
    author: props.conversation.authorOf(block.messages[0]),
    isMine: props.conversation.isMine(block.messages[0])
  }))
)

const { actionsInSheet, isActionsOpen, actionsMessage, openActions } = useMessageActionsSheet(
  () => props.conversation.messages
)

const {
  editingId,
  editContent,
  isSaving,
  saveError,
  hasEditChanges,
  startEdit,
  cancelEdit,
  saveEdit,
  confirmDelete
} = useChatMessageActions({
  messages: () => props.conversation.messages,
  edit: props.conversation.editMessage,
  remove: props.conversation.deleteMessage,
  reactionError: () => props.conversation.reactionError
})

function allowedActions(message) {
  return props.conversation.allowedActions(message, editingId.value !== null)
}

/** What the bubble and the actions sheet both ask for, so an action is wired once. */
function actionListeners(message) {
  return {
    reply: () => handleReply(message),
    edit: () => handleEdit(message),
    delete: () => confirmDelete(message),
    react: (emojiKey) => props.conversation.toggleReaction(message.id, emojiKey),
    report: () => openReport(message),
    pin: () => props.conversation.togglePin(message),
    'create-task': () => props.conversation.createTask(message)
  }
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
  return isPollMessage(message) ? POLL_WIDTH : MESSAGE_WIDTH
}

function elementIdOf(messageId) {
  return `message-${messageId}`
}

const {
  newBelowCount,
  scrollToLatest,
  loadAbove,
  loadBelow,
  holdForPicker,
  highlightedMessageId,
  focusMessage
} = useConversationScroll({
  container: messagesContainer,
  content: messagesContent,
  messages: () => props.conversation.messages,
  isAtTail: () => props.conversation.isAtTail,
  isMine: props.conversation.isMine,
  onSeeingLatest: props.conversation.setSeeingLatest,
  focusRequest: () => props.conversation.focusRequest,
  elementIdOf
})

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
