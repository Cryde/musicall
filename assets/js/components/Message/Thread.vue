<template>
  <div v-if="messageStore.currentThreadId" class="h-full flex flex-col">
    <!-- A channel is the band chat itself (#1244): reactions, media, « Vu par », typing, all of it,
         read and written exactly as on the Band Space tab. Its name leads there, the way the name of a
         direct conversation leads to the other person's profile. -->
    <BandChatPanel
      v-if="isCurrentChannel"
      ref="bandPanel"
      :key="currentThread.thread.band_space_id"
      :band-space-id="currentThread.thread.band_space_id"
      :band-name="title"
      :back-label="t('message.thread.back')"
      class="flex-1"
      @back="emit('back')"
    />

    <template v-else>
      <ConversationHeader
        ref="header"
        :name="title"
        :participant="otherParticipant"
        :is-online="isOtherOnline"
        :back-label="t('message.thread.back')"
        @back="emit('back')"
      >
        <template v-if="otherParticipant?.username && !isRecipientDeleted" #name>
          <UserName
            :username="otherParticipant.username"
            :display-name="title"
            :to="{ name: 'app_user_public_profile', params: { username: otherParticipant.username } }"
            class="touch-target transition-colors hover:text-primary"
          />
        </template>
        <!-- The profile, reporting and blocking, behind one « ⋮ »: a sheet on a phone, a menu elsewhere. -->
        <template v-if="otherParticipant?.id && !isRecipientDeleted" #end>
          <!-- Beside the name, where a band shows who is there: under it, the name would move as they come and go. -->
          <span
            v-if="isOtherOnline"
            class="shrink-0 text-xs text-emerald-700 max-[22.5rem]:sr-only dark:text-emerald-400"
          >
            {{ t('message.thread.online') }}
          </span>
          <ConversationActions :participant="otherParticipant" :name="title" @blocked="handleBlocked" />
        </template>
      </ConversationHeader>

      <ConversationJumpError
        v-if="messageStore.jumpError"
        :message="messageStore.jumpError"
        @dismiss="messageStore.dismissJumpError()"
      />

      <LoadError
        v-if="messageStore.loadError"
        :message="messageStore.loadError"
        @retry="retry"
      />

      <div v-else-if="messageStore.isLoadingMessages" class="flex flex-1 items-center justify-center p-8">
        <ProgressSpinner style="width: 2.5rem; height: 2.5rem" />
      </div>

      <MessageList v-else ref="messageList" :conversation="conversation" @reply="composer?.focus()">
        <template #above="{ message }">
          <ContactOrigin
            v-if="message.contact_origin"
            :origin="message.contact_origin"
            class="mt-2 mb-1"
            :class="conversation.isMine(message) ? 'self-end' : 'self-start'"
          />
        </template>
      </MessageList>

      <ChatStatusLine :names="typistNames" />
      <!-- One hint at a time: before they reply, the one under the text box says more. -->
      <LongPressHint v-if="canWrite && hasMessages && canSendMedia" />

      <p
        v-if="isRecipientDeleted"
        class="m-0 border-t border-surface-200 p-4 text-center text-sm text-surface-500 dark:border-surface-700 dark:text-surface-400"
      >
        {{ t('message.thread.recipient_deleted') }}
      </p>
      <!-- The band chat's composer with nobody to mention: Enter sends, and the server's own sentence
           shows when it refuses, a block from either side included. Gone while the messages could not be
           loaded. -->
      <ChatComposer
        v-else-if="canWrite"
        :draft-key="directConversationKey(threadId)"
        ref="composer"
        :mentions="false"
        :media="canSendMedia"
        :send-message="sendToThread"
        :is-sending="messageStore.isAddingMessage"
        @sent="messageList?.scrollToLatest()"
        @typing="messageStore.notifyTyping()"
        @keydown.esc="messageStore.cancelReply()"
      >
        <ChatReplyBanner
          v-if="messageStore.replyTarget"
          :quote="messageStore.replyTarget"
          @cancel="cancelReply"
        />
      </ChatComposer>
      <p
        v-if="canWrite && hasMessages && !canSendMedia"
        class="m-0 -mt-2 px-4 pb-3 text-xs text-surface-600 dark:text-surface-300"
      >
        {{ t('message.thread.media_after_reply') }}
      </p>
    </template>
  </div>

  <div v-else-if="isOpening" class="flex h-full flex-col">
    <ConversationHeader class="md:hidden" :back-label="t('message.thread.back')" @back="emit('back')" />
    <div class="flex flex-1 items-center justify-center p-8">
      <ProgressSpinner style="width: 2.5rem; height: 2.5rem" />
    </div>
  </div>

  <div v-else class="hidden md:flex h-full items-center justify-center text-surface-500 dark:text-surface-400 p-4 text-center">
    <div>
      <i class="pi pi-comments text-4xl mb-4 block" />
      <p>{{ t('message.thread.none_selected') }}</p>
    </div>
  </div>
</template>

<script setup>
import { trackUmamiEvent } from '@jaseeey/vue-umami-plugin'
import ProgressSpinner from 'primevue/progressspinner'
import { computed, useTemplateRef } from 'vue'
import { useI18n } from 'vue-i18n'
import { handleApiError } from '../../api/utils/handleApiError.js'
import BandChatPanel from '../../components/BandSpace/Chat/BandChatPanel.vue'
import ChatComposer from '../../components/BandSpace/Chat/ChatComposer.vue'
import ChatReplyBanner from '../../components/BandSpace/Chat/ChatReplyBanner.vue'
import ChatStatusLine from '../../components/BandSpace/Chat/ChatStatusLine.vue'
import { useChatPresence } from '../../composables/useChatPresence.js'
import { useDirectConversation } from '../../composables/useDirectConversation.js'
import { useEnterConversation } from '../../composables/useEnterConversation.js'
import { useMessageStore } from '../../store/message/message.js'
import { useNotificationStore } from '../../store/notification/notification.js'
import { conversationTitle, isChannel } from '../../utils/conversationIdentity.js'
import { directConversationKey } from '../../utils/unsentDrafts.js'
import LoadError from '../Global/LoadError.vue'
import UserName from '../User/UserName.vue'
import ContactOrigin from './ContactOrigin.vue'
import ConversationActions from './ConversationActions.vue'
import ConversationHeader from './ConversationHeader.vue'
import ConversationJumpError from './ConversationJumpError.vue'
import LongPressHint from './LongPressHint.vue'
import MessageList from './MessageList.vue'

/** The open conversation. Its page keys this on it, so nothing here follows the reader into the next one. */
defineProps({
  /** The page does not know yet which conversation it opens, if any. */
  isOpening: { type: Boolean, default: false }
})

const emit = defineEmits(['back'])

const { t } = useI18n()
const messageStore = useMessageStore()
const notificationStore = useNotificationStore()
const messageList = useTemplateRef('messageList')
const composer = useTemplateRef('composer')
const header = useTemplateRef('header')
const bandPanel = useTemplateRef('bandPanel')

// Read once, as the page keys this on it: a note that finishes sending goes where it was recorded.
const threadId = messageStore.currentThreadId

const currentThread = computed(() => messageStore.currentThread)
const isCurrentChannel = computed(() => isChannel(currentThread.value))

const otherParticipant = computed(() => {
  if (!currentThread.value) return null
  return messageStore.getOtherParticipant(currentThread.value)
})

// Shared with the list rather than computed here, which is how the two stopped disagreeing on a
// thread with no participant: this read it as « Conversation » and the list as « Utilisateur
// inconnu » (#994).
const title = computed(() => conversationTitle(currentThread.value, otherParticipant.value))

const isRecipientDeleted = computed(() => !!otherParticipant.value?.deletion_datetime)

const canWrite = computed(() => !isRecipientDeleted.value && !messageStore.loadError)
const hasMessages = computed(
  () => !messageStore.isLoadingMessages && messageStore.messages.length > 0
)

const conversation = useDirectConversation({ isRecipientDeleted: () => isRecipientDeleted.value })

// « En ligne » (#1246) for a direct conversation only: a channel is BandChatPanel's, which beats for
// its band, and a deleted account has nobody to be present with. Not until the inbox has loaded the
// thread, or a channel opened from a link would be beaten here as if it were direct.
useChatPresence({
  target: () =>
    currentThread.value && !isCurrentChannel.value && !isRecipientDeleted.value
      ? messageStore.currentThreadId
      : null,
  beat: (threadId) => messageStore.beatPresence(threadId),
  leave: (threadId) => messageStore.leavePresence(threadId)
})

const isOtherOnline = computed(() =>
  messageStore.onlineUserIds.includes(otherParticipant.value?.id)
)

// Images and voice notes once the other person has written here (#1247). The inbox says so, and a reply
// arriving while the conversation is open says so before the inbox has reloaded.
const canSendMedia = computed(
  () =>
    currentThread.value?.thread?.can_send_media === true ||
    messageStore.messages.some((message) => !conversation.isMine(message))
)

// Two people in a conversation, so whoever is writing is the one the header names.
const typistNames = computed(() => (messageStore.currentTypists.length > 0 ? [title.value] : []))

// The conversation leaves the inbox and its badge once blocked (#1117), so both are reloaded and the
// pane closes with it. « Débloquer » stays on the profile and in the privacy settings. The inbox first: the
// page would give the focus to a row about to go.
async function handleBlocked() {
  notificationStore.loadNotifications().catch(() => {})
  await messageStore.loadThreads({ silent: true })
  emit('back')
}

const { enter, enterWhenFocusIsLost } = useEnterConversation({ header, composer })

defineExpose({ enter: () => (bandPanel.value ? bandPanel.value.enter() : enter()) })

async function retry() {
  await messageStore.selectThread(currentThread.value)
  enterWhenFocusIsLost()
}

// Back to the text box, which the close button took the focus from.
function cancelReply() {
  messageStore.cancelReply()
  composer.value?.focus()
}

/**
 * Normalised so the composer shows the server's own sentence, or its rate limit wording on a 429.
 * A conversation carries no band attachments, only an image or a voice note (#1247).
 */
async function sendToThread(content, _attachments, media) {
  try {
    await messageStore.postMessageInThread({ threadId, content, media })
  } catch (e) {
    handleApiError(e)
  }
  trackUmamiEvent('message-send')
}
</script>
