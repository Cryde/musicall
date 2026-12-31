<template>
  <div class="flex h-full min-h-0 flex-col">
    <ConversationHeader
      ref="header"
      :name="bandName"
      is-band
      :heading="isBandPage ? 'h1' : 'h2'"
      :back-label="backLabel"
      @back="emit('back')"
    >
      <template v-if="!isBandPage" #name>
        <RouterLink :to="{ name: BAND_SPACE_ROUTES.CHAT, params: { id: bandSpaceId } }" class="touch-target transition-colors hover:text-primary">{{ bandName }}</RouterLink>
      </template>
      <!-- The line is there while the roster loads, so the name does not move when it lands. -->
      <template #status>
        <template v-if="settingsStore.members.length > 0">
          {{ t('band_space_chat.view.members', settingsStore.members.length) }}
          <template v-if="onlineMembers.length > 0">
            <span aria-hidden="true"> · </span>
            <span class="text-emerald-700 dark:text-emerald-400">{{ t('band_space_chat.view.online_count', { count: onlineMembers.length }) }}</span>
          </template>
        </template>
      </template>
      <template v-if="onlineMembers.length > 0" #end>
        <!-- Not on the narrowest phones: the name and the count need the room more. -->
        <ChatAvatarStack
          class="max-[22.5rem]:sr-only"
          role="img"
          :aria-label="t('band_space_chat.view.online_names', { names: onlineMembers.map((member) => member.display_name).join(', ') })"
          :people="onlineMembers.slice(0, MAX_ONLINE_PICTURES)"
          :hidden-count="Math.max(0, onlineMembers.length - MAX_ONLINE_PICTURES)"
        />
      </template>
    </ConversationHeader>

    <template v-if="!chatStore.loadError">
      <ChatPinnedBar :band-space-id="bandSpaceId" :read-only="!!deletionDate" />
      <ChatOpenPollsBar :band-space-id="bandSpaceId" />
    </template>

    <ConversationJumpError
      v-if="chatStore.jumpError"
      :message="chatStore.jumpError"
      @dismiss="chatStore.dismissJumpError()"
    />

    <LoadError v-if="chatStore.loadError" :message="chatStore.loadError" @retry="retry" />

    <div v-else-if="isOpening || chatStore.isLoading || isEmptyTextUnknown" class="flex-1 flex items-center justify-center p-8">
      <ProgressSpinner style="width: 2.5rem; height: 2.5rem" />
    </div>

    <div
      v-else-if="isChatEmpty"
      class="flex flex-col items-center justify-center flex-1 text-center p-8"
    >
      <i class="pi pi-comments text-4xl text-surface-400 dark:text-surface-500" aria-hidden="true" />
      <p class="mt-3 font-medium">{{ t('band_space_chat.view.empty_title') }}</p>
      <template v-if="isInviteOffered">
        <p class="mt-1 text-surface-600 [overflow-wrap:anywhere] dark:text-surface-300">
          {{ t('band_space.alone.text') }}
          {{ pendingInvitations.length > 0 ? pendingInvitationsSentence(pendingInvitations) : t('band_space_chat.view.empty_alone') }}
        </p>
        <Button
          :label="pendingInvitations.length > 0 ? t('band_space_chat.view.invite_other') : t('band_space.alone.title')"
          icon="pi pi-user-plus"
          class="mt-4"
          @click="isInviteDialogOpen = true"
        />
      </template>
      <p v-else-if="!deletionDate" class="mt-1 text-surface-600 dark:text-surface-300">
        {{ t('band_space_chat.view.empty_text') }}
      </p>
    </div>

    <MessageList v-else ref="messageList" :conversation="conversation" @reply="composer?.focus()">
      <template #attachments="{ message }">
        <ChatMessageCards
          :message="message"
          :band-space-id="bandSpaceId"
          :conversation="conversation"
          :read-only="!!deletionDate"
          @propose-dates="proposeDates"
        />
      </template>
    </MessageList>

    <ChatStatusLine :names="typistNames" />
    <LongPressHint v-if="canWrite && !isOpening && chatStore.messages.length > 0" />

    <ChatDeletionNotice v-if="deletionDate" :band-space-id="bandSpaceId" :scheduled-for="deletionDate" />
    <!-- Escape drops the reply. The `@` suggestions stop their own Escape first, so closing the list
         keeps the reply. Gone while the messages could not be loaded: what is sent would not show. -->
    <ChatComposer
      v-else-if="canWrite"
      ref="composer"
      :draft-key="bandChatKey(bandSpaceId)"
      :members="settingsStore.members"
      :band-space-id="bandSpaceId"
      media
      :send-message="
        (content, attachments, media) =>
          chatStore.sendMessage(bandSpaceId, content, attachments, media)
      "
      :is-sending="chatStore.isSending"
      @create-poll="isPollDialogOpen = true"
      @sent="messageList?.scrollToLatest()"
      @typing="chatStore.notifyTyping()"
      @keydown.esc="chatStore.cancelReply()"
    >
      <ChatReplyBanner
        v-if="chatStore.replyTarget"
        :quote="chatStore.replyTarget"
        @cancel="cancelReply"
      />
    </ChatComposer>

    <ChatPollCreateDialog
      v-if="isPollDialogOpen !== null"
      v-model:visible="isPollDialogOpen"
      :band-space-id="bandSpaceId"
      @sent="messageList?.scrollToLatest()"
    />

    <!-- Of its own for each result, so what was typed for one is never sent for another. -->
    <ChatPollCreateDialog
      v-if="isDatesDialogOpen !== null"
      :key="followedPoll.messageId"
      v-model:visible="isDatesDialogOpen"
      :band-space-id="bandSpaceId"
      :followed="followedPoll"
      @sent="messageList?.scrollToLatest()"
    />

    <!-- Out of the empty chat, so someone joining or writing does not close it on an address being typed. -->
    <InviteMembersDialog
      v-if="isInviteDialogOpen !== null"
      v-model:visible="isInviteDialogOpen"
      v-model:sending="isInviting"
      :band-space-id="bandSpaceId"
      @invited="addInvitation"
    />
  </div>
