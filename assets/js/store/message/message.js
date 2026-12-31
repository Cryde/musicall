import { defineStore } from 'pinia'
import { computed, readonly, ref } from 'vue'
import messageApi from '../../api/message/message.js'
import { handleApiError } from '../../api/utils/handleApiError.js'
import { i18n } from '../../i18n/index.js'
import { createReactionToggle, reactorFromProfile } from '../../utils/chatReactionToggle.js'
import {
  conversationAuthor,
  replyQuoteFromMessage,
  withQuotesRefreshed
} from '../../utils/chatReply.js'
import { chatActionErrorMessage } from '../../utils/chatSendError.js'
import { createTypingNotifier, createTypistTracker } from '../../utils/chatTyping.js'
import {
  isHeld,
  isShownOnScreen,
  mayMergeNewestPage,
  paneAfterWindow,
  withRefreshedHeld
} from '../../utils/chatWindow.js'
import { createCoalescedCall } from '../../utils/coalescedCall.js'
import { isChannel } from '../../utils/conversationIdentity.js'
import {
  hasOlderToLoad,
  knownTotal,
  mergeMessages,
  nextOlderPageToLoad,
  withNewestPage
} from '../../utils/messagePagination.js'
import {
  isForTheOpenConversation,
  isMessageAlreadyListed,
  MESSAGE_CHANGE_COALESCE_MS,
  READ_RECEIPT_COALESCE_MS
} from '../../utils/messageSignal.js'
import { createOneAtATime } from '../../utils/oneAtATime.js'
import { createOwnSends } from '../../utils/ownSends.js'
import { directConversationKey, unsentReplies } from '../../utils/unsentDrafts.js'
import { useNotificationStore } from '../notification/notification.js'
import { useUserSecurityStore } from '../user/security.js'

/** A presence refusal means there is nobody to show: a block, or a conversation that is gone (#1246). */
const PRESENCE_REFUSED_STATUSES = [403, 404]

