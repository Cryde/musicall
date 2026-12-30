<template>
  <div class="flex flex-1 flex-col">
    <div class="mb-4 flex items-center justify-between md:mb-6">
      <h1 :id="titleId" tabindex="-1" class="text-2xl font-semibold text-surface-900 dark:text-surface-0">
        {{ t('message.index.title') }}
      </h1>
      <div class="hidden md:block">
        <Button
          :label="t('message.index.new_message')"
          icon="pi pi-plus"
          @click="showSendModal = true"
        />
      </div>
    </div>

    <Message v-if="isThreadGone" severity="warn" :closable="false" class="mb-4">
      {{ t('message.thread.unavailable') }}
    </Message>

    <!-- Two columns from `md` up. On a phone the inbox fills the page edge to edge, and an open
         conversation the whole screen. -->
    <div class="max-md:-mx-6" :class="CARD_AREA">
      <EmptyInbox v-if="isInboxEmpty" :class="CARD" />
      <div v-else class="md:flex" :class="CARD">
        <div
          class="w-full md:w-1/3 md:border-r md:border-surface-200 md:dark:border-surface-700"
          :class="{ 'max-md:hidden': isConversationShown }"
        >
          <ConversationRowsSkeleton v-if="messageStore.isLoading" :count="6" />
          <ThreadList v-else @retry="openInbox" @enter-current="openThread?.enter()" />
        </div>

        <!-- min-w-0: a flex item never shrinks below its content's minimum width otherwise, and the
             chat composer's editor has one wider than a phone. -->
        <div
          class="min-w-0 flex-1"
          :class="isConversationShown ? PHONE_SCREEN : 'max-md:hidden'"
        >
          <Thread ref="thread" :key="messageStore.currentThreadId" :is-opening="isOpening" @back="handleBack" />
        </div>
      </div>
    </div>

    <!-- On a phone « Nouveau message » floats over the list, where the thumb is, down to a place of its own
         after it: the last conversation and the page's footer are never under it. -->
    <div
      v-if="!isConversationShown"
      class="sticky bottom-[calc(1.5rem+env(safe-area-inset-bottom))] z-10 mt-auto self-end pt-4 md:hidden"
    >
      <Button
        :label="t('message.index.new_message')"
        icon="pi pi-pen-to-square"
        rounded
        class="shadow-lg"
        @click="showSendModal = true"
      />
    </div>

    <SendMessageModal v-if="showSendModal !== null" v-model:visible="showSendModal" />
  </div>
</template>

