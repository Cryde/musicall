import { defineStore } from 'pinia'
import { computed, readonly, ref } from 'vue'
import bandSpaceChatApi from '../../api/bandSpace/band-space-chat.js'
import bandSpaceTasksApi from '../../api/bandSpace/band-space-tasks.js'
import { i18n } from '../../i18n/index.js'
import { withAgendaAnswer } from '../../utils/chatAgendaCard.js'
import { createCardChangeLedger, holdsCard } from '../../utils/chatCardChanges.js'
import { holdsUnlistedPoll, withOpenPollChanged } from '../../utils/chatOpenPolls.js'
import { withPollChanged } from '../../utils/chatPoll.js'
import { createPollVoter } from '../../utils/chatPollVoter.js'
import { createReactionToggle, reactorFromProfile } from '../../utils/chatReactionToggle.js'
import { replyQuoteFromMessage, withQuotesRefreshed } from '../../utils/chatReply.js'
import { chatActionErrorMessage } from '../../utils/chatSendError.js'
import { taskAttachmentFor, withTaskStatus } from '../../utils/chatTaskCard.js'
import { createTypingNotifier, createTypistTracker } from '../../utils/chatTyping.js'
import {
  isHeld,
  isShownOnScreen,
  mayMergeNewestPage,
  paneAfterWindow,
  withRefreshedHeld
} from '../../utils/chatWindow.js'
import { createCoalescedCall } from '../../utils/coalescedCall.js'
import {
  hasOlderToLoad,
  knownTotal,
  mergeMessages,
  nextOlderPageToLoad,
  withNewestPage
} from '../../utils/messagePagination.js'
import {
  isForTheOpenConversation,
  MESSAGE_CHANGE_COALESCE_MS,
  READ_RECEIPT_COALESCE_MS
} from '../../utils/messageSignal.js'
import { createOneAtATime } from '../../utils/oneAtATime.js'
import { createOwnSends } from '../../utils/ownSends.js'
import { bandChatKey, unsentReplies } from '../../utils/unsentDrafts.js'
import { useMessageStore } from '../message/message.js'
import { useNotificationStore } from '../notification/notification.js'
import { useUserSecurityStore } from '../user/security.js'

/**
 * The band's conversation. Held oldest first, which is reading order, while the API answers newest
 * first so that page 1 is the newest page: every page is reversed on arrival.
 *
 * The pagination helpers are the ones the direct message thread already uses (#955). They key on
 * `@id` and `creation_datetime`, both of which a chat message carries, so nothing there needed
 * widening.
 */
