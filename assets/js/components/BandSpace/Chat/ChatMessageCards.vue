<template>
  <ChatPollCard
    v-if="message.poll"
    :message="message"
    :band-space-id="bandSpaceId"
    @open-reply="conversation.jumpTo(message.reply_to.id)"
  />
  <ChatPollResultCard
    v-if="pollResultOf(message)"
    :message="message"
    :is-task-pending="chatStore.pendingTaskMessageId === message.id"
    :read-only="readOnly"
    @open-reply="conversation.jumpTo(message.reply_to.id)"
    @create-task="conversation.createTask(message)"
    @propose-dates="emit('propose-dates', message.poll_result)"
  />
  <ChatMessageAttachments
    v-if="message.attachments?.length"
    :attachments="message.attachments"
    :band-space-id="bandSpaceId"
    :align-end="conversation.isMine(message)"
    @answered="chatStore.applyAgendaAnswer"
  />
</template>

<script setup>
import { useBandSpaceChatStore } from '../../../store/bandSpace/bandSpaceChat.js'
import { pollResultOf } from '../../../utils/chatPoll.js'
import ChatMessageAttachments from './ChatMessageAttachments.vue'
import ChatPollCard from './ChatPollCard.vue'
import ChatPollResultCard from './ChatPollResultCard.vue'

/** What only a band's message carries under its bubble: a poll, its result, the linked items. */
defineProps({
  message: { type: Object, required: true },
  bandSpaceId: { type: String, required: true },
  /** From useBandConversation(). */
  conversation: { type: Object, required: true },
  /** The space is pending deletion: the server refuses every write. */
  readOnly: { type: Boolean, default: false }
})

/** The result of a poll asks for a date (#1646), given as the message's `poll_result`. */
const emit = defineEmits(['propose-dates'])

const chatStore = useBandSpaceChatStore()
</script>