<script setup>
import { useTitle } from '@vueuse/core'
import Button from 'primevue/button'
import Message from 'primevue/message'
import { computed, nextTick, onMounted, onUnmounted, ref, useId, useTemplateRef, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import { windowOnDemand } from '../../components/Global/windowOnDemand.js'
import ConversationRowsSkeleton from '../../components/Message/ConversationRowsSkeleton.vue'
import EmptyInbox from '../../components/Message/EmptyInbox.vue'
import Thread from '../../components/Message/Thread.vue'
import ThreadList from '../../components/Message/ThreadList.vue'
import { useIsBelowMd } from '../../composables/useIsPhone.js'
import { useWholeScreenOnPhone } from '../../composables/useWholeScreenOnPhone.js'
import { CARD, CARD_AREA, PHONE_SCREEN } from '../../constants/conversationLayout.js'
import { useMessageStore } from '../../store/message/message.js'
import { conversationTitle } from '../../utils/conversationIdentity.js'
import { conversationRowId } from '../../utils/conversationRowId.js'
import { focusWhenLost } from '../../utils/lostFocus.js'

const SendMessageModal = windowOnDemand(
  () => import('../../components/Message/SendMessageModal.vue')
)

const { t } = useI18n()
const route = useRoute()
const router = useRouter()
const messageStore = useMessageStore()
const titleId = useId()
const openThread = useTemplateRef('thread')
const showSendModal = ref(null)
// The address names a conversation that is not in the inbox: deleted, blocked, or never the reader's.
const isThreadGone = ref(false)
// Until the page knows what it opens: nothing says to choose a conversation while one is on its way.
const isOpening = ref(true)

// From `md` up, two columns: a conversation can be shown beside the list without being asked for.
const isBelowMd = useIsBelowMd()

// On a phone, the one a link names covers the screen before it is known, not the list first.
const isConversationShown = computed(() =>
  Boolean(messageStore.currentThreadId || (isOpening.value && route.params.threadId))
)
// Not while one is still open: blocking the only person empties the list first, and closes theirs next.
const isInboxEmpty = computed(
  () =>
    !isOpening.value &&
    !messageStore.isLoading &&
    !messageStore.haveThreadsFailed &&
    !messageStore.currentThreadId &&
    messageStore.orderedThreads.length === 0
)

useWholeScreenOnPhone(() => isConversationShown.value)

// A parameter, because vue-i18n reads a literal pipe as a plural separator.
const TITLE_SEPARATOR = '|'
const pageTitle = computed(() => {
  const thread = messageStore.currentThread
  if (!thread) return t('message.index.page_title', { separator: TITLE_SEPARATOR })

  return t('message.thread.page_title', {
    name: conversationTitle(thread, messageStore.getOtherParticipant(thread)),
    separator: TITLE_SEPARATOR
  })
})
useTitle(pageTitle)

function findThread(threadId) {
  return messageStore.orderedThreads.find((threadMeta) => threadMeta.thread.id === threadId)
}

/**
 * The address says which conversation is open; the page follows it. With nothing asked for, two
 * columns open the newest one beside the list, as before, while a phone stays on the list: opening a
 * conversation marks it read, and nobody chose this one.
 */
function showThreadFromRoute() {
  const { threadId } = route.params
  const threadMeta = threadId ? findThread(threadId) : null
  // Nobody knows while the inbox could not be loaded: the address stays, for « Réessayer » to follow.
  isThreadGone.value = Boolean(threadId) && !threadMeta && !messageStore.haveThreadsFailed
  if (threadMeta) {
    if (threadMeta.thread.id !== messageStore.currentThreadId) messageStore.selectThread(threadMeta)
    return
  }
  if (threadId) {
    // No other one in its place: opening a conversation marks it read.
    messageStore.clearCurrentThread()
    return
  }

  const newest = messageStore.orderedThreads[0]
  if (!isBelowMd.value && newest) {
    return router.replace({ name: 'app_messages', params: { threadId: newest.thread.id } })
  }
  messageStore.clearCurrentThread()
}

// Back to the list the reader came from, so the phone's own Back stays inside Messages too.
function handleBack() {
  const listPath = router.resolve({ name: 'app_messages' }).fullPath
  if (window.history.state?.back === listPath) router.back()
  else router.replace({ name: 'app_messages' })
}

// The envelope's « Nouveau message »: straight to the new message window, once. Watched as well as read
// on arrival, since tapping it while already on Messages does not mount the page again.
function openNewMessageFromRoute() {
  if (!route.query.new) return
  showSendModal.value = true
  router.replace({ query: { ...route.query, new: undefined } })
}

// Set once the page is left, so a list that answers after that opens and reads nothing.
let hasLeftPage = false

async function openInbox() {
  isOpening.value = true
  await messageStore.loadThreads()
  if (hasLeftPage) return
  openNewMessageFromRoute()
  await showThreadFromRoute()
  isOpening.value = false
}

onMounted(openInbox)

watch(() => route.query.new, openNewMessageFromRoute)

watch(
  () => route.params.threadId,
  async (threadId, previousThreadId) => {
    if (!messageStore.hasLoadedThreads) return
    // Maybe started since the inbox was read: read again before saying it is gone.
    if (threadId && !findThread(threadId)) await openInbox()
    else showThreadFromRoute()
    moveFocus(threadId, previousThreadId)
  }
)

/**
 * Into the conversation the reader chose, and back to its row once it is closed (#1665). Not into the one
 * the page opens by itself beside the list: nobody asked to write there.
 */
async function moveFocus(threadId, previousThreadId) {
  await nextTick()
  if (threadId) {
    if (previousThreadId || isBelowMd.value) openThread.value?.enter()
    return
  }
  await focusWhenLost(conversationRowId(previousThreadId))
  // Blocked, the conversation has left the list too.
  await focusWhenLost(titleId)
}

// A conversation left open would go on being read by every message arriving in it.
onUnmounted(() => {
  hasLeftPage = true
  messageStore.clearCurrentThread()
})
</script>
