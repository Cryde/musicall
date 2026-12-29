<template>
  <!-- `relative` keeps the visually hidden texts inside: out of it, a jump also scrolls the panel around
       and slides the bars above the list out of view. -->
  <div
    ref="messagesContainer"
    class="@container relative flex-1 overflow-y-auto p-4"
    role="log"
    :aria-label="t('band_space_chat.message_list.label')"
  >
    <div ref="messagesContent" class="space-y-4">
    <div v-if="chatStore.hasOlderMessages" class="flex justify-center">
      <Button
        :label="t('band_space_chat.message_list.load_older')"
        severity="secondary"
        outlined
        size="small"
        :loading="chatStore.isLoadingOlder"
        @click="handleLoadOlder"
      />
    </div>

    <Message v-if="chatStore.loadOlderError" severity="error" :closable="false">
      {{ chatStore.loadOlderError }}
    </Message>

    <!-- One block per burst (#1031): the avatar, the name and the time belong to the block, and only
         the bubbles repeat inside it. -->
    <template v-for="(block, blockIndex) in messageBlocks" :key="block.messages[0]['@id']">
      <!-- Dated only when the conversation resumes after a silence, so a busy exchange is marked
           once at its start rather than every time the speaker changes. -->
      <p
        v-if="needsTimeSeparator(messageBlocks[blockIndex - 1], block)"
        class="mb-2 text-center text-xs text-surface-500 dark:text-surface-400"
      >
        <time :datetime="block.messages[0].creation_datetime">
          {{ absoluteDate(block.messages[0].creation_datetime) }}
        </time>
      </p>

      <!-- Your own side says it is you: no picture, and your name for a screen reader only. -->
      <div class="flex gap-3" :class="{ 'justify-end': isMine(block.messages[0]) }">
      <ChatPresenceAvatar
        v-if="!isMine(block.messages[0])"
        :username="block.messages[0].author_username"
        :display-name="block.messages[0].author_display_name"
        :picture-url="block.messages[0].author_profile_picture_url"
        :online="isOnline(block.messages[0])"
        class="mt-1"
      />

      <div
        class="min-w-0"
        :class="[
          isEdited(block) ? 'w-full' : widthOf(block.messages),
          { 'text-right': isMine(block.messages[0]) }
        ]"
      >
        <span v-if="isMine(block.messages[0])" class="sr-only">{{ block.messages[0].author_display_name }}</span>
        <div v-else class="mb-1 truncate text-xs font-semibold text-surface-700 dark:text-surface-200">
          <UserName
            :username="block.messages[0].author_username"
            :display-name="block.messages[0].author_display_name"
            variant="tooltip"
          />
          <span v-if="isOnline(block.messages[0])" class="sr-only">{{ t('band_space_chat.message_list.online') }}</span>
        </div>

        <div class="space-y-1">
          <div
            v-for="(message, index) in block.messages"
            :id="`chat-message-${message.id}`"
            :key="message['@id']"
            class="group/message rounded-2xl transition-shadow duration-300"
            :class="[
              isEdited(block) && message.id !== editingId ? ['ml-auto', widthOf([message])] : '',
              { 'ring-2 ring-primary-500': highlightedMessageId === message.id }
            ]"
          >
            <ChatMessageBubble
              :message="message"
              :is-mine="isMine(message)"
              :corner-classes="bubbleCornerClasses(index, block.messages.length, isMine(message))"
              :is-editing="editingId === message.id"
              :image-src="message.image ? bandSpaceChatApi.imageUrl(bandSpaceId, message.image.file_id) : null"
              :load-voice-note="loadVoiceNote"
              reactable
              :can-reply="canReply(message)"
              :can-pin="!readOnly"
              :is-pin-pending="chatPin.isPending(message)"
              :pin-label="chatPin.actionLabel(message)"
              :can-create-task="!readOnly"
              :is-task-pending="chatStore.pendingTaskMessageId === message.id"
              can-report
              :can-edit="!readOnly && canEdit(message)"
              :can-delete="canDelete(message)"
              :actions-in-sheet="actionsInSheet"
              @open-actions="openActions(message)"
              @reply="handleReply(message)"
              @open-reply="chatStore.jumpToMessage(bandSpaceId, message.reply_to.id)"
              @pin="chatPin.togglePin(message)"
              @create-task="handleCreateTask(message)"
              @report="openReport(message)"
              @edit="handleEdit(message)"
              @delete="confirmDelete(message)"
              @react="(emojiKey) => chatStore.toggleReaction(bandSpaceId, message.id, emojiKey)"
              @picker-toggled="holdForPicker"
            >
              <ChatMessageEditBox
                v-model="editContent"
                :members="suggestionSource"
                :is-saving="isSaving"
                :error="saveError"
                :can-save="hasEditChanges"
                @save="saveEdit"
                @cancel="cancelEdit"
              />
              <template #attachments>
                <ChatPollCard
                  v-if="message.poll"
                  :message="message"
                  :band-space-id="bandSpaceId"
                  @open-reply="chatStore.jumpToMessage(bandSpaceId, message.reply_to.id)"
                />
                <ChatPollResultCard
                  v-if="pollResultOf(message)"
                  :message="message"
                  :is-task-pending="chatStore.pendingTaskMessageId === message.id"
                  :read-only="readOnly"
                  @open-reply="chatStore.jumpToMessage(bandSpaceId, message.reply_to.id)"
                  @create-task="handleCreateTask(message)"
                  @propose-dates="emit('propose-dates', message.poll_result)"
                />
                <ChatMessageAttachments
                  v-if="message.attachments?.length"
                  :attachments="message.attachments"
                  :band-space-id="bandSpaceId"
                  :align-end="isMine(message)"
                  @answered="chatStore.applyAgendaAnswer"
                />
              </template>
            </ChatMessageBubble>
          </div>
        </div>
      </div>
    </div>
    </template>

    <!-- Under the last message only, whoever wrote it: « Vu par » repeated under fifty bubbles is
         noise, and the question a band asks is always about the newest one (#977). -->
    <p
      v-if="readReceipt && chatStore.isAtTail"
      class="-mt-2 text-xs text-surface-500 dark:text-surface-400"
      :class="lastMessageIsMine ? 'text-right' : 'ml-10'"
    >
      {{ readReceipt }}
    </p>

    <!-- Reading a window up the history (#1039): the conversation goes on below it, and the way back
         to the present stays in reach however far the member has scrolled. -->
    <template v-if="chatStore.hasNewerMessages">
      <Message v-if="chatStore.loadNewerError" severity="error" :closable="false">
        {{ chatStore.loadNewerError }}
      </Message>
      <div class="flex justify-center">
        <Button
          :label="t('band_space_chat.message_list.load_newer')"
          severity="secondary"
          outlined
          size="small"
          :loading="chatStore.isLoadingNewer"
          @click="handleLoadNewer"
        />
      </div>
      <div class="sticky bottom-0 flex justify-center pb-1">
        <Button
          :label="t('band_space_chat.message_list.back_to_latest')"
          icon="pi pi-arrow-down"
          size="small"
          rounded
          class="shadow-md"
          @click="chatStore.returnToLatest(bandSpaceId)"
        />
      </div>
    </template>

    <ChatNewMessagesButton :count="newBelowCount" @show="scrollToLatest" />

    <ReportDialog v-model:visible="isReportVisible" target-type="band_chat_message" :target-id="reportedMessageId" />

    <MessageActionsSheet
      v-model:visible="isActionsOpen"
      :message="actionsMessage"
      :can-reply="canReply(actionsMessage)"
      :can-edit="actionsMessage ? !readOnly && canEdit(actionsMessage) : false"
      :can-delete="actionsMessage ? canDelete(actionsMessage) : false"
      :can-report="actionsMessage ? !isMine(actionsMessage) && !actionsMessage.is_deleted : false"
      :can-pin="actionsMessage ? !readOnly && !actionsMessage.is_deleted : false"
      :is-pin-pending="actionsMessage ? chatPin.isPending(actionsMessage) : false"
      :can-create-task="actionsMessage ? !readOnly && !actionsMessage.is_deleted : false"
      :is-task-pending="actionsMessage ? chatStore.pendingTaskMessageId === actionsMessage.id : false"
      @react="(emojiKey) => chatStore.toggleReaction(bandSpaceId, actionsMessage.id, emojiKey)"
      @reply="handleReply(actionsMessage)"
      @edit="handleEdit(actionsMessage)"
      @pin="chatPin.togglePin(actionsMessage)"
      @create-task="handleCreateTask(actionsMessage)"
      @report="openReport(actionsMessage)"
      @delete="confirmDelete(actionsMessage)"
    />
    </div>
  </div>
</template>

<script setup>
import Button from 'primevue/button'
import Message from 'primevue/message'
import { useToast } from 'primevue/usetoast'
import { computed, onMounted, ref, useTemplateRef } from 'vue'
import { useI18n } from 'vue-i18n'
import bandSpaceChatApi from '../../../api/bandSpace/band-space-chat.js'
import { useChatMessageActions } from '../../../composables/useChatMessageActions.js'
import { useChatPin } from '../../../composables/useChatPin.js'
import { useConversationScroll } from '../../../composables/useConversationScroll.js'
import { useMessageActionsSheet } from '../../../composables/useMessageActionsSheet.js'
import { EVERYONE_MEMBER } from '../../../constants/chatMention.js'
import { MESSAGE_WIDTH, POLL_WIDTH } from '../../../constants/conversationLayout.js'
import absoluteDate from '../../../helper/date/absolute-date.js'
import { useBandSpaceChatStore } from '../../../store/bandSpace/bandSpaceChat.js'
import { useUserSecurityStore } from '../../../store/user/security.js'
import { canDeleteChatMessage, canReplyToChatMessage } from '../../../utils/chatMessageActions.js'
import { isPollMessage, pollResultOf } from '../../../utils/chatPoll.js'
import { readReceiptLabel } from '../../../utils/chatReadReceipt.js'
import { chatActionErrorMessage } from '../../../utils/chatSendError.js'
import { bubbleCornerClasses } from '../../../utils/messageBubbleCorners.js'
import { groupMessages, needsTimeSeparator } from '../../../utils/messageGrouping.js'
import MessageActionsSheet from '../../Message/MessageActionsSheet.vue'
import ReportDialog from '../../Report/ReportDialog.vue'
import UserName from '../../User/UserName.vue'
import ChatMessageAttachments from './ChatMessageAttachments.vue'
import ChatMessageBubble from './ChatMessageBubble.vue'
import ChatMessageEditBox from './ChatMessageEditBox.vue'
import ChatNewMessagesButton from './ChatNewMessagesButton.vue'
import ChatPollCard from './ChatPollCard.vue'
import ChatPollResultCard from './ChatPollResultCard.vue'
import ChatPresenceAvatar from './ChatPresenceAvatar.vue'

const props = defineProps({
  bandSpaceId: { type: String, required: true },
  /**
   * The active roster, supplied by the view that holds it: the `@` dropdown of an open edit box filters
   * it, and the viewer's own row says whether they may delete other people's messages.
   */
  members: { type: Array, default: () => [] },
  /** The space is pending deletion: the server refuses every write, so no menu offers one. */
  readOnly: { type: Boolean, default: false }
})

/**
 * `reply`: a message was picked to answer, so the panel can put the member in the composer.
 * `propose-dates`: the result of a poll asks for a date (#1646), given as the message's `poll_result`.
 */
const emit = defineEmits(['reply', 'propose-dates'])

const { t } = useI18n()
const chatStore = useBandSpaceChatStore()
const chatPin = useChatPin(props.bandSpaceId)
const userSecurityStore = useUserSecurityStore()
const toast = useToast()
// From the roster rather than the route: « Messages » shows this list with no space in its URL, and
// the space list holding the role is only loaded by the band layout (#1244).
const isAdmin = computed(() =>
  props.members.some(
    (member) => member.user_id === userSecurityStore.userProfile?.id && member.role === 'admin'
  )
)
const messagesContainer = useTemplateRef('messagesContainer')
const messagesContent = useTemplateRef('messagesContent')
const isReportVisible = ref(false)
const reportedMessageId = ref(null)

const messageBlocks = computed(() =>
  groupMessages(chatStore.messages, (message) => message.author_id)
)

/** `@tous` is offered here too, or reopening a message that names everybody could not keep it. */
const suggestionSource = computed(() => [EVERYONE_MEMBER, ...props.members])

function isMine(message) {
  return message.author_username === userSecurityStore.user?.username
}

function widthOf(messages) {
  return messages.some(isPollMessage) ? POLL_WIDTH : MESSAGE_WIDTH
}

/** Its box then takes the whole list, and the reader's messages around it keep their own width. */
function isEdited(block) {
  return block.messages.some((message) => message.id === editingId.value)
}

// The presence answer lists the others only, so my own avatar is never marked.
function isOnline(message) {
  return chatStore.onlineUserIds.includes(message.author_id)
}

// Held oldest first, so the last message of the list is the newest one of the conversation.
const lastMessage = computed(() => chatStore.messages.at(-1) ?? null)
const readReceipt = computed(() =>
  readReceiptLabel(lastMessage.value, userSecurityStore.user?.username)
)
const lastMessageIsMine = computed(() => lastMessage.value !== null && isMine(lastMessage.value))

const {
  editingId,
  editContent,
  isSaving,
  saveError,
  hasEditChanges,
  canEdit,
  startEdit,
  cancelEdit,
  saveEdit,
  confirmDelete
} = useChatMessageActions({
  messages: () => chatStore.messages,
  edit: (messageId, content) => chatStore.editMessage(props.bandSpaceId, messageId, content),
  remove: (messageId) => chatStore.deleteMessage(props.bandSpaceId, messageId),
  reactionError: () => chatStore.reactionError
})

function canReply(message) {
  return !props.readOnly && canReplyToChatMessage(message, editingId.value !== null)
}

function handleReply(message) {
  chatStore.startReply(message)
  emit('reply')
}

// A reply and an edit don't mix (#1377): the edit box takes over, and the reply goes.
function handleEdit(message) {
  chatStore.cancelReply()
  startEdit(message)
}

function loadVoiceNote(fileId) {
  return bandSpaceChatApi.getVoiceNote(props.bandSpaceId, fileId)
}

function openReport(message) {
  reportedMessageId.value = message.id
  isReportVisible.value = true
}

function canDelete(message) {
  return !props.readOnly && canDeleteChatMessage(message, isMine(message), isAdmin.value)
}

const { actionsInSheet, isActionsOpen, actionsMessage, openActions } = useMessageActionsSheet(
  () => chatStore.messages
)

/**
 * The message keeps its card whatever happens next: the store adds it from the answer, so the bubble
 * points at the task straight away and the card is the way to it (#979).
 */
async function handleCreateTask(message) {
  try {
    const task = await chatStore.createTaskFromMessage(props.bandSpaceId, message.id)
    toast.add({
      severity: 'success',
      summary: t('band_space_chat.message_list.task_created'),
      // Names the card, because the card is the way back: it opens the task, where the assignee and
      // the date are set. A toast that only congratulates leaves the member hunting the board.
      detail: t('band_space_chat.message_list.task_created_detail', { title: task.title }),
      life: 6000
    })
  } catch (e) {
    console.error('Failed to create a task from the chat message:', e)
    toast.add({
      severity: 'error',
      summary: chatActionErrorMessage(e, t('band_space_chat.message_list.task_failed')),
      life: 5000
    })
  }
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
  messages: () => chatStore.messages,
  isAtTail: () => chatStore.isAtTail,
  isMine,
  onSeeingLatest: chatStore.setSeeingLatest,
  focusRequest: () => chatStore.focusRequest,
  elementIdOf: (messageId) => `chat-message-${messageId}`
})

const handleLoadOlder = () => loadAbove(() => chatStore.loadOlderMessages(props.bandSpaceId))
const handleLoadNewer = () => loadBelow(() => chatStore.loadNewerMessages(props.bandSpaceId))

onMounted(() => {
  // A jump that replaced an empty pane mounts this list with its request already made.
  if (chatStore.focusRequest) {
    focusMessage(chatStore.focusRequest.messageId)

    return
  }
  scrollToLatest()
})

// Sending is the one case where the reader is moved without being asked: they wrote it, so they mean
// to see it, even if they were up in the history a moment ago.
defineExpose({ scrollToLatest })
</script>
