import { computed, reactive } from 'vue'
import messageApi from '../api/message/message.js'
import { i18n } from '../i18n/index.js'
import { useMessageStore } from '../store/message/message.js'
import { useUserSecurityStore } from '../store/user/security.js'
import {
  canCopyChatMessage,
  canDeleteChatMessage,
  canEditChatMessage,
  canReplyToChatMessage,
  canReportChatMessage
} from '../utils/chatMessageActions.js'
import { conversationAuthor } from '../utils/chatReply.js'

/**
 * The open direct conversation, as MessageList shows it. Its band chat twin is useBandConversation().
 *
 * @param {object} options
 * @param {() => boolean} options.isRecipientDeleted their account is closed: nowhere to send a reply
 */
export function useDirectConversation({ isRecipientDeleted }) {
  const messageStore = useMessageStore()
  const securityStore = useUserSecurityStore()

  function isMine(message) {
    return message.author?.username === securityStore.user?.username
  }

  function allowedActions(message, isEditing) {
    return {
      canReact: !message.is_deleted,
      canCopy: canCopyChatMessage(message),
      canReply: !isRecipientDeleted() && canReplyToChatMessage(message, isEditing),
      canEdit: canEditChatMessage(message),
      canDelete: canDeleteChatMessage(message, isMine(message), false),
      canReport: canReportChatMessage(message, isMine(message))
    }
  }

  // Under your newest message only, once the other person has seen it (#1243). Once they reply, their
  // answer says it better. A window up the history (#1380) does not hold the newest message.
  const receipt = computed(() => {
    const newest = messageStore.messages.at(-1)
    const isSeen = messageStore.isAtTail && !!newest && isMine(newest) && newest.is_seen === true
    return isSeen ? i18n.global.t('message.thread.seen') : ''
  })

  return reactive({
    label: computed(() => i18n.global.t('message.thread.label')),
    messages: computed(() => messageStore.messages),
    isAtTail: computed(() => messageStore.isAtTail),
    focusRequest: computed(() => messageStore.focusRequest),
    hasOlder: computed(() => messageStore.hasOlderMessages),
    isLoadingOlder: computed(() => messageStore.isLoadingOlderMessages),
    loadOlderError: computed(() => messageStore.loadOlderError),
    hasNewer: computed(() => messageStore.hasNewerMessages),
    isLoadingNewer: computed(() => messageStore.isLoadingNewerMessages),
    loadNewerError: computed(() => messageStore.loadNewerError),
    reactionError: computed(() => messageStore.reactionError),
    receipt,
    // The header names the only other person there is.
    showsAuthors: false,
    mentionableMembers: [],
    reportTargetType: 'message',

    isMine,
    authorOf: conversationAuthor,
    allowedActions,

    loadOlder: messageStore.loadOlderMessages,
    loadNewer: messageStore.loadNewerMessages,
    returnToLatest: messageStore.returnToLatest,
    jumpTo: messageStore.jumpToMessage,
    setSeeingLatest: messageStore.setSeeingLatest,
    startReply: messageStore.startReply,
    cancelReply: messageStore.cancelReply,
    editMessage: messageStore.editMessage,
    deleteMessage: messageStore.deleteMessage,
    toggleReaction: messageStore.toggleReaction,
    imageUrl: (fileId) => messageApi.imageUrl(messageStore.currentThreadId, fileId),
    imagePreviewUrl: (fileId) => messageApi.imagePreviewUrl(messageStore.currentThreadId, fileId),
    loadVoiceNote: (fileId) => messageApi.getVoiceNote(messageStore.currentThreadId, fileId)
  })
}