export const useMessageStore = defineStore('message', () => {
  const threads = ref([])
  const messages = ref([])
  const currentThreadId = ref(null)
  const currentThreadMetaId = ref(null)
  const isLoading = ref(false)
  // Distinct from `threads.length`, which cannot tell "never opened the inbox" from "opened it and
  // has no conversations yet". The second one still has to light up on a first ever message.
  const hasLoadedThreads = ref(false)
  // Until a load succeeds or starts over: an empty list says nothing about the inbox meanwhile.
  const haveThreadsFailed = ref(false)

  // Both lists are replaced wholesale by their loader, so an older response landing after a newer one
  // would put the stale version on screen and drop the message that just arrived. Signals arrive in
  // bursts during an ordinary fast exchange, which is exactly when that happens. Same guard the band
  // space stores use.
  let threadsRequestId = 0
  let messagesRequestId = 0
  // Of several jumps in a row, only the last one asked for may land.
  let lastJump = 0
  // Loads and live refreshes of the newest page alike: the last one asked for wins.
  let newestPageRequestId = 0
  const isLoadingMessages = ref(false)
  // Until the messages load: an empty pane says nothing about the conversation meanwhile.
  const loadError = ref(null)
  // Its own flag, not isLoadingMessages: that one drives a v-if that takes the whole conversation out
  // of the DOM, which is the opposite of what loading older messages should look like.
  const isLoadingOlderMessages = ref(false)
  // And its own error, so a page that fails to load leaves the conversation on screen (#955).
  const loadOlderError = ref(null)
  const totalMessages = ref(0)
  const reactionError = ref(null)

  // Whether `messages` runs back from the newest message with no gap, as in the band chat (#1039). It
  // does, except after a jump to a quoted message above the loaded pages (#1380), when the pane holds a
  // window in the middle of the history: reading on then goes through the window endpoint, and a live
  // signal must not splice today's page into it.
  const isAtTail = ref(true)
  const windowHasOlder = ref(false)
  const windowHasNewer = ref(false)
  const isLoadingNewerMessages = ref(false)
  const loadNewerError = ref(null)
  const jumpError = ref(null)
  // What the conversation should scroll to and light up: a fresh object each time, so asking for the
  // same message twice still moves the pane.
  const focusRequest = ref(null)
  // The message the composer answers (#1380), as the quote the reply will carry. Kept through a failed
  // send, and through leaving the conversation, like the draft it belongs to.
  const replyTarget = computed(() =>
    unsentReplies.read(directConversationKey(currentThreadId.value))
  )
  // Whether the newest message is under the reader's eyes, which the list says: anything else landing
  // has been seen by nobody.
  let isSeeingLatest = false
  // Something arrived since the inbox was read, so its row does not count it yet.
  let hasUncountedArrival = false
  // One was asked for and is not on screen yet: whichever refresh brings it counts it (#1683).
  let isArrivalOnItsWay = false
  // The list request each row was marked read after: one asked for earlier still says it is unread.
  const readMarks = new Map()
  const ownSends = createOwnSends()

  // Newest conversation first.
  const orderedThreads = computed(() =>
    [...threads.value].sort((a, b) => lastWrittenAt(b) - lastWrittenAt(a))
  )

  function lastWrittenAt(threadMeta) {
    return new Date(threadMeta.thread.last_message?.creation_datetime || 0)
  }

  const hasOlderMessages = computed(() =>
    isAtTail.value
      ? hasOlderToLoad(messages.value.length, totalMessages.value)
      : windowHasOlder.value
  )
  const hasNewerMessages = computed(() => !isAtTail.value && windowHasNewer.value)

  const currentThread = computed(() => {
    return threads.value.find((t) => t.thread.id === currentThreadId.value)
  })

  /**
   * `silent` is for a refresh the user did not ask for (#989).
   *
   * The spinner replaces the whole list rather than sitting beside it, so toggling it on a live
   * update makes the inbox disappear and come back every time somebody types. A background refresh
   * also leaves the old data alone when it fails: blanking a list that is on screen because one
   * request timed out is worse than showing something a few seconds stale.
   */
  async function loadThreads({ silent = false } = {}) {
    const currentRequestId = ++threadsRequestId
    if (!silent) {
      isLoading.value = true
      haveThreadsFailed.value = false
    }
    try {
      const response = await messageApi.getThreads()
      if (currentRequestId !== threadsRequestId) return
      threads.value = (response.member || []).map((threadMeta) =>
        withOwnActions(threadMeta, currentRequestId)
      )
      hasLoadedThreads.value = true
      haveThreadsFailed.value = false
    } catch (e) {
      console.error('Failed to load threads:', e)
      if (currentRequestId === threadsRequestId) {
        if (!silent) threads.value = []
        // Also when a silent call overtook a load that was on screen: it answers for both.
        if (isLoading.value) haveThreadsFailed.value = true
      }
    } finally {
      if (currentRequestId === threadsRequestId) {
        isLoading.value = false
      }
    }
  }

  /** A list asked for before the server answered the reader's own read or send does not know of it yet. */
  function withOwnActions(threadMeta, requestId) {
    const isRead = requestId <= readMarks.get(threadMeta.id)
    const held = threads.value.find((t) => t.id === threadMeta.id)
    const isBehind = held && lastWrittenAt(held) > lastWrittenAt(threadMeta)

    return {
      ...threadMeta,
      unread_count: isRead ? 0 : threadMeta.unread_count,
      thread: isBehind
        ? { ...threadMeta.thread, last_message: held.thread.last_message }
        : threadMeta.thread
    }
  }

  async function selectThread(threadMeta) {
    if (threadMeta.thread.id !== currentThreadId.value) forgetMessageState()
    currentThreadId.value = threadMeta.thread.id
    currentThreadMetaId.value = threadMeta.id

    // A channel is shown by the band chat itself (#1244), which loads it and marks it read.
    if (isChannel(threadMeta)) {
      messages.value = []
      totalMessages.value = 0
      loadOlderError.value = null
      return
    }

    // Arriving on the conversation is reading it, once it is there to read and the tab is in front.
    if (await loadMessages(threadMeta.thread.id)) await markLatestAsRead()
  }

  /**
   * Same rule as loadThreads(): a refresh nobody asked for neither blanks the pane nor wipes it.
   *
   * @returns {Promise<boolean>} whether its messages are on screen
   */
  async function loadMessages(threadId, { silent = false } = {}) {
    // A window has no use for the newest page (#1380).
    if (silent && !isAtTail.value) return false
    // A refresh that overtakes a load answers for it: what is held is still the conversation left behind.
    const isLoad = !silent || isLoadingMessages.value
    // Only a load replaces the pane: a refresh that did too would drop the older page on its way (#1665).
    const currentRequestId = isLoad ? ++messagesRequestId : messagesRequestId
    const currentRefreshId = ++newestPageRequestId
    if (isLoad) {
      isLoadingMessages.value = true
      loadError.value = null
    }
    try {
      const response = await messageApi.getMessages({ threadId })
      // The newest page only belongs in a pane that runs back from the newest message (#1380).
      if (
        currentRequestId !== messagesRequestId ||
        currentRefreshId !== newestPageRequestId ||
        !mayMergeNewestPage({ silent, isAtTail: isAtTail.value })
      ) {
        return false
      }
      // Reverse to show oldest first
      const newest = (response.member || []).reverse()
      refreshReplyTarget(newest)
      if (isLoad) {
        messages.value = newest
        totalMessages.value = response.totalItems ?? newest.length
        resetWindow()
        recheckReplyTarget()
      } else if (!addNewestPage(newest, response.totalItems)) {
        return false
      }
      loadError.value = null
      loadOlderError.value = null
      if (isArrivalOnItsWay) {
        isArrivalOnItsWay = false
        hasUncountedArrival = true
      }

      return true
    } catch (e) {
      console.error('Failed to load messages:', e)
      if (isLoad && currentRequestId === messagesRequestId) {
        messages.value = []
        totalMessages.value = 0
        loadError.value = i18n.global.t('message.thread.load_error')
      }

      return false
    } finally {
      if (currentRequestId === messagesRequestId) {
        isLoadingMessages.value = false
      }
    }
  }

  /**
   * A live signal refetched the newest page, and the reader may have loaded history behind it. Replacing would
   * throw that away mid-read, so it is merged (#989), unless messages are missing before it: withNewestPage().
   *
   * @returns {boolean} whether it is on screen
   */
  function addNewestPage(newest, total) {
    const hadOlder = hasOlderMessages.value
    const pane = withNewestPage(messages.value, newest, isSeeingLatest)
    messages.value = pane.messages
    if (!pane.isAtTail) {
      applyWindow({ has_older: hadOlder, has_newer: true })

      return false
    }
    totalMessages.value = knownTotal(total, totalMessages.value, messages.value.length)

    return true
  }

  /**
   * One page further back through the conversation (#955).
   *
   * The page is derived from what is loaded rather than counted up, so live messages arriving at the
   * head cannot make it drift, and the result is merged rather than appended, so the rows the window
   * repeats are dropped instead of shown twice. See messagePagination.js.
   */
  async function loadOlderMessages() {
    const threadId = currentThreadId.value
    if (!threadId || isLoadingOlderMessages.value || !hasOlderMessages.value) {
      return
    }

    // Asked for from the oldest message held, it only belongs above that one: a jump, even one already on its
    // way, or the thread left meanwhile, puts another first. What arrives below changes nothing (#1665).
    const oldestId = messages.value[0]?.id
    const stillBelongs = () =>
      threadId === currentThreadId.value && messages.value[0]?.id === oldestId
    isLoadingOlderMessages.value = true
    loadOlderError.value = null
    try {
      if (!isAtTail.value) {
        const page = await messageApi.getMessageWindow(threadId, { before: oldestId })
        if (!stillBelongs()) return
        messages.value = mergeMessages(messages.value, page.messages ?? [])
        windowHasOlder.value = page.has_older

        return
      }

      const response = await messageApi.getMessages({
        threadId,
        page: nextOlderPageToLoad(messages.value.length)
      })
      if (!stillBelongs()) return
      messages.value = mergeMessages(messages.value, (response.member || []).reverse())
      totalMessages.value = knownTotal(
        response.totalItems,
        totalMessages.value,
        messages.value.length
      )
    } catch (e) {
      console.error('Failed to load older messages:', e)
      if (stillBelongs()) loadOlderError.value = i18n.global.t('message.thread.load_older_error')
    } finally {
      isLoadingOlderMessages.value = false
    }
  }

  /**
   * Reads on towards the present from a window (#1380). Reaching the newest message ends the window. It
   * is marked read once the reader has gone down to it, see markLatestAsRead().
   */
  async function loadNewerMessages() {
    const threadId = currentThreadId.value
    if (!threadId || isLoadingNewerMessages.value || !hasNewerMessages.value) {
      return
    }

    const newestId = messages.value.at(-1)?.id
    const stillBelongs = () =>
      threadId === currentThreadId.value && messages.value.at(-1)?.id === newestId
    isLoadingNewerMessages.value = true
    loadNewerError.value = null
    try {
      const page = await messageApi.getMessageWindow(threadId, { after: newestId })
      if (!stillBelongs()) return
      messages.value = mergeMessages(messages.value, page.messages ?? [])
      applyWindow(page)
    } catch (e) {
      console.error('Failed to load newer messages:', e)
      if (stillBelongs()) loadNewerError.value = i18n.global.t('band_space_chat.error.load_newer')
    } finally {
      isLoadingNewerMessages.value = false
    }
  }

  /**
   * The pane runs back from the newest message again, the page arithmetic its own. The list is mounted
   * again after a load, and would open on the message last jumped to.
   */
  function resetWindow() {
    focusRequest.value = null
    isAtTail.value = true
    windowHasOlder.value = false
    windowHasNewer.value = false
  }

  /** After a window answer has been merged in: see paneAfterWindow(). */
  function applyWindow(page) {
    const pane = paneAfterWindow(page, messages.value.length)
    isAtTail.value = pane.isAtTail
    windowHasOlder.value = pane.hasOlder
    windowHasNewer.value = pane.hasNewer
    if (pane.total !== null) {
      totalMessages.value = pane.total
    }
  }

  /**
   * Shows one message in context (#1380), the one a quote answers. Already held, the pane just scrolls
   * to it; otherwise the pane is replaced by a window around it, as in the band chat (#1039).
   */
  async function jumpToMessage(messageId) {
    const threadId = currentThreadId.value
    const jump = ++lastJump
    jumpError.value = null
    if (isHeld(messages.value, messageId)) {
      focusRequest.value = { messageId }

      return
    }

    // The pane is taken over when the window lands, not before: what was loading still belongs there until
    // then, and a jump that fails has nothing to put back (#1667).
    const currentRequestId = messagesRequestId
    const isCurrent = () => currentRequestId === messagesRequestId && jump === lastJump
    try {
      const page = await messageApi.getMessageWindow(threadId, { around: messageId })
      if (!isCurrent() || threadId !== currentThreadId.value) return
      messages.value = page.messages ?? []
      loadOlderError.value = null
      loadNewerError.value = null
      applyWindow(page)
      focusRequest.value = { messageId }
    } catch (e) {
      console.error('Failed to jump to a message:', e)
      if (isCurrent()) {
        jumpError.value =
          e.status === 404
            ? i18n.global.t('band_space_chat.error.message_unavailable')
            : i18n.global.t('band_space_chat.error.jump_failed')
      }
    }
  }

  function dismissJumpError() {
    jumpError.value = null
  }

  /** Back to the live end of the conversation from a window. */
  async function returnToLatest() {
    const threadId = currentThreadId.value
    if (threadId) await loadMessages(threadId)
  }

  /** What came while the reader was higher up, or away, is read once they are at the newest message. */
  async function setSeeingLatest(isSeeing) {
    isSeeingLatest = isSeeing
    await markLatestAsRead()
  }

  /** @returns {Promise<boolean>} whether it was marked, and the badges refreshed */
  async function markLatestAsRead() {
    if (!isSeeingLatest || isLoadingMessages.value || loadError.value) return false
    const threadMeta = currentThread.value
    if (!threadMeta || isChannel(threadMeta)) return false
    if (threadMeta.unread_count === 0 && !hasUncountedArrival) return false

    return markAsRead(threadMeta)
  }

  function startReply(message) {
    unsentReplies.keep(
      directConversationKey(currentThreadId.value),
      replyQuoteFromMessage(message, conversationAuthor)
    )
  }

  function cancelReply() {
    unsentReplies.forget(directConversationKey(currentThreadId.value))
  }

  /**
   * The quotes on screen and the banner follow what they answer: a reply cannot be sent to a deleted
   * message, so the banner goes rather than leading to a refused send.
   */
  function refreshQuotesOf(answered) {
    messages.value = withQuotesRefreshed(messages.value, answered, conversationAuthor)
    refreshReplyTarget(answered)
  }

  function refreshReplyTarget(answered) {
    if (!replyTarget.value) return
    const target = answered.find((message) => message.id === replyTarget.value.id)
    if (target?.is_deleted) cancelReply()
    else if (target) startReply(target)
  }

  /** A reply kept while its conversation was closed: nobody said if its message was deleted since. */
  function recheckReplyTarget() {
    if (!replyTarget.value || isHeld(messages.value, replyTarget.value.id)) return
    changedMessageIds.add(replyTarget.value.id)
    messageChangeRefresh.request()
  }

  /** A direct conversation only: a channel is marked read by the band chat that shows it (#1244). */
  async function markAsRead(threadMeta) {
    const unreadCount = threadMeta.unread_count
    const hadUncountedArrival = hasUncountedArrival
    // Before the answer: the end of the loading and the list it shows both ask for it.
    threadMeta.unread_count = 0
    hasUncountedArrival = false
    try {
      await messageApi.markThreadAsRead({ threadMetaId: threadMeta.id })
      readMarks.set(threadMeta.id, threadsRequestId)
      // Found again: the inbox may have been read meanwhile, from before the mark.
      const thread = threads.value.find((t) => t.id === threadMeta.id)
      if (thread) thread.unread_count = 0
      useNotificationStore().loadNotifications()

      return true
    } catch (e) {
      threadMeta.unread_count = unreadCount
      hasUncountedArrival = hadUncountedArrival
      console.error('Failed to mark thread as read:', e)

      return false
    }
  }

  async function postMessage({ recipientId, content, contactOrigin = null }) {
    try {
      const newMessage = await messageApi.postMessage({ recipientId, content, contactOrigin })
      // Reload threads to get the new/updated thread
      await loadThreads()
      // Return the thread ID so caller can navigate to it
      return newMessage.thread?.id || null
    } catch (error) {
      handleApiError(error)
    }
  }

  /** `media` is an image or a voice note (#1247), `{ image }` or `{ voiceNote }`. */
  async function postMessageInThread({ threadId, content, media = null }) {
    const replyTo = replyTarget.value?.id ?? null
    const newMessage = await ownSends.track(
      messageApi.postMessageInThread({ threadId, content, media, replyTo })
    )
    typingNotifier.reset()
    // Unless another message was picked meanwhile: that reply is still to be written.
    const replyKey = directConversationKey(threadId)
    if (unsentReplies.read(replyKey)?.id === replyTo) unsentReplies.forget(replyKey)

    const thread = threads.value.find((t) => t.thread.id === threadId)
    if (thread) {
      thread.thread.last_message = newMessage
    }
    // Sent, then left for another conversation, which is the one on screen.
    if (threadId !== currentThreadId.value) return
    // Written from a window up the history: appending it there would open a gap between the window
    // and today. The member wrote it, so they mean to see it, where it really is.
    if (!isAtTail.value) {
      await returnToLatest()
    } else if (!isMessageAlreadyListed(messages.value, newMessage)) {
      // The signal for this very message can arrive before this promise resolves, because the server
      // publishes inside the send and answers afterwards. That refetch has already put the message
      // in the list, so adding it again would count it twice.
      messages.value = mergeMessages(messages.value, [newMessage])
      totalMessages.value++
    }
  }

  // --- Edit, delete, react (#1245) ------------------------------------------------------------------

  /**
   * The server's copy lands where the message already is, with its « modifié » and its « Vu ». Errors
   * are left to the edit box, which stays open rather than losing what was typed.
   */
  async function editMessage(messageId, content) {
    const threadId = currentThreadId.value
    const message = await messageApi.updateMessage({ threadId, messageId, content })
    if (threadId === currentThreadId.value) {
      messages.value = mergeMessages(messages.value, [message])
      refreshQuotesOf([message])
    }
    refreshInboxAtOnce()
  }

  /** A tombstone in place: the row stays, so nobody's scroll position moves (#967). */
  async function deleteMessage(messageId) {
    const threadId = currentThreadId.value
    await messageApi.deleteMessage({ threadId, messageId })
    refreshInboxAtOnce()
    if (threadId !== currentThreadId.value) return
    const tombstones = []
    messages.value = messages.value.map((message) => {
      if (message.id !== messageId) return message
      const tombstone = { ...message, content: '', is_deleted: true, editable_content: undefined }
      tombstones.push(tombstone)
      return tombstone
    })
    refreshQuotesOf(tombstones)
  }

  function patchReactions(messageId, reactions) {
    messages.value = messages.value.map((message) =>
      message.id === messageId ? { ...message, reactions } : message
    )
  }

  const reactionToggle = createReactionToggle({
    findMessage: (messageId) => messages.value.find((message) => message.id === messageId),
    viewer: () => reactorFromProfile(useUserSecurityStore().userProfile),
    patchReactions,
    add: (messageId, emoji, threadId) => messageApi.addReaction({ threadId, messageId, emoji }),
    remove: (messageId, emoji, threadId) =>
      messageApi.removeReaction({ threadId, messageId, emoji }),
    onError: (e) => {
      console.error('Failed to toggle a reaction:', e)
      reactionError.value = chatActionErrorMessage(
        e,
        i18n.global.t('band_space_chat.error.reaction_failed')
      )
    }
  })

  function toggleReaction(messageId, emojiKey) {
    reactionError.value = null
    return reactionToggle.toggle(messageId, emojiKey, currentThreadId.value)
  }

  /**
   * A message of a conversation changed in place, by either of the two (#1245). The open conversation
   * re-reads the page holding it, quietly, and swaps in only what it already holds. No read and no
   * badge: none of it is new content.
   */
  const changedMessageIds = new Set()
  const messageChangeRefresh = createCoalescedCall({
    delayMs: MESSAGE_CHANGE_COALESCE_MS,
    call: () => refreshChangedMessages()
  })

  /** Without waiting for a burst to end. Never opened, there is no list to refresh. */
  const refreshInboxAtOnce = createOneAtATime(async () => {
    if (hasLoadedThreads.value) await loadThreads({ silent: true })
  })

  const inboxRefresh = createCoalescedCall({
    delayMs: MESSAGE_CHANGE_COALESCE_MS,
    call: refreshInboxAtOnce
  })

  /**
   * After a live signal: an inbox row previews the last message, a conversation's or a band's, which an
   * edit or a delete may have changed, and nothing else does.
   */
  function refreshInboxAfter(change) {
    if (hasLoadedThreads.value && (change === 'edit' || change === 'delete')) inboxRefresh.request()
  }

  function handleMessageChanged({ threadId, messageId, change }) {
    refreshInboxAfter(change)
    if (
      !threadId ||
      threadId !== currentThreadId.value ||
      !isShownOnScreen(messages.value, messageId, replyTarget.value?.id)
    ) {
      return
    }
    changedMessageIds.add(messageId)
    messageChangeRefresh.request()
  }

  /**
   * Re-reads each changed message through the window around it, which works in a window up the
   * history too (#1380), and swaps in the copies of what the pane holds. One window covers its
   * neighbours, so a burst of changes close together is one request.
   */
  async function refreshChangedMessages() {
    const threadId = currentThreadId.value
    const messageIds = [...changedMessageIds]
    changedMessageIds.clear()

    const refreshed = new Set()
    for (const messageId of messageIds) {
      const isShown = isShownOnScreen(messages.value, messageId, replyTarget.value?.id)
      if (refreshed.has(messageId) || !isShown) continue
      try {
        const page = await messageApi.getMessageWindow(threadId, { around: messageId })
        if (threadId !== currentThreadId.value) return
        const fetched = page.messages ?? []
        for (const message of fetched) refreshed.add(message.id)
        messages.value = withRefreshedHeld(
          messages.value,
          fetched,
          reactionToggle.pendingMessageIds()
        )
        refreshQuotesOf(fetched)
      } catch (e) {
        // The next load puts it right; a live refresh never turns a readable pane into an error.
        console.error('Failed to refresh a changed message:', e)
      }
    }
  }

  function getOtherParticipant(threadMeta) {
    const securityStore = useUserSecurityStore()
    const currentUsername = securityStore.user?.username

    const participants = threadMeta.thread.message_participants || []
    const other = participants.find((p) => p.participant.username !== currentUsername)

    return other?.participant || null
  }

  /**
   * A message landed somewhere in this user's threads (#989).
   *
   * The signal carries ids and nothing else, so what is on screen is refetched from the API rather
   * than patched from the payload: no message content travels over the hub.
   */
  async function handleIncomingMessage({ threadId, messageId }) {
    // Unless a load is on its way: asked for before the send, it would take the message off the screen.
    if ((await ownSends.claim(messageId)) && !isLoadingMessages.value) return
    if (!isForTheOpenConversation(threadId, currentThreadId.value)) {
      refreshInboxAndBadges()

      return
    }

    await refreshOpenConversation()
    // Their message has landed, so they are no longer writing it. Not on a reconnect, which resyncs
    // the same newest message and would hide somebody still writing the next one.
    if (threadId !== null) typists.forget(messages.value.at(-1)?.author?.id)
  }

  function refreshInboxAndBadges() {
    refreshInboxAtOnce()
    useNotificationStore().loadNotifications()
  }

  /** The message first (#1678): what follows is not waited for, or the next one would show later. */
  const refreshOpenConversation = createOneAtATime(async () => {
    const threadId = currentThreadId.value
    // An open channel is the band chat's to refetch and mark read (#1244).
    if (!threadId || isChannel(currentThread.value)) {
      refreshInboxAndBadges()

      return
    }
    // A window up the history: today's page has nowhere to go, the way down just grows (#1380).
    if (!isAtTail.value) {
      windowHasNewer.value = true
      refreshInboxAndBadges()

      return
    }

    isArrivalOnItsWay = true
    // Silent: the user did not ask for this refresh and the pane should not blink.
    followArrival(await loadMessages(threadId, { silent: true }))
  })

  /** The list is read after the mark, or it would say unread again. */
  async function followArrival(isOnScreen) {
    const hasMarked = isOnScreen && (await markLatestAsRead())
    if (hasMarked) refreshInboxAtOnce()
    else refreshInboxAndBadges()
  }

  // --- « X écrit… » in a direct conversation (#1242) ------------------------------------------------

  // The other participant while they write, as a list so the band chat's line reads it unchanged.
  const currentTypists = ref([])
  const typists = createTypistTracker({
    onChange: (userIds) => {
      currentTypists.value = userIds
    }
  })

  function handleTyping({ threadId, userId }) {
    if (threadId && threadId === currentThreadId.value) typists.seen(userId)
  }

  // Best effort: a lost signal only means nobody sees « écrit… » for three seconds.
  const typingNotifier = createTypingNotifier({
    send: () => {
      const threadId = currentThreadId.value
      if (!threadId) return false
      messageApi.sendTyping(threadId).catch(() => {})
      return true
    }
  })

  function notifyTyping() {
    typingNotifier.notify()
  }

  function forgetTyping() {
    typists.clear()
    typingNotifier.reset()
  }

  // --- « En ligne » in a direct conversation (#1246) ----------------------------------------------

  // The other participant while they have the conversation open, as a list like the band chat's.
  // Thread.vue runs the heartbeat, since it owns the page's lifecycle; the store holds the answer.
  const onlineUserIds = ref([])
  // One per page load: the server keeps somebody online while any of their tabs still beats.
  const presenceTab = crypto.randomUUID()
  // The conversation this page is beating for, null once it has left, so that a tab hidden past its
  // grace is not put back online by the other person's arrival.
  let presentInThreadId = null

  async function beatPresence(threadId) {
    presentInThreadId = threadId
    try {
      const online = await messageApi.beatPresence(threadId, presenceTab)
      if (presentInThreadId === threadId) onlineUserIds.value = online
    } catch (e) {
      if (!PRESENCE_REFUSED_STATUSES.includes(e?.status)) {
        // Anything else leaves the header as it was; the next heartbeat puts it right.
        console.error('Failed to send the conversation presence heartbeat:', e)
      } else if (presentInThreadId === threadId) {
        onlineUserIds.value = []
      }
    }
  }

  function leavePresence(threadId) {
    messageApi.leavePresence(threadId, presenceTab)
    if (presentInThreadId === threadId) presentInThreadId = null
    onlineUserIds.value = []
  }

  // The other person's arrival and a second tab of theirs can land together; one heartbeat answers both.
  const presenceRefresh = createCoalescedCall({
    delayMs: 500,
    call: () => {
      if (presentInThreadId) beatPresence(presentInThreadId)
    }
  })

  function handlePresence(threadId) {
    if (threadId && threadId === presentInThreadId) presenceRefresh.request()
  }

  /**
   * The other person read this conversation (#1243), so a « Vu » on screen may be stale. Refetched quietly,
   * once for a burst. Marked read only for what it brings: it can overtake the refresh of an arrival (#1683), or
   * the load that opens the conversation. Answering every read with a read is how two tabs feed each other.
   */
  function handleThreadRead(threadId) {
    if (threadId && threadId === currentThreadId.value) readReceiptRefresh.request()
  }

  const readReceiptRefresh = createCoalescedCall({
    delayMs: READ_RECEIPT_COALESCE_MS,
    call: async () => {
      if (await loadMessages(currentThreadId.value, { silent: true })) await markLatestAsRead()
    }
  })

  function forgetMessageState() {
    // Bumped so what is still loading lands nowhere: it would show in the next conversation, or be
    // marked read with nobody there to read it.
    ++messagesRequestId
    isLoadingMessages.value = false
    isSeeingLatest = false
    hasUncountedArrival = false
    isArrivalOnItsWay = false
    loadError.value = null
    forgetTyping()
    presenceRefresh.cancel()
    readReceiptRefresh.cancel()
    onlineUserIds.value = []
    reactionError.value = null
    reactionToggle.reset()
    changedMessageIds.clear()
    messageChangeRefresh.cancel()
    jumpError.value = null
    loadNewerError.value = null
    resetWindow()
  }

  function clearCurrentThread() {
    forgetMessageState()
    currentThreadId.value = null
    currentThreadMetaId.value = null
    messages.value = []
    totalMessages.value = 0
    loadOlderError.value = null
  }

  function reset() {
    forgetMessageState()
    inboxRefresh.cancel()
    threads.value = []
    messages.value = []
    currentThreadId.value = null
    currentThreadMetaId.value = null
  }

  return {
    threads: readonly(threads),
    messages: readonly(messages),
    currentThreadId: readonly(currentThreadId),
    currentThreadMetaId: readonly(currentThreadMetaId),
    isLoading: readonly(isLoading),
    hasLoadedThreads: readonly(hasLoadedThreads),
    haveThreadsFailed: readonly(haveThreadsFailed),
    isLoadingMessages: readonly(isLoadingMessages),
    loadError: readonly(loadError),
    isLoadingOlderMessages: readonly(isLoadingOlderMessages),
    loadOlderError: readonly(loadOlderError),
    totalMessages: readonly(totalMessages),
    hasOlderMessages,
    hasNewerMessages,
    isAtTail: readonly(isAtTail),
    isLoadingNewerMessages: readonly(isLoadingNewerMessages),
    loadNewerError: readonly(loadNewerError),
    jumpError: readonly(jumpError),
    focusRequest: readonly(focusRequest),
    replyTarget,
    reactionError: readonly(reactionError),
    orderedThreads,
    currentThread,
    loadThreads,
    selectThread,
    postMessage,
    postMessageInThread,
    loadOlderMessages,
    loadNewerMessages,
    jumpToMessage,
    dismissJumpError,
    returnToLatest,
    setSeeingLatest,
    startReply,
    cancelReply,
    handleIncomingMessage,
    handleTyping,
    handleThreadRead,
    handleMessageChanged,
    refreshInboxAfter,
    refreshInboxAtOnce,
    handlePresence,
    beatPresence,
    leavePresence,
    onlineUserIds: readonly(onlineUserIds),
    editMessage,
    deleteMessage,
    toggleReaction,
    notifyTyping,
    currentTypists: readonly(currentTypists),
    getOtherParticipant,
    clearCurrentThread,
    reset
  }
})