</template>

<script setup>
import Button from 'primevue/button'
import ProgressSpinner from 'primevue/progressspinner'
import { computed, onMounted, onUnmounted, ref, useTemplateRef, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { RouterLink } from 'vue-router'
import bandSpaceApi from '../../../api/bandSpace/band-space.js'
import { useBandConversation } from '../../../composables/useBandConversation.js'
import { useBandSpaceLiveRefresh } from '../../../composables/useBandSpaceLiveRefresh.js'
import { useBandSpaceResource } from '../../../composables/useBandSpaceResource.js'
import { useChatPresence } from '../../../composables/useChatPresence.js'
import { useEmptyChatInvite } from '../../../composables/useEmptyChatInvite.js'
import { useEnterConversation } from '../../../composables/useEnterConversation.js'
import { BAND_SPACE_ROUTES } from '../../../constants/bandSpace.js'
import { useBandSpaceChatStore } from '../../../store/bandSpace/bandSpaceChat.js'
import { useBandSpaceSettingsStore } from '../../../store/bandSpace/bandSpaceSettings.js'
import { pendingInvitationsSentence } from '../../../utils/bandSpaceInvitation.js'
import { onlyWinner } from '../../../utils/chatPoll.js'
import { memberNames } from '../../../utils/chatTyping.js'
import { takeChatAttachment } from '../../../utils/pendingChatAttachment.js'
import { bandChatKey } from '../../../utils/unsentDrafts.js'
import LoadError from '../../Global/LoadError.vue'
import { windowOnDemand } from '../../Global/windowOnDemand.js'
import ConversationHeader from '../../Message/ConversationHeader.vue'
import ConversationJumpError from '../../Message/ConversationJumpError.vue'
import LongPressHint from '../../Message/LongPressHint.vue'
import MessageList from '../../Message/MessageList.vue'
import ChatAvatarStack from './ChatAvatarStack.vue'
import ChatComposer from './ChatComposer.vue'
import ChatDeletionNotice from './ChatDeletionNotice.vue'
import ChatMessageCards from './ChatMessageCards.vue'
import ChatOpenPollsBar from './ChatOpenPollsBar.vue'
import ChatPinnedBar from './ChatPinnedBar.vue'
import ChatReplyBanner from './ChatReplyBanner.vue'
import ChatStatusLine from './ChatStatusLine.vue'

const ChatPollCreateDialog = windowOnDemand(() => import('./ChatPollCreateDialog.vue'))
const InviteMembersDialog = windowOnDemand(() => import('../InviteMembersDialog.vue'))

/**
 * A band's chat, everything but the frame around it (#1244): the Band Space tab and « Messages » both
 * show a channel through this, so it reads, writes and updates live the same way in either.
 */
const props = defineProps({
  bandSpaceId: { type: String, required: true },
  /**
   * The message a link asks to land on (#1039): a task's « Voir la discussion » (#979), a mention
   * notification, a pinned message. It can change while the panel stays mounted, when a notification
   * is opened from the bell with the chat already on screen.
   */
  focusMessageId: { type: String, default: null },
  /** The space, from a page that holds it live. Read here otherwise: « Messages » knows only its name. */
  space: { type: Object, default: null },
  bandName: { type: String, required: true },
  /** The band's own page: its name is the title there, and a link to that page elsewhere. */
  isBandPage: { type: Boolean, default: false },
  backLabel: { type: String, required: true }
})

const emit = defineEmits(['back'])

const MAX_ONLINE_PICTURES = 3

const { t } = useI18n()
// Read once: whoever mounts this keys it on the space, so another band means a new panel.
const bandSpaceId = props.bandSpaceId

const chatStore = useBandSpaceChatStore()
// The roster the `@` dropdown filters. Reused from the settings store, which already carries it with a
// staleness token, rather than kept a third time: bandSpaceTasks holds the second copy, and a third
// would be the point to extract a shared one instead.
const settingsStore = useBandSpaceSettingsStore()
const messageList = useTemplateRef('messageList')
const composer = useTemplateRef('composer')
const header = useTemplateRef('header')

const isPollDialogOpen = ref(null)

const followedPoll = ref(null)
const isDatesDialogOpen = ref(null)

/** « Proposer des dates » once a poll has decided (#1646), on what it decided. */
function proposeDates(result) {
  followedPoll.value = { messageId: result.message_id, answer: onlyWinner(result)?.label ?? null }
  isDatesDialogOpen.value = true
}

// Synchronously, before the first render, so another band's conversation or roster never flashes here.
chatStore.clear()
settingsStore.clear()
// « Envoyer dans la discussion » from an agenda date (#1548): its card waits in the composer for a line.
const offeredAttachment = takeChatAttachment(bandSpaceId)

// Until the message a link asks for is found: the list opens on it, so what is below stays unread.
const isOpening = ref(true)

async function load() {
  isOpening.value = true
  // Not awaited: the conversation is what the member came for, and a dropdown that is not usable for
  // another moment costs them nothing.
  settingsStore.loadMembers(bandSpaceId).catch(() => {})
  // Not awaited either: each bar hides itself until it has something, so nothing on screen waits on them.
  chatStore.loadPinnedMessages(bandSpaceId)
  chatStore.loadOpenPolls(bandSpaceId)
  const isLoaded = await chatStore.loadMessages(bandSpaceId)
  if (isLoaded && props.focusMessageId) {
    await chatStore.jumpToMessage(bandSpaceId, props.focusMessageId)
  }
  isOpening.value = false
}

watch(
  () => props.focusMessageId,
  (messageId) => {
    if (messageId && !chatStore.isLoading) {
      chatStore.jumpToMessage(bandSpaceId, messageId)
    }
  }
)

onMounted(() => {
  if (offeredAttachment) {
    composer.value?.attach(offeredAttachment)
    composer.value?.focus()
  }
  load()
})

// « En ligne » (#1040). The space never changes under this panel, which is keyed by it.
useChatPresence({
  target: () => bandSpaceId,
  beat: (id) => chatStore.beatPresence(id),
  leave: (id) => chatStore.leavePresence(id)
})

// The cards on screen follow their module: an agenda date and its answers (#1547), a task's status,
// due date and assignees (#1550). One listener per module, so a board move re-reads the task cards only.
for (const kind of ['agenda', 'task']) {
  useBandSpaceLiveRefresh({
    bandSpaceId,
    modules: [kind],
    refresh: () => chatStore.refreshCards(kind)
  })
}

const isInviteDialogOpen = ref(null)
// Each invitation sent signals this panel too: one refetch once they are all out.
const isInviting = ref(false)

// Somebody joining or leaving: the `@` list, and whether the member is alone here.
useBandSpaceLiveRefresh({
  bandSpaceId,
  modules: ['settings'],
  refresh: () => settingsStore.loadMembers(bandSpaceId, { quiet: true }).catch(() => {}),
  isBusy: isInviting
})

const spaceRead = useBandSpaceResource({
  bandSpaceId,
  modules: ['settings'],
  load: (id) => bandSpaceApi.getById(id),
  enabled: () => !props.space,
  isBusy: isInviting
})
const space = computed(() => props.space ?? spaceRead.data)
const deletionDate = computed(() => space.value?.deletion_scheduled_datetime ?? null)
const canWrite = computed(() => !deletionDate.value && !chatStore.loadError)

const conversation = useBandConversation({
  bandSpaceId,
  members: () => settingsStore.members,
  isReadOnly: () => !!deletionDate.value
})

const isChatEmpty = computed(
  () => !chatStore.loadError && !chatStore.isLoading && chatStore.messages.length === 0
)

const { isInviteOffered, isLoadingInvite, pendingInvitations, addInvitation } = useEmptyChatInvite({
  bandSpaceId,
  space,
  isLoadingSpace: () => spaceRead.isLoading,
  isChatEmpty,
  members: () => settingsStore.members,
  isBusy: isInviting
})
// Waits to know what the empty chat says, so one text does not replace another.
const isEmptyTextUnknown = computed(
  () => isChatEmpty.value && (settingsStore.isLoadingMembers || isLoadingInvite.value)
)

const onlineMembers = computed(() =>
  settingsStore.members.filter((member) => chatStore.onlineUserIds.includes(member.user_id))
)
onUnmounted(() => chatStore.clear())

const { enter, enterWhenFocusIsLost } = useEnterConversation({ header, composer })

defineExpose({ enter })

async function retry() {
  await load()
  enterWhenFocusIsLost()
}

// Back to the text box, which the close button took the focus from.
function cancelReply() {
  chatStore.cancelReply()
  composer.value?.focus()
}

const typistNames = computed(() => memberNames(chatStore.currentTypists, settingsStore.members))
</script>