export const useBandSpaceChatStore = defineStore('bandSpaceChat', () => {
  // Which space's conversation is held, which is how a live signal knows whether any of this is on
  // screen. BandChatPanel clears the store when it unmounts and whoever shows it keys it on the space
  // id, so leaving the chat or switching band empties it.
  const openBandSpaceId = ref(null)
  const messages = ref([])
  const totalMessages = ref(0)
  const isLoading = ref(false)
  const loadError = ref(null)
  const isLoadingOlder = ref(false)
  const loadOlderError = ref(null)
  const reactionError = ref(null)
  // The « infos importantes » bar (#969). Its own list rather than a filter over `messages`, because
  // a pinned message is usually far up the history and therefore not on the page the pane holds.
  const pinnedMessages = ref([])
  // The open polls bar (#1647), a list of its own for the same reason.
  const openPolls = ref([])
  // Which message has a pin call in flight, so its button can be disabled: a second click on
  // « Détacher » would otherwise come back 404 and toast something the member cannot act on.
  const pendingPinMessageId = ref(null)
  // Same idea for « créer une tâche » (#979), where a double click would create two tasks.
  const pendingTaskMessageId = ref(null)

  // Whether `messages` runs back from the newest message with no gap (#1039). It does, except after a
  // jump to a message far up the history, when the pane holds a window in the middle of it instead:
  // the page arithmetic then means nothing, reading on goes through the window endpoint in both
  // directions, and a live signal must not splice today's page into last March.
  const isAtTail = ref(true)
  const windowHasOlder = ref(false)
  const windowHasNewer = ref(false)
  const isLoadingNewer = ref(false)
  const loadNewerError = ref(null)
  const jumpError = ref(null)
  // The message a jump is fetching a window for, so a double click on « Aller au message » is one
  // request, and its button can say it is busy.
  const jumpingTo = ref(null)
  // What the list should scroll to and light up. A fresh object each time, so asking for the same
  // message twice still moves the pane.
  const focusRequest = ref(null)
  /**
   * The message the composer answers (#1377), as the quote the reply will carry. Kept through a failed
   * send, like the draft it belongs to, and dropped once the reply is out.
   */
  const replyTarget = computed(() => unsentReplies.read(bandChatKey(openBandSpaceId.value)))
  // Whether the newest message is under the reader's eyes, which the list says: anything else landing
  // has been seen by nobody, and waits as unread until it is. So does what a chat holds when it opens.
  let isSeeingLatest = false
  let hasUnread = true
  const ownSends = createOwnSends()

  const hasOlderMessages = computed(() =>
    isAtTail.value
      ? hasOlderToLoad(messages.value.length, totalMessages.value)
      : windowHasOlder.value
  )
  const hasNewerMessages = computed(() => !isAtTail.value && windowHasNewer.value)

  // Compared after the await of whatever fills or refreshes the pane: switching space remounts the view,
  // and a slow first page must not land on top of the space the member has already moved to. A page read
  // on from either end checks that end instead, see loadOlderMessages().
  let loadToken = 0
  // Of several jumps in a row, only the last one asked for may land.
  let lastJump = 0

  // What was changed from a card (#1547, #1550), put back on any read that left before it landed.
  const cardChanges = createCardChangeLedger()

  /** Every read of messages goes through these two, so none can bring back a card already changed. */
  async function readMessages(bandSpaceId, query) {
    const mark = cardChanges.mark()
    const response = await bandSpaceChatApi.getMessages(bandSpaceId, query)
    return { ...response, member: cardChanges.apply(response.member || [], mark) }
  }

  async function readWindow(bandSpaceId, anchor) {
    const mark = cardChanges.mark()
    const page = await bandSpaceChatApi.getMessageWindow(bandSpaceId, anchor)
    return { ...page, messages: cardChanges.apply(page.messages ?? [], mark) }
  }

  /**
   * Silent is a live signal refetching the newest page (#963): no spinner over a conversation that is
   * already readable, and a failure leaves what is on screen alone rather than replacing a working
   * pane with an error nobody asked for.
   *
   * It deliberately does **not** bump `loadToken`, it only reads the current one. Bumping it would
   * cancel a first load or a jump that is in flight, so a message arriving at the wrong moment would
   * silently throw away what the member just asked for.
   *
   * @returns {Promise<boolean>} whether its messages are on screen
   */
  async function loadMessages(bandSpaceId, { silent = false } = {}) {
    const token = silent ? loadToken : ++loadToken
    if (!silent) {
      openBandSpaceId.value = bandSpaceId
      isLoading.value = true
      loadError.value = null
      loadOlderError.value = null
    }

    try {
      const response = await readMessages(bandSpaceId)
      // A silent refetch is page 1, which only belongs in a pane that runs back from the newest
      // message: one that left for a window meanwhile must not have today spliced into it (#1039).
      if (token !== loadToken || !mayMergeNewestPage({ silent, isAtTail: isAtTail.value })) {
        return false
      }
      const newest = (response.member || []).reverse()
      refreshReplyTarget(newest)
      const hadOlder = hasOlderMessages.value
      // Merged unless messages are missing in between: one sent while this was in flight would otherwise be
      // wiped by a response that predates it.
      const pane = withNewestPage(messages.value, newest, isSeeingLatest)
      messages.value = pane.messages
      if (!pane.isAtTail) {
        applyWindow({ has_older: hadOlder, has_newer: true })

        return false
      }
      totalMessages.value = knownTotal(
        response.totalItems,
        totalMessages.value,
        messages.value.length
      )
      loadError.value = null
      if (!silent) recheckReplyTarget()

      return true
    } catch (e) {
      console.error('Failed to load the chat:', e)
      if (!silent && token === loadToken) {
        messages.value = []
        totalMessages.value = 0
        loadError.value = i18n.global.t('band_space_chat.error.load_messages')
      }

      return false
    } finally {
      if (!silent && token === loadToken) {
        isLoading.value = false
      }
    }
  }

  /**
   * Prepends the next page of history. The page to ask for is derived from how many messages are
   * held rather than from a counter, so it cannot drift.
   */
  async function loadOlderMessages(bandSpaceId) {
    if (isLoadingOlder.value || !hasOlderMessages.value) {
      return
    }

    // Asked for from the oldest message held, it only belongs above that one: a jump, even one already on its
    // way, or the chat left meanwhile, puts another first. What arrives below changes nothing (#1667).
    const oldestId = messages.value[0]?.id
    const stillBelongs = () =>
      bandSpaceId === openBandSpaceId.value && messages.value[0]?.id === oldestId
    isLoadingOlder.value = true
    loadOlderError.value = null

    try {
      if (!isAtTail.value) {
        const page = await readWindow(bandSpaceId, { before: oldestId })
        if (!stillBelongs()) return
        messages.value = mergeMessages(messages.value, page.messages ?? [])
        windowHasOlder.value = page.has_older

        return
      }

      const response = await readMessages(bandSpaceId, {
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
      console.error('Failed to load older chat messages:', e)
      if (stillBelongs()) {
        loadOlderError.value = i18n.global.t('band_space_chat.error.load_older')
      }
    } finally {
      isLoadingOlder.value = false
    }
  }

  /**
   * Reads on towards the present from a window (#1039). Reaching the newest message ends the window:
   * the pane is a contiguous tail again, so the page arithmetic and the live refetch apply once more. It
   * is marked read once the reader has gone down to it, see setSeeingLatest().
   */
  async function loadNewerMessages(bandSpaceId) {
    if (isLoadingNewer.value || !hasNewerMessages.value) {
      return
    }

    const newestId = messages.value.at(-1)?.id
    const stillBelongs = () =>
      bandSpaceId === openBandSpaceId.value && messages.value.at(-1)?.id === newestId
    isLoadingNewer.value = true
    loadNewerError.value = null

    try {
      const page = await readWindow(bandSpaceId, { after: newestId })
      if (!stillBelongs()) return
      messages.value = mergeMessages(messages.value, page.messages ?? [])
      applyWindow(page)
    } catch (e) {
      console.error('Failed to load newer chat messages:', e)
      if (stillBelongs()) {
        loadNewerError.value = i18n.global.t('band_space_chat.error.load_newer')
      }
    } finally {
      isLoadingNewer.value = false
    }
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
   * Shows one message in context, wherever it is (#1039): a pinned one, the one a mention points at,
   * a link to it. Already held, the pane just scrolls to it; otherwise the pane is replaced by a
   * window around it, which is what saves a pin from a year ago dozens of page loads.
   */
  async function jumpToMessage(bandSpaceId, messageId) {
    jumpError.value = null
    if (isHeld(messages.value, messageId)) {
      lastJump += 1
      jumpingTo.value = null
      focusRequest.value = { messageId }

      return
    }

    if (jumpingTo.value === messageId) {
      return
    }

    // The pane is taken over when the window lands, not before: what was loading still belongs there until
    // then, and a jump that fails has nothing to put back (#1667).
    const token = loadToken
    const jump = ++lastJump
    const isCurrent = () => token === loadToken && jump === lastJump
    jumpingTo.value = messageId
    try {
      const page = await readWindow(bandSpaceId, { around: messageId })
      if (!isCurrent()) return
      loadToken += 1
      messages.value = page.messages ?? []
      // The first load too, answered or not: this is what is shown instead.
      isLoading.value = false
      loadError.value = null
      loadOlderError.value = null
      loadNewerError.value = null
      applyWindow(page)
      focusRequest.value = { messageId }
    } catch (e) {
      console.error('Failed to jump to a chat message:', e)
      if (isCurrent()) {
        jumpError.value =
          e.status === 404
            ? i18n.global.t('band_space_chat.error.message_unavailable')
            : i18n.global.t('band_space_chat.error.jump_failed')
      }
    } finally {
      if (jumpingTo.value === messageId) {
        jumpingTo.value = null
      }
    }
  }

  function startReply(message) {
    unsentReplies.keep(bandChatKey(openBandSpaceId.value), replyQuoteFromMessage(message))
  }

  function cancelReply() {
    unsentReplies.forget(bandChatKey(openBandSpaceId.value))
  }

  function dismissJumpError() {
    jumpError.value = null
  }

  /** Back to the live end of the conversation from a window, as it is when the tab opens. */
  async function returnToLatest(bandSpaceId) {
    loadToken += 1
    messages.value = []
    // The list is mounted again by what follows, and would look for the message jumped to.
    focusRequest.value = null
    applyWindow({ has_older: false, has_newer: false, total_items: 0 })
    await loadMessages(bandSpaceId)
  }

  /**
   * Appends through the merge rather than pushing, so the message is de-duplicated by `@id`: the
   * sender's own signal can beat their own POST response back, because the server publishes inside the
   * send and answers afterwards, and the refetch it triggers has then already added it (#963).
   */
  async function deliver(bandSpaceId, post, replyToId = replyTarget.value?.id ?? null) {
    const message = await ownSends.track(post(replyToId))
    typingNotifier.reset()
    // Unless another message was picked meanwhile: that reply is still to be written.
    const replyKey = bandChatKey(bandSpaceId)
    if (unsentReplies.read(replyKey)?.id === replyToId) unsentReplies.forget(replyKey)
    // Sent, then left for another chat, which is the one on screen.
    if (bandSpaceId !== openBandSpaceId.value) return
    // Written from a window far up the history: appending it there would open a gap between the
    // window and today. The member wrote it, so they mean to see it, where it really is.
    if (!isAtTail.value) {
      await returnToLatest(bandSpaceId)

      return
    }
    const heldBefore = messages.value.length
    messages.value = mergeMessages(messages.value, [message])
    totalMessages.value += messages.value.length - heldBefore
  }

  function sendMessage(bandSpaceId, content, attachments = [], media = null) {
    return deliver(bandSpaceId, (replyToId) =>
      bandSpaceChatApi.postMessage(bandSpaceId, content, attachments, media, replyToId)
    )
  }

  /**
   * A poll answers the message picked to be answered, like any other message (#1644), unless it follows
   * another poll: « Proposer des dates » names that one itself (#1646).
   */
  async function sendPoll(bandSpaceId, question, poll, followedPollId) {
    await deliver(
      bandSpaceId,
      (replyToId) => bandSpaceChatApi.postPoll(bandSpaceId, question, poll, replyToId),
      followedPollId
    )
    openPollsRefresh.request()
  }

  async function loadPinnedMessages(bandSpaceId) {
    // Checked against the space on screen, not against the load token: switching band while this is in
    // flight must not hang another band's pins over the conversation now open, but the token moves on
    // every load and every jump (#1039), and BandChatPanel starts the list load right after this one, which
    // used to throw every first answer away and leave the bar hidden.
    try {
      const pinned = await bandSpaceChatApi.getPinnedMessages(bandSpaceId)
      if (openBandSpaceId.value === bandSpaceId) {
        pinnedMessages.value = pinned
      }
    } catch (e) {
      // The conversation itself is what the member came for, so a bar that cannot load stays hidden
      // rather than turning the pane into an error.
      console.error('Failed to load the pinned messages:', e)
    }
  }

  let lastOpenPollsRead = 0

  /** Checked and kept quiet as loadPinnedMessages() is. */
  async function loadOpenPolls(bandSpaceId) {
    const read = ++lastOpenPollsRead
    try {
      const polls = await bandSpaceChatApi.getOpenPolls(bandSpaceId)
      // Votes come in bursts, so a slow read may land after the one that followed it.
      if (openBandSpaceId.value === bandSpaceId && read === lastOpenPollsRead) {
        openPolls.value = polls
      }
    } catch (e) {
      console.error('Failed to load the open polls:', e)
    }
  }

  const openPollsRefresh = createCoalescedCall({
    delayMs: MESSAGE_CHANGE_COALESCE_MS,
    call: () => {
      if (openBandSpaceId.value) loadOpenPolls(openBandSpaceId.value)
    }
  })

  /**
   * Pin, then unpin. Both re-read the bar rather than splicing the answer into it: the server orders
   * by pin time and settles what a second member pinning the same message meant, so re-reading is the
   * only version that cannot disagree with it.
   *
   * Errors are rethrown, unlike the load above: the cap and the deletion grace period both answer 409
   * with a sentence the member needs to see.
   */
  async function pinMessage(bandSpaceId, messageId) {
    await runPinCall(bandSpaceId, messageId, () =>
      bandSpaceChatApi.pinMessage(bandSpaceId, messageId)
    )
  }

  async function unpinMessage(bandSpaceId, messageId) {
    await runPinCall(bandSpaceId, messageId, () =>
      bandSpaceChatApi.unpinMessage(bandSpaceId, messageId)
    )
  }

  async function runPinCall(bandSpaceId, messageId, call) {
    pendingPinMessageId.value = messageId
    const mark = cardChanges.mark()
    try {
      const [message] = cardChanges.apply([await call()], mark)
      replaceHeldMessage(message)
      await loadPinnedMessages(bandSpaceId)
    } finally {
      pendingPinMessageId.value = null
    }
  }

  /**
   * Refreshes a message already on screen, and only that: merging would *insert* one that is not,
   * which after unpinning something old would drop a message from last month into the pane as though
   * history had been loaded.
   */
  function replaceHeldMessage(updated) {
    const iri = updated?.['@id']
    if (!iri) {
      return
    }
    messages.value = messages.value.map((message) => (message['@id'] === iri ? updated : message))
  }

  // The tap itself is shared with a direct conversation (#1245), see createReactionToggle().
  const reactionToggle = createReactionToggle({
    findMessage: (messageId) => messages.value.find((message) => message.id === messageId),
    viewer: () => reactorFromProfile(useUserSecurityStore().userProfile),
    patchReactions,
    add: (messageId, emojiKey, bandSpaceId) =>
      bandSpaceChatApi.addReaction(bandSpaceId, messageId, emojiKey),
    remove: (messageId, emojiKey, bandSpaceId) =>
      bandSpaceChatApi.removeReaction(bandSpaceId, messageId, emojiKey),
    onError: (e) => {
      console.error('Failed to toggle a chat reaction:', e)
      reactionError.value = chatActionErrorMessage(
        e,
        i18n.global.t('band_space_chat.error.reaction_failed')
      )
    }
  })

  /** Adds or takes back the viewer's reaction, whichever way the pill is currently pointing (#968). */
  function toggleReaction(bandSpaceId, messageId, emojiKey) {
    reactionError.value = null
    return reactionToggle.toggle(messageId, emojiKey, bandSpaceId)
  }

  function patchReactions(messageId, reactions) {
    messages.value = messages.value.map((message) =>
      message.id === messageId ? { ...message, reactions } : message
    )
  }

  function showPoll(messageId, poll) {
    messages.value = withPollChanged(messages.value, messageId, () => poll)
    openPolls.value = withOpenPollChanged(openPolls.value, messageId, poll)
  }

  /** Chooses an answer of a poll or takes it back (#1644). A refusal is rethrown for the card to word. */
  const votePoll = createPollVoter({
    findPoll: (messageId) => messages.value.find((message) => message.id === messageId)?.poll,
    showPoll,
    viewerId: () => useUserSecurityStore().userProfile?.id,
    send: (...answer) =>
      bandSpaceChatApi.putPollVotes(...answer).catch((e) => {
        // The vote is put back only while its poll is on screen, and the bar lists it wherever the pane is.
        openPollsRefresh.request()
        throw e
      }),
    changes: cardChanges
  })

  /** Shows the poll a write answers with, which the server may have read before a vote still on its way there. */
  async function changePoll(messageId, post) {
    const mark = cardChanges.mark()
    const [message] = cardChanges.apply([await post()], mark)
    showPoll(messageId, message.poll)
  }

  /** @param {{label: string}|{slot: object}} option */
  function addPollOption(bandSpaceId, messageId, option) {
    return changePoll(messageId, () =>
      bandSpaceChatApi.postPollOption(bandSpaceId, messageId, option)
    )
  }

  /** Shows the hidden results of a poll to everybody (#1646), the poll staying open. */
  function showPollResults(bandSpaceId, messageId) {
    return changePoll(messageId, () => bandSpaceChatApi.postPollShowResults(bandSpaceId, messageId))
  }

  /**
   * Closes a poll for good (#1645): its card folds from the answer, and the result, a message of its own, is
   * read without waiting for its signal. A refusal is rethrown for the card to word, and the poll re-read:
   * somebody else may have closed it first.
   *
   * @param {object} [keptSlots] what a date poll puts in the agenda, from keptSlotsFromDraft() (#1646)
   */
  async function closePoll(bandSpaceId, messageId, keptSlots) {
    let poll
    try {
      poll = (await bandSpaceChatApi.postPollClose(bandSpaceId, messageId, keptSlots)).poll
    } catch (e) {
      handleMessageChanged({ bandSpaceId, messageId, change: 'poll' })
      throw e
    }
    applyCardChange(`poll-close:${messageId}`, (list) =>
      withPollChanged(list, messageId, () => poll)
    )
    openPolls.value = withOpenPollChanged(openPolls.value, messageId, poll)
    if (bandSpaceId === openBandSpaceId.value) {
      await loadMessages(bandSpaceId, { silent: true })
    }
  }

  /**
   * Rewrites one message the member already sent (#966).
   *
   * Merged rather than spliced: the helper matches on `@id` and keeps the position, so the copy the
   * server answers with lands exactly where the conversation already holds it, with its re-rendered
   * content and its edit date. The count is untouched, because an edit adds nothing.
   *
   * No shared saving flag: an edit is per message and the row that opened it owns its own, the way
   * the task comment thread does. Errors are left to it too, since the box stays open on a failure
   * rather than losing what was typed.
   */
  async function editMessage(bandSpaceId, messageId, content) {
    const message = await bandSpaceChatApi.updateMessage(bandSpaceId, messageId, content)
    useMessageStore().refreshInboxAtOnce()
    // Another band's chat was opened meanwhile: this message is not one of its own.
    if (bandSpaceId !== openBandSpaceId.value) return
    messages.value = mergeMessages(messages.value, [message])
    refreshQuotesOf([message])
  }

  /**
   * Turns the message into a tombstone in place rather than refetching the page (#967).
   *
   * The server answers 204 and keeps the row, so the only thing that changes is these fields.
   * Dropping it from the list instead would take the message out from under everyone else's scroll
   * position until their next refetch put it back.
   */
  async function deleteMessage(bandSpaceId, messageId) {
    await bandSpaceChatApi.deleteMessage(bandSpaceId, messageId)
    const tombstones = []
    messages.value = messages.value.map((message) => {
      if (message.id !== messageId) return message
      const tombstone = { ...message, content: '', poll: null, poll_result: null, is_deleted: true }
      tombstones.push(tombstone)
      return tombstone
    })
    refreshQuotesOf(tombstones)
    openPolls.value = withOpenPollChanged(openPolls.value, messageId, null)
    useMessageStore().refreshInboxAtOnce()
  }

  /**
   * The quotes on screen and the banner follow what they answer (#1377): a reply cannot be sent to a
   * deleted message, so the banner goes rather than leading to a refused send.
   */
  function refreshQuotesOf(answered) {
    messages.value = withQuotesRefreshed(messages.value, answered)
    refreshReplyTarget(answered)
  }

  function refreshReplyTarget(answered) {
    if (!replyTarget.value) return
    const target = answered.find((message) => message.id === replyTarget.value.id)
    if (target?.is_deleted) cancelReply()
    else if (target) startReply(target)
  }

  /** A reply kept while its chat was closed: nobody said if its message was deleted since. */
  function recheckReplyTarget() {
    if (!replyTarget.value || isHeld(messages.value, replyTarget.value.id)) return
    changedMessageIds.add(replyTarget.value.id)
    messageChangeRefresh.request()
  }

  /**
   * Turns a message into a task (#979).
   *
   * The card is added to the message here rather than by refetching the page: the server wrote
   * exactly this row, label included, because an attachment snapshots its target's title and the
   * title is the one the task was just given. Errors are rethrown, like the pin ones: the cap and
   * the deletion grace period both answer 409 with a sentence the member needs to read.
   */
  async function createTaskFromMessage(bandSpaceId, messageId) {
    pendingTaskMessageId.value = messageId
    try {
      const task = await bandSpaceChatApi.createTaskFromMessage(bandSpaceId, messageId)
      const card = taskAttachmentFor(task)
      messages.value = messages.value.map((message) =>
        message.id === messageId
          ? { ...message, attachments: [...(message.attachments ?? []), card] }
          : message
      )

      return task
    } finally {
      pendingTaskMessageId.value = null
    }
  }

  /**
   * The badge lives on the notification payload rather than in this
   * store, because the sidebar shows it from every other module too, so clearing it means refreshing
   * that payload, the same shape the direct message store uses after marking a thread read.
   */
  async function markAsRead(bandSpaceId) {
    hasUnread = false
    try {
      await bandSpaceChatApi.markAsRead(bandSpaceId)
      await useNotificationStore().loadNotifications()
    } catch (e) {
      // Tried again the next time they see the newest message.
      if (bandSpaceId === openBandSpaceId.value) hasUnread = true
      console.error('Failed to mark the chat as read:', e)
    }
  }

  /** What a chat opens on, or came while the reader was higher up or away, is read once they are at the newest message. */
  async function setSeeingLatest(isSeeing) {
    isSeeingLatest = isSeeing
    if (isSeeing && hasUnread) await markAsRead(openBandSpaceId.value)
  }

  /**
   * A message landed in one of this member's channels (#963).
   *
   * The signal carries ids and nothing else, so what is on screen is refetched from the API rather
   * than patched from the payload: no message content travels over the hub. A null space is a
   * reconnect, which means the conversation on screen, whichever it is, is stale.
   */
  async function handleIncomingMessage({ bandSpaceId, messageId }) {
    if (await ownSends.claim(messageId)) return
    const openId = openBandSpaceId.value
    if (!isForTheOpenConversation(bandSpaceId, openId)) {
      // None of this conversation is on screen, so the sidebar badge is the whole of the update.
      useNotificationStore().loadNotifications()

      return
    }

    // A reconnect: a pin or an unpin missed while the stream was down left the bar stale, and the
    // bar is its own list, which the refetch below does not touch (#1056).
    if (bandSpaceId === null) {
      loadPinnedMessages(openId)
      openPollsRefresh.request()
    }

    await refreshOpenChat()
    // A real arrival only: a reconnect resyncs the same newest message, whose author may be writing again.
    if (bandSpaceId !== null) forgetTypistOf(messages.value.at(-1))
  }

  /**
   * The message first (#1678): what follows is not waited for, or the next one would show later. One of the
   * two at the end: markAsRead() refreshes the badge itself.
   */
  const refreshOpenChat = createOneAtATime(async () => {
    const openId = openBandSpaceId.value
    const isOnScreen =
      openId !== null && isAtTail.value && (await loadMessages(openId, { silent: true }))
    // Checked after the refetch: the member can leave while it is in flight, and marking the chat read then
    // would clear the badge for a message nobody saw.
    if (openId === null || openBandSpaceId.value !== openId) {
      useNotificationStore().loadNotifications()

      return
    }

    // Reading a window far up the history, maybe since that refetch: splicing today's page into it would
    // break the pane, so the message waits behind « Revenir aux messages récents » and the badge counts it.
    if (!isAtTail.value) windowHasNewer.value = true
    // Up there it may be a poll: the signal does not say, and the message is not loaded.
    if (!isAtTail.value || holdsUnlistedPoll(messages.value, openPolls.value)) {
      openPollsRefresh.request()
    }
    if (isOnScreen && isSeeingLatest) {
      markAsRead(openId)
    } else {
      hasUnread = true
      useNotificationStore().loadNotifications()
    }
  })

  const readReceiptRefresh = createCoalescedCall({
    delayMs: READ_RECEIPT_COALESCE_MS,
    call: async () => {
      const openId = openBandSpaceId.value
      // The « Vu par » line sits under the newest message, which a window up the history does not hold.
      if (!openId || !isAtTail.value) return
      const isOnScreen = await loadMessages(openId, { silent: true })
      // Only what a refresh that failed left unread, or two members would answer each other's reads.
      if (isOnScreen && isSeeingLatest && hasUnread) markAsRead(openId)
    }
  })

  /**
   * Another member read one of this member's channels (#977), so the « Vu par » on screen may be
   * stale.
   *
   * Only the newest page is refetched, because the line is drawn under the last message and the last
   * message is always on it. No badge refresh: somebody else reading changes nothing that is unread for us.
   */
  function handleChatRead(bandSpaceId) {
    if (bandSpaceId && bandSpaceId === openBandSpaceId.value) {
      readReceiptRefresh.request()
    }
  }

  // What the next refresh has to re-read. Plain rather than reactive: nothing renders them.
  const changedMessageIds = new Set()
  let pinnedBarIsStale = false

  const messageChangeRefresh = createCoalescedCall({
    delayMs: MESSAGE_CHANGE_COALESCE_MS,
    call: () => refreshChangedMessages()
  })

  /**
   * A message changed in place (#1056): somebody reacted, voted, edited, deleted, pinned or unpinned.
   *
   * Only what is on screen is refreshed, and nothing else happens: no markAsRead() and no badge
   * refresh, since none of this is new content. The member's own action comes back here too, which
   * costs one refetch and cannot undo a tap still in flight, see withRefreshedHeld().
   */
  function handleMessageChanged({ bandSpaceId, messageId, change }) {
    if (!bandSpaceId || bandSpaceId !== openBandSpaceId.value) {
      return
    }
    // The bar is its own list: a pin moves it, and an edit or a delete changes a line of it.
    if (change === 'pin' || pinnedMessages.value.some((pinned) => pinned.id === messageId)) {
      pinnedBarIsStale = true
    }
    const isListedPoll = openPolls.value.some((openPoll) => openPoll.message_id === messageId)
    if (change === 'poll' || (change === 'delete' && isListedPoll)) {
      openPollsRefresh.request()
    }
    if (isShownOnScreen(messages.value, messageId, replyTarget.value?.id)) {
      changedMessageIds.add(messageId)
    }
    if (changedMessageIds.size > 0 || pinnedBarIsStale) {
      messageChangeRefresh.request()
    }
  }

  /**
   * The agenda (#1547) or the tasks (#1550) moved: every card of that kind on screen may be stale, so
   * the messages carrying one are re-read the way a changed message is. Already coalesced by the
   * caller.
   */
  function refreshCards(kind) {
    for (const message of messages.value) {
      if (holdsCard(message, kind)) changedMessageIds.add(message.id)
    }
    if (changedMessageIds.size > 0) {
      messageChangeRefresh.cancel()
      refreshChangedMessages()
    }
  }

  /** A change made from a card shows at once on every card of the same thing. */
  function applyCardChange(key, change) {
    cardChanges.record(key, change)
    messages.value = change(messages.value)
  }

  function applyAgendaAnswer({ entryId, occurrenceDate, availability }) {
    applyCardChange(`agenda:${entryId}@${occurrenceDate}`, (list) =>
      withAgendaAnswer(list, entryId, occurrenceDate, availability)
    )
  }

  /**
   * A status picked on a task card (#1550), through the board's own write path with no positions: the
   * task goes to the end of its new column, as the board's « Déplacer vers » does, and keeps every
   * other field. Errors are rethrown for the card to word.
   */
  async function changeTaskStatus(bandSpaceId, taskId, status) {
    await bandSpaceTasksApi.moveTask(bandSpaceId, taskId, status, [])
    applyCardChange(`task:${taskId}`, (list) => withTaskStatus(list, taskId, status))
  }

  /**
   * Re-reads each changed message through the window around it, which also works for one far up the
   * history (#1039), and swaps in the copies of what the pane holds. One window covers its
   * neighbours, so a burst of changes close together is one request.
   */
  async function refreshChangedMessages() {
    const bandSpaceId = openBandSpaceId.value
    const messageIds = [...changedMessageIds]
    const refreshPinnedBar = pinnedBarIsStale
    changedMessageIds.clear()
    pinnedBarIsStale = false
    if (!bandSpaceId) {
      return
    }

    const token = loadToken
    const refreshed = new Set()
    for (const messageId of messageIds) {
      const isShown = isShownOnScreen(messages.value, messageId, replyTarget.value?.id)
      if (refreshed.has(messageId) || !isShown) {
        continue
      }
      try {
        const page = await readWindow(bandSpaceId, { around: messageId })
        // The bar below is still to be read: it does not depend on the messages shown.
        if (token !== loadToken) break
        const fetched = page.messages ?? []
        for (const message of fetched) {
          refreshed.add(message.id)
        }
        messages.value = withRefreshedHeld(
          messages.value,
          fetched,
          reactionToggle.pendingMessageIds()
        )
        refreshQuotesOf(fetched)
      } catch (e) {
        // The next load puts it right; a live refresh must never turn a readable pane into an error.
        console.error('Failed to refresh a changed chat message:', e)
      }
    }
    if (refreshPinnedBar) {
      await loadPinnedMessages(bandSpaceId)
    }
  }

  // --- « X écrit… » (#1040) ------------------------------------------------------------------------

  // Who is writing, by user id, in the order they started. Each fades on its own, with no stop signal.
  const currentTypists = ref([])
  const typists = createTypistTracker({
    onChange: (userIds) => {
      currentTypists.value = userIds
    }
  })

  function handleTyping({ bandSpaceId, userId }) {
    if (!bandSpaceId || bandSpaceId !== openBandSpaceId.value) {
      return
    }
    typists.seen(userId)
  }

  function stopTyping() {
    typists.clear()
  }

  /** Their message has landed, so they are no longer writing it. */
  function forgetTypistOf(message) {
    if (message?.author_id) typists.forget(message.author_id)
  }

  // Best effort: a lost signal only means nobody sees « écrit… » for three seconds.
  const typingNotifier = createTypingNotifier({
    send: () => {
      if (!openBandSpaceId.value) return false
      bandSpaceChatApi.sendTyping(openBandSpaceId.value).catch(() => {})
      return true
    }
  })

  function notifyTyping() {
    typingNotifier.notify()
  }

  // --- « En ligne » (#1040) --------------------------------------------------------------------------

  // The other members with the chat open, as the last heartbeat answered. BandChatPanel runs the
  // heartbeat, since it owns the chat's lifecycle (shown, hidden, left); the store only holds the answer.
  const onlineUserIds = ref([])
  // One per page load: the server keeps a member online while any of their tabs still beats.
  const presenceTab = crypto.randomUUID()
  // The space this page is beating for, null once it has left: a tab hidden past its grace must not
  // be put back online by somebody else's arrival.
  let presentInBandSpaceId = null

  async function beatPresence(bandSpaceId) {
    presentInBandSpaceId = bandSpaceId
    try {
      const online = await bandSpaceChatApi.beatPresence(bandSpaceId, presenceTab)
      if (presentInBandSpaceId === bandSpaceId) onlineUserIds.value = online
    } catch (e) {
      // A heartbeat that fails leaves the line as it was; the next one puts it right.
      console.error('Failed to send the chat presence heartbeat:', e)
    }
  }

  function leavePresence(bandSpaceId) {
    bandSpaceChatApi.leavePresence(bandSpaceId, presenceTab)
    if (presentInBandSpaceId === bandSpaceId) presentInBandSpaceId = null
    onlineUserIds.value = []
  }

  // One arrival makes every open chat of the band ask again at once; gathered so a band arriving for
  // rehearsal is one heartbeat each rather than one per bandmate.
  const presenceRefresh = createCoalescedCall({
    delayMs: 500,
    call: () => {
      if (presentInBandSpaceId) beatPresence(presentInBandSpaceId)
    }
  })

  function handlePresence(bandSpaceId) {
    if (bandSpaceId && bandSpaceId === presentInBandSpaceId) presenceRefresh.request()
  }

  function clear() {
    isSeeingLatest = false
    hasUnread = true
    presenceRefresh.cancel()
    onlineUserIds.value = []
    stopTyping()
    typingNotifier.reset()
    // A refetch gathered for the pane being left would otherwise land in whatever is opened next.
    readReceiptRefresh.cancel()
    messageChangeRefresh.cancel()
    openPollsRefresh.cancel()
    changedMessageIds.clear()
    pinnedBarIsStale = false
    cardChanges.clear()
    // Bumped so nothing already in flight lands in a pane the member has left, a silent refresh
    // included. BandChatPanel clears on unmount, which is the one moment a response has nowhere to go.
    loadToken += 1
    openBandSpaceId.value = null
    messages.value = []
    totalMessages.value = 0
    isLoading.value = false
    loadError.value = null
    isLoadingOlder.value = false
    loadOlderError.value = null
    reactionError.value = null
    reactionToggle.reset()
    pinnedMessages.value = []
    openPolls.value = []
    pendingPinMessageId.value = null
    pendingTaskMessageId.value = null
    isAtTail.value = true
    windowHasOlder.value = false
    windowHasNewer.value = false
    isLoadingNewer.value = false
    loadNewerError.value = null
    jumpError.value = null
    jumpingTo.value = null
    focusRequest.value = null
  }

  return {
    messages: readonly(messages),
    totalMessages: readonly(totalMessages),
    isLoading: readonly(isLoading),
    loadError: readonly(loadError),
    isLoadingOlder: readonly(isLoadingOlder),
    loadOlderError: readonly(loadOlderError),
    reactionError: readonly(reactionError),
    pinnedMessages: readonly(pinnedMessages),
    openPolls: readonly(openPolls),
    pendingPinMessageId: readonly(pendingPinMessageId),
    pendingTaskMessageId: readonly(pendingTaskMessageId),
    isAtTail: readonly(isAtTail),
    isLoadingNewer: readonly(isLoadingNewer),
    loadNewerError: readonly(loadNewerError),
    jumpError: readonly(jumpError),
    jumpingTo: readonly(jumpingTo),
    focusRequest: readonly(focusRequest),
    replyTarget,
    hasOlderMessages,
    hasNewerMessages,
    loadMessages,
    loadOlderMessages,
    loadNewerMessages,
    jumpToMessage,
    dismissJumpError,
    returnToLatest,
    loadPinnedMessages,
    loadOpenPolls,
    pinMessage,
    unpinMessage,
    sendMessage,
    sendPoll,
    votePoll,
    addPollOption,
    showPollResults,
    closePoll,
    startReply,
    cancelReply,
    toggleReaction,
    editMessage,
    deleteMessage,
    createTaskFromMessage,
    setSeeingLatest,
    handleIncomingMessage,
    handleChatRead,
    handleMessageChanged,
    refreshCards,
    applyAgendaAnswer,
    changeTaskStatus,
    handleTyping,
    handlePresence,
    beatPresence,
    leavePresence,
    onlineUserIds: readonly(onlineUserIds),
    notifyTyping,
    currentTypists: readonly(currentTypists),
    clear
  }
})
