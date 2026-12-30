import { useToast } from 'primevue/usetoast'
import { computed, reactive } from 'vue'
import bandSpaceChatApi from '../api/bandSpace/band-space-chat.js'
import { EVERYONE_MEMBER } from '../constants/chatMention.js'
import { i18n } from '../i18n/index.js'
import { useBandSpaceChatStore } from '../store/bandSpace/bandSpaceChat.js'
import { useUserSecurityStore } from '../store/user/security.js'
import {
  canCopyChatMessage,
  canDeleteChatMessage,
  canEditChatMessage,
  canReplyToChatMessage,
  canReportChatMessage
} from '../utils/chatMessageActions.js'
import { readReceiptLabel } from '../utils/chatReadReceipt.js'
import { bandChatAuthor } from '../utils/chatReply.js'
import { chatActionErrorMessage } from '../utils/chatSendError.js'
import { useChatPin } from './useChatPin.js'

/**
 * A band's chat, as MessageList shows it. Its direct conversation twin is useDirectConversation().
 *
 * @param {object} options
 * @param {string} options.bandSpaceId
 * @param {() => ReadonlyArray<object>} options.members the active roster: who `@` suggests, and whether the
 *   reader is an administrator. Not from the route: « Messages » shows a band with no space in its URL (#1244).
 * @param {() => boolean} options.isReadOnly the space is pending deletion: the server refuses every write
 */
export function useBandConversation({ bandSpaceId, members, isReadOnly }) {
  const chatStore = useBandSpaceChatStore()
  const securityStore = useUserSecurityStore()
  const chatPin = useChatPin(bandSpaceId)
  const toast = useToast()

  const isAdmin = computed(() =>
    members().some(
      (member) => member.user_id === securityStore.userProfile?.id && member.role === 'admin'
    )
  )

  function isMine(message) {
    return message.author_username === securityStore.user?.username
  }

  function authorOf(message) {
    return {
      ...bandChatAuthor(message),
      username: message.author_username,
      pictureUrl: message.author_profile_picture_url,
      // The presence answer lists the others only, so the reader is never marked.
      isOnline: chatStore.onlineUserIds.includes(message.author_id)
    }
  }

  function allowedActions(message, isEditing) {
    const canCopy = canCopyChatMessage(message)
    const canReport = canReportChatMessage(message, isMine(message))
    if (isReadOnly()) return { canCopy, canReport }

    return {
      canReact: !message.is_deleted,
      canCopy,
      canReply: canReplyToChatMessage(message, isEditing),
      canEdit: canEditChatMessage(message),
      canDelete: canDeleteChatMessage(message, isMine(message), isAdmin.value),
      canReport,
      canPin: !message.is_deleted,
      isPinPending: chatPin.isPending(message),
      canCreateTask: !message.is_deleted,
      isTaskPending: chatStore.pendingTaskMessageId === message.id
    }
  }

  // Under the last message only, whoever wrote it: « Vu par » repeated under fifty bubbles is noise, and
  // the question a band asks is always about the newest one (#977).
  const receipt = computed(() =>
    chatStore.isAtTail
      ? readReceiptLabel(chatStore.messages.at(-1) ?? null, securityStore.user?.username)
      : ''
  )

  /**
   * The message keeps its card whatever happens next: the store adds it from the answer, so the bubble
   * points at the task straight away and the card is the way to it (#979).
   */
  async function createTask(message) {
    try {
      const task = await chatStore.createTaskFromMessage(bandSpaceId, message.id)
      toast.add({
        severity: 'success',
        summary: i18n.global.t('band_space_chat.message_list.task_created'),
        // Names the card, because the card is the way back: it opens the task, where the assignee and
        // the date are set. A toast that only congratulates leaves the member hunting the board.
        detail: i18n.global.t('band_space_chat.message_list.task_created_detail', {
          title: task.title
        }),
        life: 6000
      })
    } catch (e) {
      console.error('Failed to create a task from the chat message:', e)
      toast.add({
        severity: 'error',
        summary: chatActionErrorMessage(
          e,
          i18n.global.t('band_space_chat.message_list.task_failed')
        ),
        life: 5000
      })
    }
  }

  return reactive({
    label: computed(() => i18n.global.t('band_space_chat.message_list.label')),
    messages: computed(() => chatStore.messages),
    isAtTail: computed(() => chatStore.isAtTail),
    focusRequest: computed(() => chatStore.focusRequest),
    hasOlder: computed(() => chatStore.hasOlderMessages),
    isLoadingOlder: computed(() => chatStore.isLoadingOlder),
    loadOlderError: computed(() => chatStore.loadOlderError),
    hasNewer: computed(() => chatStore.hasNewerMessages),
    isLoadingNewer: computed(() => chatStore.isLoadingNewer),
    loadNewerError: computed(() => chatStore.loadNewerError),
    reactionError: computed(() => chatStore.reactionError),
    receipt,
    showsAuthors: true,
    // `@tous` is offered in the edit box too, or a message that names everybody could not keep it.
    mentionableMembers: computed(() => [EVERYONE_MEMBER, ...members()]),
    reportTargetType: 'band_chat_message',

    isMine,
    authorOf,
    allowedActions,

    loadOlder: () => chatStore.loadOlderMessages(bandSpaceId),
    loadNewer: () => chatStore.loadNewerMessages(bandSpaceId),
    returnToLatest: () => chatStore.returnToLatest(bandSpaceId),
    jumpTo: (messageId) => chatStore.jumpToMessage(bandSpaceId, messageId),
    setSeeingLatest: chatStore.setSeeingLatest,
    startReply: chatStore.startReply,
    cancelReply: chatStore.cancelReply,
    editMessage: (messageId, content) => chatStore.editMessage(bandSpaceId, messageId, content),
    deleteMessage: (messageId) => chatStore.deleteMessage(bandSpaceId, messageId),
    toggleReaction: (messageId, emojiKey) =>
      chatStore.toggleReaction(bandSpaceId, messageId, emojiKey),
    togglePin: chatPin.togglePin,
    createTask,
    imageUrl: (fileId) => bandSpaceChatApi.imageUrl(bandSpaceId, fileId),
    imagePreviewUrl: (fileId) => bandSpaceChatApi.imagePreviewUrl(bandSpaceId, fileId),
    loadVoiceNote: (fileId) => bandSpaceChatApi.getVoiceNote(bandSpaceId, fileId)
  })
}
