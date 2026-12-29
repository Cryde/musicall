<template>
  <div class="flex h-full min-h-0 flex-col">
    <div
      v-if="onlineMembers.length > 0"
      class="flex items-center gap-2 px-4 py-2 text-xs text-surface-600 dark:text-surface-300 border-b border-surface-200 dark:border-surface-700"
    >
      <span class="sr-only">{{ t('band_space_chat.view.online_names', { names: onlineMembers.map((member) => member.display_name).join(', ') }) }}</span>
      <span aria-hidden="true">{{ t('band_space_chat.view.online') }}</span>
      <ul class="m-0 p-0 list-none flex items-center gap-1.5" aria-hidden="true">
        <li v-for="member in onlineMembers" :key="member.user_id" v-tooltip.bottom="member.display_name">
          <ChatPresenceAvatar
            :username="member.display_name"
            :picture-url="member.profile_picture_url"
            online
          />
        </li>
      </ul>
    </div>

    <template v-if="!chatStore.loadError">
      <ChatPinnedBar :band-space-id="bandSpaceId" />
      <ChatOpenPollsBar :band-space-id="bandSpaceId" />
    </template>

    <Message
      v-if="chatStore.jumpError"
      severity="warn"
      :closable="true"
      class="m-2"
      @close="chatStore.dismissJumpError()"
    >
      {{ chatStore.jumpError }}
    </Message>

    <div
      v-if="chatStore.loadError"
      class="flex flex-col items-center justify-center flex-1 p-8 gap-4"
    >
      <Message severity="error" :closable="false">{{ chatStore.loadError }}</Message>
      <Button :label="t('band_space_chat.view.retry')" icon="pi pi-refresh" severity="secondary" @click="load" />
    </div>

    <div v-else-if="chatStore.isLoading || isEmptyTextUnknown" class="flex-1 flex items-center justify-center p-8">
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
      <p v-else class="mt-1 text-surface-600 dark:text-surface-300">
        {{ t('band_space_chat.view.empty_text') }}
      </p>
    </div>

    <ChatMessageList
      v-else
      ref="messageList"
      :band-space-id="bandSpaceId"
      :members="settingsStore.members"
      :can-create-poll="canCreatePoll"
      @reply="composer?.focus()"
      @propose-dates="proposeDates"
    />

    <ChatTypingLine :names="typistNames" />

    <!-- Escape drops the reply. The `@` suggestions stop their own Escape first, so closing the list
         keeps the reply. -->
    <ChatComposer
      ref="composer"
      :members="settingsStore.members"
      :band-space-id="bandSpaceId"
      media
      :send-message="
        (content, attachments, media) =>
          chatStore.sendMessage(bandSpaceId, content, attachments, media)
      "
      :is-sending="chatStore.isSending"
      :can-create-poll="canCreatePoll"
      @create-poll="isPollDialogOpen = true"
      @sent="messageList?.scrollToBottom()"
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
      v-if="canCreatePoll"
      v-model:visible="isPollDialogOpen"
      :band-space-id="bandSpaceId"
      @sent="messageList?.scrollToBottom()"
    />

    <!-- Of its own for each result, so what was typed for one is never sent for another. -->
    <ChatPollCreateDialog
      v-if="followedPoll"
      :key="followedPoll.messageId"
      v-model:visible="isDatesDialogOpen"
      :band-space-id="bandSpaceId"
      :followed="followedPoll"
      @sent="messageList?.scrollToBottom()"
    />

    <!-- Out of the empty chat, so someone joining or writing does not close it on an address being typed. -->
    <InviteMembersDialog
      v-model:visible="isInviteDialogOpen"
      v-model:sending="isInviting"
      :band-space-id="bandSpaceId"
      @invited="addInvitation"
    />
  </div>
</template>

<script setup>
import Button from 'primevue/button'
import Message from 'primevue/message'
import ProgressSpinner from 'primevue/progressspinner'
import { computed, onMounted, onUnmounted, ref, useTemplateRef, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useBandSpaceLiveRefresh } from '../../../composables/useBandSpaceLiveRefresh.js'
import { useChatPresence } from '../../../composables/useChatPresence.js'
import { useEmptyChatInvite } from '../../../composables/useEmptyChatInvite.js'
import { POLLS_TESTER_ONLY } from '../../../constants/bandSpace.js'
import { useBandSpaceChatStore } from '../../../store/bandSpace/bandSpaceChat.js'
import { useBandSpaceSettingsStore } from '../../../store/bandSpace/bandSpaceSettings.js'
import { useUserSecurityStore } from '../../../store/user/security.js'
import { pendingInvitationsSentence } from '../../../utils/bandSpaceInvitation.js'
import { onlyWinner } from '../../../utils/chatPoll.js'
import { memberNames } from '../../../utils/chatTyping.js'
import { takeChatAttachment } from '../../../utils/pendingChatAttachment.js'
import InviteMembersDialog from '../InviteMembersDialog.vue'
import ChatComposer from './ChatComposer.vue'
import ChatMessageList from './ChatMessageList.vue'
import ChatOpenPollsBar from './ChatOpenPollsBar.vue'
import ChatPinnedBar from './ChatPinnedBar.vue'
import ChatPollCreateDialog from './ChatPollCreateDialog.vue'
import ChatPresenceAvatar from './ChatPresenceAvatar.vue'
import ChatReplyBanner from './ChatReplyBanner.vue'
import ChatTypingLine from './ChatTypingLine.vue'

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
  focusMessageId: { type: String, default: null }
})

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

const userSecurityStore = useUserSecurityStore()
const canCreatePoll = computed(() => !POLLS_TESTER_ONLY || userSecurityStore.isTester)
const isPollDialogOpen = ref(false)

const followedPoll = ref(null)
const isDatesDialogOpen = ref(false)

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

async function load() {
  // Not awaited: the conversation is what the member came for, and a dropdown that is not usable for
  // another moment costs them nothing.
  settingsStore.loadMembers(bandSpaceId).catch(() => {})
  // Not awaited either: each bar hides itself until it has something, so nothing on screen waits on them.
  chatStore.loadPinnedMessages(bandSpaceId)
  chatStore.loadOpenPolls(bandSpaceId)
  await chatStore.loadMessages(bandSpaceId)
  // Arriving on the tab is reading it, like the direct message inbox does on selecting a thread.
  // After the load rather than before, so a failed load does not claim the member read anything.
  if (!chatStore.loadError) {
    await chatStore.markAsRead(bandSpaceId)
    if (props.focusMessageId) {
      await chatStore.jumpToMessage(bandSpaceId, props.focusMessageId)
    }
  }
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

const isInviteDialogOpen = ref(false)
// Each invitation sent signals this panel too: one refetch once they are all out.
const isInviting = ref(false)

// Somebody joining or leaving: the `@` list, and whether the member is alone here.
useBandSpaceLiveRefresh({
  bandSpaceId,
  modules: ['settings'],
  refresh: () => settingsStore.loadMembers(bandSpaceId, { quiet: true }).catch(() => {}),
  isBusy: isInviting
})

const isChatEmpty = computed(
  () => !chatStore.loadError && !chatStore.isLoading && chatStore.messages.length === 0
)

const { isInviteOffered, isLoadingInvite, pendingInvitations, addInvitation } = useEmptyChatInvite({
  bandSpaceId,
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

// Back to the text box, which the close button took the focus from.
function cancelReply() {
  chatStore.cancelReply()
  composer.value?.focus()
}

const typistNames = computed(() => memberNames(chatStore.currentTypists, settingsStore.members))
</script>
