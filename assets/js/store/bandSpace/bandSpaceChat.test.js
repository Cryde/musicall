import '../browserGlobals.testHelper.js'
import assert from 'node:assert/strict'
import { afterEach, beforeEach, describe, it, mock } from 'node:test'
import { createPinia, setActivePinia } from 'pinia'
import bandSpaceChatApi from '../../api/bandSpace/band-space-chat.js'
import { settled } from '../../composables/mountComposable.testHelper.js'
import { chosenOptionIds, pollResultOf } from '../../utils/chatPoll.js'
import {
  closedPollWith,
  datePollWith,
  LEA,
  MAX,
  openPollOf,
  pollOption,
  pollWith,
  slotOption
} from '../../utils/chatPoll.testHelper.js'
import { clearUnsentDrafts } from '../../utils/unsentDrafts.js'
import { useMessageStore } from '../message/message.js'
import { useNotificationStore } from '../notification/notification.js'
import { useUserSecurityStore } from '../user/security.js'
import { useBandSpaceChatStore } from './bandSpaceChat.js'

const SPACE_ID = 'space-1'

const messageOf = (id, overrides = {}) => ({
  '@id': `/messages/${id}`,
  id,
  author_id: LEA.id,
  author_display_name: LEA.display_name,
  content: id,
  creation_datetime: '2026-12-27T10:00:00+00:00',
  reply_to: null,
  poll: null,
  poll_result: null,
  ...overrides
})
const pollMessage = (...options) => messageOf('m1', { poll: pollWith(options) })

describe('a poll in the band chat (#1644)', () => {
  let store

  beforeEach(async () => {
    setActivePinia(createPinia())
    clearUnsentDrafts()
    // Read only on the store, and its own load asks for a session.
    Object.defineProperty(useUserSecurityStore(), 'userProfile', { value: { id: MAX.id } })
    store = useBandSpaceChatStore()
    mock.method(bandSpaceChatApi, 'getOpenPolls', async () => [])
    await show(pollMessage(pollOption('a', [LEA]), pollOption('b')))
  })

  afterEach(() => {
    store.clear()
    mock.restoreAll()
  })

  function show(...messages) {
    mock.method(bandSpaceChatApi, 'getMessages', async () => ({
      member: messages,
      totalItems: messages.length
    }))
    return store.loadMessages(SPACE_ID)
  }

  const shownPoll = () => store.messages[0].poll

  /** A re-read is grouped, and not awaited by whoever asked for it. */
  async function letTheRereadLand() {
    mock.timers.tick(1000)
    await new Promise(setImmediate)
  }

  it('keeps the vote on a page read before the server had it', async () => {
    const voted = Promise.withResolvers()
    mock.method(bandSpaceChatApi, 'putPollVotes', () => voted.promise)
    const vote = store.votePoll(SPACE_ID, 'm1', 'a')

    // A live refetch answers with the poll as it was, the vote still on its way.
    await store.loadMessages(SPACE_ID, { silent: true })
    assert.deepEqual(chosenOptionIds(shownPoll()), ['a'])
    assert.deepEqual(shownPoll().options[0].voters, [LEA, MAX])

    // Another leaves before the vote lands, and answers after.
    const lateRead = Promise.withResolvers()
    mock.method(bandSpaceChatApi, 'getMessages', () => lateRead.promise)
    const refetch = store.loadMessages(SPACE_ID, { silent: true })
    voted.resolve(pollMessage(pollOption('a', [MAX, LEA]), pollOption('b')))
    await vote
    lateRead.resolve({ member: [pollMessage(pollOption('a', [LEA]), pollOption('b'))] })
    await refetch

    assert.deepEqual(chosenOptionIds(shownPoll()), ['a'])
    assert.equal(shownPoll().options[0].vote_count, 2)
  })

  it('puts the vote back and says why when it is refused', async () => {
    mock.method(bandSpaceChatApi, 'putPollVotes', async () => {
      throw new Error('Ce sondage est clôturé')
    })

    await assert.rejects(store.votePoll(SPACE_ID, 'm1', 'a'), /clôturé/)

    assert.deepEqual(shownPoll().options, [pollOption('a', [LEA]), pollOption('b')])
    assert.deepEqual(shownPoll().answered, [LEA])
  })

  it('shows an added answer without losing a vote still on its way', async () => {
    mock.method(bandSpaceChatApi, 'putPollVotes', () => new Promise(() => {}))
    const added = pollOption('c', [], { added_by: MAX })
    const add = mock.method(bandSpaceChatApi, 'postPollOption', async () =>
      pollMessage(pollOption('a', [LEA]), pollOption('b'), added)
    )
    store.votePoll(SPACE_ID, 'm1', 'b')

    await store.addPollOption(SPACE_ID, 'm1', { label: 'c' })

    assert.deepEqual(add.mock.calls[0].arguments, [SPACE_ID, 'm1', { label: 'c' }])
    assert.deepEqual(chosenOptionIds(shownPoll()), ['b'])
    assert.deepEqual(shownPoll().options[2], added)
  })

  it('keeps a vote still on its way when its message is pinned', async () => {
    mock.method(bandSpaceChatApi, 'putPollVotes', () => new Promise(() => {}))
    mock.method(bandSpaceChatApi, 'getPinnedMessages', async () => [])
    mock.method(bandSpaceChatApi, 'pinMessage', async () => ({
      ...pollMessage(pollOption('a', [LEA]), pollOption('b')),
      is_pinned: true
    }))
    store.votePoll(SPACE_ID, 'm1', 'b')

    await store.pinMessage(SPACE_ID, 'm1')

    assert.equal(store.messages[0].is_pinned, true)
    assert.deepEqual(chosenOptionIds(shownPoll()), ['b'])
  })

  it('leaves the conversation with the message it was asked in', async () => {
    mock.method(bandSpaceChatApi, 'deleteMessage', async () => {})

    await store.deleteMessage(SPACE_ID, 'm1')

    assert.equal(shownPoll(), null)
    assert.equal(store.messages[0].is_deleted, true)
  })

  it('answers the message picked to be answered, as a text does', async () => {
    const asked = messageOf('m2', { poll: pollWith([pollOption('x'), pollOption('y')]) })
    const post = mock.method(bandSpaceChatApi, 'postPoll', async () => asked)
    const poll = { kind: 'question', options: ['x', 'y'] }
    store.startReply(store.messages[0])

    await store.sendPoll(SPACE_ID, 'Laquelle ?', poll)

    assert.deepEqual(post.mock.calls[0].arguments, [SPACE_ID, 'Laquelle ?', poll, 'm1'])
    assert.equal(store.replyTarget, null)
    assert.deepEqual(
      store.messages.map((message) => message.id),
      ['m1', 'm2']
    )
  })

  it('answers the poll it follows, and leaves the reply being written alone (#1646)', async () => {
    const dates = messageOf('m3', { poll: datePollWith([slotOption('x'), slotOption('y')]) })
    const post = mock.method(bandSpaceChatApi, 'postPoll', async () => dates)
    store.startReply(messageOf('m2'))
    const replyTarget = store.replyTarget

    await store.sendPoll(SPACE_ID, 'Répétition', { kind: 'dates' }, 'm1')

    assert.equal(post.mock.calls[0].arguments[3], 'm1')
    assert.deepEqual(store.replyTarget, replyTarget)
  })

  it('shows the hidden results without losing a vote still on its way (#1646)', async () => {
    const hidden = { vote_count: null, voters: null }
    await show(messageOf('m1', { poll: datePollWith([slotOption('a', [], {}, hidden)]) }))
    mock.method(bandSpaceChatApi, 'putPollVotes', () => new Promise(() => {}))
    const showResults = mock.method(bandSpaceChatApi, 'postPollShowResults', async () =>
      messageOf('m1', { poll: datePollWith([slotOption('a', [LEA])]) })
    )
    store.votePoll(SPACE_ID, 'm1', 'a')

    await store.showPollResults(SPACE_ID, 'm1')

    assert.deepEqual(showResults.mock.calls[0].arguments, [SPACE_ID, 'm1'])
    assert.deepEqual(shownPoll().options[0], slotOption('a', [LEA, MAX]))
  })

  describe('closed (#1645)', () => {
    const closedMessage = messageOf('m1', {
      poll: closedPollWith([pollOption('a', [LEA]), pollOption('b')])
    })
    const resultMessage = messageOf('m2', {
      content: 'Résultat : a, 1 voix sur 3',
      creation_datetime: '2026-12-27T12:00:00+00:00',
      reply_to: { id: 'm1', excerpt: 'Quelle chanson ?', is_deleted: false },
      poll_result: { message_id: 'm1', question: 'Quelle chanson ?' }
    })
    const deletedMessage = messageOf('m1', { content: '', is_deleted: true })

    const closing = () => mock.method(bandSpaceChatApi, 'postPollClose', async () => closedMessage)

    /** What a signal about a message in place, or a refusal, makes the store re-read. */
    function rereading(...messages) {
      mock.timers.enable({ apis: ['setTimeout'] })
      return mock.method(bandSpaceChatApi, 'getMessageWindow', async () => ({ messages }))
    }

    afterEach(() => mock.timers.reset())

    it('folds the poll, even on a page read before, and brings its result', async () => {
      const lateRead = Promise.withResolvers()
      mock.method(bandSpaceChatApi, 'getMessages', () => lateRead.promise)
      const refetch = store.loadMessages(SPACE_ID, { silent: true })
      const close = closing()
      mock.method(bandSpaceChatApi, 'getMessages', async () => ({
        member: [resultMessage, closedMessage],
        totalItems: 2
      }))

      await store.closePoll(SPACE_ID, 'm1')

      assert.deepEqual(close.mock.calls[0].arguments, [SPACE_ID, 'm1', undefined])
      assert.deepEqual(shownPoll(), closedMessage.poll)
      assert.deepEqual(store.messages[1], resultMessage)

      lateRead.resolve({ member: [pollMessage(pollOption('a', [LEA]), pollOption('b'))] })
      await refetch
      assert.deepEqual(shownPoll(), closedMessage.poll)
    })

    it('names the slots to put in the agenda (#1646)', async () => {
      const close = closing()
      mock.method(bandSpaceChatApi, 'getMessages', async () => ({ member: [closedMessage] }))
      const keptSlots = { option_ids: ['a'], title: 'Répétition', location: null }

      await store.closePoll(SPACE_ID, 'm1', keptSlots)

      assert.deepEqual(close.mock.calls[0].arguments, [SPACE_ID, 'm1', keptSlots])
    })

    it('brings nothing into the conversation of another space, opened meanwhile', async () => {
      const closed = Promise.withResolvers()
      mock.method(bandSpaceChatApi, 'postPollClose', () => closed.promise)
      const close = store.closePoll(SPACE_ID, 'm1')
      const otherMessage = messageOf('other')
      mock.method(bandSpaceChatApi, 'getMessages', async (bandSpaceId) => ({
        member: bandSpaceId === SPACE_ID ? [resultMessage, closedMessage] : [otherMessage]
      }))
      store.clear()
      await store.loadMessages('another-space')

      closed.resolve(closedMessage)
      await close

      assert.deepEqual(store.messages, [otherMessage])
    })

    it('is not opened again by the answer to a vote cast just before', async () => {
      const voted = Promise.withResolvers()
      mock.method(bandSpaceChatApi, 'putPollVotes', () => voted.promise)
      closing()
      mock.method(bandSpaceChatApi, 'getMessages', async () => ({ member: [closedMessage] }))
      const vote = store.votePoll(SPACE_ID, 'm1', 'b')
      await store.closePoll(SPACE_ID, 'm1')

      voted.resolve(pollMessage(pollOption('a', [LEA]), pollOption('b', [MAX])))
      await vote

      assert.deepEqual(shownPoll(), closedMessage.poll)
    })

    it('is re-read when the server refuses, somebody else having closed it first', async () => {
      const reread = rereading(closedMessage)
      mock.method(bandSpaceChatApi, 'postPollClose', async () => {
        throw new Error('Ce sondage est clôturé')
      })

      await assert.rejects(store.closePoll(SPACE_ID, 'm1'), /clôturé/)
      await letTheRereadLand()

      assert.deepEqual(reread.mock.calls[0].arguments, [SPACE_ID, { around: 'm1' }])
      assert.deepEqual(shownPoll(), closedMessage.poll)
    })

    it('leaves its result only its text when the viewer deletes it', async () => {
      await show(resultMessage, closedMessage)
      mock.method(bandSpaceChatApi, 'deleteMessage', async () => {})

      await store.deleteMessage(SPACE_ID, 'm1')

      assert.equal(pollResultOf(store.messages[1]), null)
      assert.equal(store.messages[1].content, resultMessage.content)
    })

    it('leaves its result only its text when somebody else deletes it', async () => {
      await show(resultMessage, closedMessage)
      // The result is too far from it to be on the same window.
      rereading(deletedMessage)

      store.handleMessageChanged({ bandSpaceId: SPACE_ID, messageId: 'm1', change: 'delete' })
      await letTheRereadLand()

      assert.equal(pollResultOf(store.messages[1]), null)
      assert.equal(store.messages[1].content, resultMessage.content)
    })

    it('leaves the conversation with its result, when that is what is deleted', async () => {
      await show(resultMessage, closedMessage)
      mock.method(bandSpaceChatApi, 'deleteMessage', async () => {})

      await store.deleteMessage(SPACE_ID, 'm2')

      assert.equal(store.messages[1].poll_result, null)
      assert.deepEqual(shownPoll(), closedMessage.poll)
    })
  })

  describe('on the bar of the open polls (#1647)', () => {
    let reads

    beforeEach(async () => {
      mock.timers.enable({ apis: ['setTimeout'] })
      mock.method(useNotificationStore(), 'loadNotifications', async () => {})
      mock.method(bandSpaceChatApi, 'getMessageWindow', async () => ({ messages: [] }))
      reads = listing(openPollOf('m1', { answered_count: 1 }))
      await store.loadOpenPolls(SPACE_ID)
      reads.mock.resetCalls()
    })

    afterEach(() => mock.timers.reset())

    function listing(...openPolls) {
      return mock.method(bandSpaceChatApi, 'getOpenPolls', async () => openPolls)
    }

    const listedIds = () => store.openPolls.map((openPoll) => openPoll.message_id)
    const changed = (messageId, change) =>
      store.handleMessageChanged({ bandSpaceId: SPACE_ID, messageId, change })

    it('no longer waits for the viewer from the moment they answer', async () => {
      mock.method(bandSpaceChatApi, 'putPollVotes', () => new Promise(() => {}))

      store.votePoll(SPACE_ID, 'm1', 'a')

      assert.deepEqual(store.openPolls, [
        openPollOf('m1', { answered_count: 2, has_answered: true })
      ])
    })

    it('waits for the viewer again when the server refuses the vote', async () => {
      mock.method(bandSpaceChatApi, 'putPollVotes', async () => {
        throw new Error('refused')
      })

      await assert.rejects(store.votePoll(SPACE_ID, 'm1', 'a'), /refused/)

      assert.deepEqual(store.openPolls, [openPollOf('m1', { answered_count: 1 })])
    })

    it('is read again when a vote is refused after the viewer left for another message', async () => {
      const refusal = Promise.withResolvers()
      mock.method(bandSpaceChatApi, 'putPollVotes', () => refusal.promise)
      mock.method(bandSpaceChatApi, 'getMessageWindow', async () => ({
        messages: [messageOf('old')]
      }))
      const vote = store.votePoll(SPACE_ID, 'm1', 'a')
      await store.jumpToMessage(SPACE_ID, 'old')

      refusal.reject(new Error('refused'))
      await vote
      await letTheRereadLand()

      assert.deepEqual(store.openPolls, [openPollOf('m1', { answered_count: 1 })])
    })

    it('is read once for five votes in a row, on a poll far above the loaded messages', async () => {
      reads = listing(openPollOf('m1'), openPollOf('far', { answered_count: 3 }))

      for (let vote = 0; vote < 5; vote++) changed('far', 'poll')
      await letTheRereadLand()

      assert.equal(reads.mock.callCount(), 1)
      assert.deepEqual(reads.mock.calls[0].arguments, [SPACE_ID])
      assert.deepEqual(listedIds(), ['m1', 'far'])
    })

    it('is empty once its last poll is closed or deleted by the viewer', async () => {
      mock.method(bandSpaceChatApi, 'postPollClose', async () =>
        messageOf('m1', { poll: closedPollWith([pollOption('a')]) })
      )
      await store.closePoll(SPACE_ID, 'm1')
      assert.deepEqual(store.openPolls, [])

      await store.loadOpenPolls(SPACE_ID)
      assert.deepEqual(listedIds(), ['m1'])
      mock.method(bandSpaceChatApi, 'deleteMessage', async () => {})
      await store.deleteMessage(SPACE_ID, 'm1')
      assert.deepEqual(store.openPolls, [])
    })

    it('is read again when somebody else closes or deletes a poll', async () => {
      for (const change of ['poll', 'delete']) {
        listing(openPollOf('m1'))
        await store.loadOpenPolls(SPACE_ID)
        listing()

        changed('m1', change)
        await letTheRereadLand()

        assert.deepEqual(store.openPolls, [], change)
      }
    })

    it('is read again when the server refuses to close, somebody else having done it', async () => {
      listing()
      mock.method(bandSpaceChatApi, 'postPollClose', async () => {
        throw new Error('Ce sondage est clôturé')
      })

      await assert.rejects(store.closePoll(SPACE_ID, 'm1'), /clôturé/)
      await letTheRereadLand()

      assert.deepEqual(store.openPolls, [])
    })

    it('is not read for a reaction, a pin, an edit, or the deletion of a text', async () => {
      mock.method(bandSpaceChatApi, 'getPinnedMessages', async () => [])
      for (const change of ['reaction', 'pin', 'edit']) changed('m1', change)
      changed('text', 'delete')
      await letTheRereadLand()

      assert.equal(reads.mock.callCount(), 0)
    })

    it('is read when a poll arrives, not when a text does', async () => {
      const held = store.messages[0]
      show(messageOf('text', { creation_datetime: '2026-12-27T10:01:00+00:00' }), held)
      await store.handleIncomingMessage({ bandSpaceId: SPACE_ID, messageId: null })
      await letTheRereadLand()
      assert.equal(reads.mock.callCount(), 0)

      const arrived = messageOf('m2', { poll: pollWith([pollOption('x'), pollOption('y')]) })
      mock.method(bandSpaceChatApi, 'getMessages', async () => ({ member: [arrived, held] }))
      reads = listing(openPollOf('m2'), openPollOf('m1'))
      await store.handleIncomingMessage({ bandSpaceId: SPACE_ID, messageId: null })
      await letTheRereadLand()

      assert.equal(reads.mock.callCount(), 1)
      assert.deepEqual(listedIds(), ['m2', 'm1'])
    })

    it('is read when anything arrives below a window far up the history', async () => {
      mock.method(bandSpaceChatApi, 'getMessageWindow', async () => ({
        messages: [messageOf('old')],
        has_older: true,
        has_newer: true,
        total_items: 200
      }))
      await store.jumpToMessage(SPACE_ID, 'old')
      reads = listing(openPollOf('m2'), openPollOf('m1'))

      await store.handleIncomingMessage({ bandSpaceId: SPACE_ID, messageId: null })
      await letTheRereadLand()

      assert.equal(reads.mock.callCount(), 1)
      assert.deepEqual(listedIds(), ['m2', 'm1'])
    })

    it('is read when the viewer posts a poll, and after the stream was down', async () => {
      mock.method(bandSpaceChatApi, 'postPoll', async () =>
        messageOf('m2', { poll: pollWith([pollOption('x'), pollOption('y')]) })
      )
      await store.sendPoll(SPACE_ID, 'Laquelle ?', { kind: 'question', options: ['x', 'y'] })
      await letTheRereadLand()
      assert.equal(reads.mock.callCount(), 1)

      mock.method(bandSpaceChatApi, 'getPinnedMessages', async () => [])
      reads = listing()
      await store.handleIncomingMessage({ bandSpaceId: null, messageId: null })
      await letTheRereadLand()
      assert.equal(reads.mock.callCount(), 1)
      assert.deepEqual(store.openPolls, [])
    })

    it('keeps the latest of two reads, whichever lands last', async () => {
      const slow = Promise.withResolvers()
      mock.method(bandSpaceChatApi, 'getOpenPolls', () => slow.promise)
      const first = store.loadOpenPolls(SPACE_ID)
      listing(openPollOf('m1', { answered_count: 3 }))
      await store.loadOpenPolls(SPACE_ID)

      slow.resolve([openPollOf('m1'), openPollOf('closed-since')])
      await first

      assert.deepEqual(store.openPolls, [openPollOf('m1', { answered_count: 3 })])
    })

    it('does not follow into another space, and stays as it was when a read fails', async () => {
      mock.method(console, 'error', () => {})
      mock.method(bandSpaceChatApi, 'getOpenPolls', async () => {
        throw new Error('down')
      })
      await store.loadOpenPolls(SPACE_ID)
      assert.deepEqual(listedIds(), ['m1'])

      const late = Promise.withResolvers()
      mock.method(bandSpaceChatApi, 'getOpenPolls', () => late.promise)
      const read = store.loadOpenPolls(SPACE_ID)
      store.clear()
      late.resolve([openPollOf('m1')])
      await read
      assert.deepEqual(store.openPolls, [])
    })
  })
})

describe('reading the band chat', () => {
  const OTHER_SPACE_ID = 'space-2'
  let store
  let held
  let markAsRead

  beforeEach(async () => {
    setActivePinia(createPinia())
    clearUnsentDrafts()
    mock.method(console, 'error', () => {})
    mock.method(useNotificationStore(), 'loadNotifications', async () => {})
    mock.method(bandSpaceChatApi, 'getOpenPolls', async () => [])
    held = [messageOf('m1')]
    mock.method(bandSpaceChatApi, 'getMessages', async () => {
      if (!held) throw new Error('Network Error')
      return { member: held.toReversed(), totalItems: held.length }
    })
    markAsRead = mock.method(bandSpaceChatApi, 'markAsRead', async () => {})
    store = useBandSpaceChatStore()
    await store.loadMessages(SPACE_ID)
  })

  afterEach(() => {
    store.clear()
    mock.restoreAll()
  })

  const receive = (id) => {
    held = [...held, messageOf(id)]
    return store.handleIncomingMessage({ bandSpaceId: SPACE_ID, messageId: id })
  }
  const heldIds = () => store.messages.map(({ id }) => id)
  const windowOn = (id, overrides = {}) => ({
    messages: [messageOf(id)],
    has_older: true,
    has_newer: true,
    total_items: 1000,
    ...overrides
  })

  /** The windows asked for and not answered yet, by the message each was asked from. */
  function holdWindows() {
    const windows = {}
    mock.method(bandSpaceChatApi, 'getMessageWindow', (_spaceId, { around, before, after }) => {
      const answer = Promise.withResolvers()
      windows[around ?? before ?? after] = answer
      return answer.promise
    })
    return windows
  }

  it('reads what it opens on once the reader sees the newest message, and only then', async () => {
    assert.equal(markAsRead.mock.callCount(), 0)
    await store.setSeeingLatest(true)
    assert.deepEqual(
      markAsRead.mock.calls.map((call) => call.arguments),
      [[SPACE_ID]]
    )
    await store.setSeeingLatest(false)
    await store.setSeeingLatest(true)
    assert.equal(markAsRead.mock.callCount(), 1)

    store.clear()
    await store.loadMessages(OTHER_SPACE_ID)
    assert.equal(markAsRead.mock.callCount(), 1)
    await store.setSeeingLatest(true)
    assert.deepEqual(markAsRead.mock.calls.at(-1).arguments, [OTHER_SPACE_ID])
  })

  it('leaves what arrives unread until the reader sees the newest message', async () => {
    await store.setSeeingLatest(true)
    markAsRead.mock.resetCalls()

    await receive('m2')
    assert.equal(markAsRead.mock.callCount(), 1)

    await store.setSeeingLatest(false)
    await receive('m3')
    assert.equal(markAsRead.mock.callCount(), 1)

    await store.setSeeingLatest(true)
    assert.deepEqual(markAsRead.mock.calls.at(-1).arguments, [SPACE_ID])
    assert.equal(markAsRead.mock.callCount(), 2)
  })

  it('does not mark read a message it could not fetch, until the reader sees it', async () => {
    await store.setSeeingLatest(true)
    markAsRead.mock.resetCalls()
    held = null
    await store.handleIncomingMessage({ bandSpaceId: SPACE_ID, messageId: null })
    assert.equal(markAsRead.mock.callCount(), 0)

    await store.setSeeingLatest(false)
    await store.setSeeingLatest(true)
    assert.equal(markAsRead.mock.callCount(), 1)
  })

  describe('when it could not be marked read (#1683)', () => {
    const comeBackDown = async () => {
      await store.setSeeingLatest(false)
      await store.setSeeingLatest(true)
    }

    it('is tried again the next time the reader sees the newest message', async () => {
      markAsRead.mock.mockImplementationOnce(() => Promise.reject(new Error('500')))
      await store.setSeeingLatest(true)
      await settled()
      await comeBackDown()
      assert.equal(markAsRead.mock.callCount(), 2)
      await settled()
      await comeBackDown()
      assert.equal(markAsRead.mock.callCount(), 2)
    })

    it('is not tried again on the band opened meanwhile', async () => {
      const mark = Promise.withResolvers()
      markAsRead.mock.mockImplementationOnce(() => mark.promise)
      store.setSeeingLatest(true)
      store.clear()
      await store.loadMessages(OTHER_SPACE_ID)
      await store.setSeeingLatest(true)
      mark.reject(new Error('500'))
      await settled()
      await comeBackDown()
      assert.deepEqual(
        markAsRead.mock.calls.map((call) => call.arguments),
        [[SPACE_ID], [OTHER_SPACE_ID]]
      )
    })
  })

  it('reads what the refresh of a read brings after the one of an arrival failed, and only that (#1683)', async () => {
    await store.setSeeingLatest(true)
    markAsRead.mock.resetCalls()
    mock.timers.enable({ apis: ['setTimeout'] })
    mock.method(bandSpaceChatApi, 'getMessages', () => Promise.reject(new Error('500')), {
      times: 1
    })
    await receive('m2')
    assert.equal(markAsRead.mock.callCount(), 0)

    for (let i = 0; i < 2; i++) {
      store.handleChatRead(SPACE_ID)
      mock.timers.runAll()
      await settled()
    }
    assert.deepEqual(heldIds(), ['m1', 'm2'])
    assert.equal(markAsRead.mock.callCount(), 1)
    mock.timers.reset()
  })

  describe('when more were missed than a page holds (#1683)', () => {
    const late = (id) => messageOf(id, { creation_datetime: '2027-01-01T10:00:00+00:00' })

    beforeEach(async () => {
      await store.setSeeingLatest(true)
      markAsRead.mock.resetCalls()
      mock.method(bandSpaceChatApi, 'getMessages', async () => ({
        member: [late('m62'), late('m61')],
        totalItems: 62
      }))
    })

    const reconnect = () => store.handleIncomingMessage({ bandSpaceId: SPACE_ID, messageId: null })

    it('starts again from the newest ones, for who was reading them', async () => {
      await reconnect()
      assert.deepEqual(heldIds(), ['m61', 'm62'])
      assert.equal(store.isAtTail, true)
      assert.equal(store.hasOlderMessages, true)
      assert.equal(markAsRead.mock.callCount(), 1)
    })

    it('keeps what is read higher up, the missing ones being loaded on the way down', async () => {
      await store.setSeeingLatest(false)
      await reconnect()
      assert.deepEqual(heldIds(), ['m1'])
      assert.equal(store.isAtTail, false)
      assert.equal(store.hasOlderMessages, false)
      assert.equal(store.hasNewerMessages, true)
      assert.equal(markAsRead.mock.callCount(), 0)

      const windows = holdWindows()
      const newer = store.loadNewerMessages(SPACE_ID)
      windows.m1.resolve({ messages: [late('m60'), late('m61'), late('m62')], has_newer: false })
      await newer
      assert.deepEqual(heldIds(), ['m1', 'm60', 'm61', 'm62'])
      assert.equal(store.isAtTail, true)
      await store.setSeeingLatest(true)
      assert.equal(markAsRead.mock.callCount(), 1)
    })

    it('goes to the message the reader sends from there', async () => {
      await store.setSeeingLatest(false)
      await reconnect()
      mock.method(bandSpaceChatApi, 'postMessage', async () => late('m62'))
      await store.sendMessage(SPACE_ID, 'Salut')
      assert.deepEqual(heldIds(), ['m61', 'm62'])
      assert.equal(store.isAtTail, true)
    })
  })

  describe('when messages arrive (#1678)', () => {
    let requests

    /** What is asked of the server, in order, each answered at once unless a test holds it back. */
    beforeEach(async () => {
      await store.setSeeingLatest(true)
      requests = []
      const record = (name, target, method) => {
        const answer = target[method]
        mock.method(target, method, (...args) => {
          requests.push(name)
          return answer(...args)
        })
      }
      record('messages', bandSpaceChatApi, 'getMessages')
      record('read', bandSpaceChatApi, 'markAsRead')
      record('badges', useNotificationStore(), 'loadNotifications')
    })

    const signal = (messageId, bandSpaceId = SPACE_ID) =>
      store.handleIncomingMessage({ bandSpaceId, messageId })

    it('shows the message first, then marks it read, then refreshes the badge', async () => {
      await receive('m2')
      await settled()
      assert.deepEqual(heldIds(), ['m1', 'm2'])
      assert.deepEqual(requests, ['messages', 'read', 'badges'])
    })

    it('shows the next one without waiting for the read mark of this one', async () => {
      mock.method(bandSpaceChatApi, 'markAsRead', () => new Promise(() => {}))
      await receive('m2')
      await receive('m3')
      assert.deepEqual(heldIds(), ['m1', 'm2', 'm3'])
    })

    it('refreshes twice for five at once, and holds them all', async () => {
      const five = ['m2', 'm3', 'm4', 'm5', 'm6']
      const arrivals = five.map((id) => receive(id))
      await Promise.all(arrivals)
      await settled()
      assert.deepEqual(heldIds(), ['m1', ...five])
      for (const name of ['messages', 'read', 'badges']) {
        assert.equal(requests.filter((request) => request === name).length, 2, name)
      }
    })

    it('refreshes the badge alone for another band', async () => {
      await signal('n1', OTHER_SPACE_ID)
      await settled()
      assert.deepEqual(requests, ['badges'])
    })

    it('marks nothing read in the band left while it was on its way', async () => {
      const page = Promise.withResolvers()
      mock.method(bandSpaceChatApi, 'getMessages', () => page.promise)
      const arrivals = [signal('m2'), signal('m3')]
      await settled()
      store.clear()
      page.resolve({ member: [messageOf('m2')], totalItems: 2 })
      await Promise.all(arrivals)
      await settled()
      assert.deepEqual(heldIds(), [])
      assert.deepEqual(new Set(requests), new Set(['badges']))
    })

    describe('sent by the reader', () => {
      let send

      beforeEach(() => {
        send = Promise.withResolvers()
        mock.method(bandSpaceChatApi, 'postMessage', () => send.promise)
      })

      function answerSend() {
        held = [...held, messageOf('mine')]
        send.resolve(messageOf('mine'))
      }

      it('asks for nothing once the send was answered', async () => {
        const post = store.sendMessage(SPACE_ID, 'mine')
        answerSend()
        await post
        await signal('mine')
        await settled()
        assert.deepEqual(requests, [])
        assert.deepEqual(heldIds(), ['m1', 'mine'])
      })

      it('asks for nothing when its signal comes before the answer', async () => {
        const post = store.sendMessage(SPACE_ID, 'mine')
        const signalled = signal('mine')
        await settled()
        answerSend()
        await Promise.all([post, signalled])
        await settled()
        assert.deepEqual(requests, [])
        assert.deepEqual(heldIds(), ['m1', 'mine'])
      })

      it('shows what they sent from another tab or device', async () => {
        held = [...held, messageOf('mine')]
        await signal('mine')
        assert.deepEqual(heldIds(), ['m1', 'mine'])
      })

      it('keeps it on screen when the chat was still loading', async () => {
        const page = Promise.withResolvers()
        mock.method(bandSpaceChatApi, 'getMessages', () => page.promise)
        const load = store.loadMessages(SPACE_ID)
        const post = store.sendMessage(SPACE_ID, 'mine')
        answerSend()
        await post
        await signal('mine')
        page.resolve({ member: [messageOf('m1')], totalItems: 1 })
        await load
        assert.deepEqual(heldIds(), ['m1', 'mine'])
      })
    })
  })

  it('asks for no message any more once back at the newest one', async () => {
    mock.method(bandSpaceChatApi, 'getMessageWindow', async () => ({
      messages: [messageOf('old')],
      has_older: false,
      has_newer: true
    }))
    await store.jumpToMessage(SPACE_ID, 'old')
    assert.deepEqual(store.focusRequest, { messageId: 'old' })

    await store.returnToLatest(SPACE_ID)
    assert.equal(store.focusRequest, null)
  })

  it('gives back the reply being written, to its own band only', async () => {
    store.startReply(store.messages[0])
    store.clear()
    await store.loadMessages(OTHER_SPACE_ID)
    assert.equal(store.replyTarget, null)

    // Twice, as from one band's chat straight to another's: the panel left clears after the new one did.
    store.clear()
    store.clear()
    await store.loadMessages(SPACE_ID)
    assert.equal(store.replyTarget.id, 'm1')

    held = [messageOf('m1', { is_deleted: true })]
    await store.loadMessages(SPACE_ID)
    assert.equal(store.replyTarget, null)
  })

  it('drops the reply too when its deleted message is further up than what is loaded', async () => {
    mock.timers.enable({ apis: ['setTimeout'] })
    store.startReply(store.messages[0])
    store.clear()
    held = [messageOf('m2')]
    mock.method(bandSpaceChatApi, 'getMessageWindow', async () => ({
      messages: [messageOf('m1', { is_deleted: true })]
    }))
    await store.loadMessages(SPACE_ID)
    assert.equal(store.replyTarget.id, 'm1')

    mock.timers.runAll()
    await settled()
    assert.equal(store.replyTarget, null)
    mock.timers.reset()
  })

  it('keeps a message sent out of the band opened meanwhile, and its reply with it', async () => {
    store.startReply(store.messages[0])
    let answer
    mock.method(bandSpaceChatApi, 'postMessage', () => new Promise((resolve) => (answer = resolve)))

    const sent = store.sendMessage(SPACE_ID, 'Salut')
    store.clear()
    held = [messageOf('n1')]
    await store.loadMessages(OTHER_SPACE_ID)
    answer(messageOf('m2'))
    await sent

    assert.deepEqual(heldIds(), ['n1'])
    store.clear()
    await store.loadMessages(SPACE_ID)
    assert.equal(store.replyTarget, null)
  })

  it('drops the older ones after a jump elsewhere, and says nothing of their failure once left', async () => {
    let older
    mock.method(bandSpaceChatApi, 'getMessages', (_spaceId, { page } = {}) => {
      if (!page) return Promise.resolve({ member: held, totalItems: 60 })
      older = Promise.withResolvers()
      return older.promise
    })
    mock.method(bandSpaceChatApi, 'getMessageWindow', async () => ({
      messages: [messageOf('pinned')],
      has_older: true,
      has_newer: true
    }))
    await store.loadMessages(SPACE_ID)
    const load = store.loadOlderMessages(SPACE_ID)
    await store.jumpToMessage(SPACE_ID, 'pinned')
    older.resolve({ member: [messageOf('late')], totalItems: 60 })
    await load
    assert.deepEqual(heldIds(), ['pinned'])

    await store.returnToLatest(SPACE_ID)
    const failed = store.loadOlderMessages(SPACE_ID)
    store.clear()
    held = [messageOf('n1')]
    await store.loadMessages(OTHER_SPACE_ID)
    older.reject(new Error('500'))
    await failed
    assert.equal(store.loadOlderError, null)
  })

  describe('jumping away from its newest messages (#1667)', () => {
    let windows

    beforeEach(async () => {
      mock.method(bandSpaceChatApi, 'getMessages', async () => ({
        member: held.toReversed(),
        totalItems: 60
      }))
      await store.loadMessages(SPACE_ID)
      windows = holdWindows()
    })

    it('stays at them when the second of two jumps in a row fails', async () => {
      const jumps = [
        store.jumpToMessage(SPACE_ID, 'pinned'),
        store.jumpToMessage(SPACE_ID, 'quoted')
      ]
      windows.pinned.resolve(windowOn('pinned'))
      windows.quoted.reject(new Error('500'))
      await Promise.all(jumps)

      assert.deepEqual(heldIds(), ['m1'])
      assert.equal(store.isAtTail, true)
      assert.equal(store.hasOlderMessages, true)
      assert.notEqual(store.jumpError, null)
    })

    it('shows what arrives during a jump that then fails', async () => {
      const jump = store.jumpToMessage(SPACE_ID, 'pinned')
      await receive('m2')
      windows.pinned.reject(new Error('500'))
      await jump

      assert.deepEqual(heldIds(), ['m1', 'm2'])
    })

    it('shows and reads what was arriving when a jump that then fails started', async () => {
      await store.setSeeingLatest(true)
      markAsRead.mock.resetCalls()
      const newest = Promise.withResolvers()
      mock.method(bandSpaceChatApi, 'getMessages', () => newest.promise)
      const arrival = store.handleIncomingMessage({ bandSpaceId: SPACE_ID, messageId: null })
      const jump = store.jumpToMessage(SPACE_ID, 'pinned')
      newest.resolve({ member: [messageOf('m2'), messageOf('m1')], totalItems: 61 })
      await arrival
      windows.pinned.reject(new Error('500'))
      await jump

      assert.deepEqual(heldIds(), ['m1', 'm2'])
      assert.equal(markAsRead.mock.callCount(), 1)
    })

    for (const first of ['load', 'jump']) {
      it(`lands on its message when asked for during the first load, the ${first} answering first`, async () => {
        store.clear()
        const newest = Promise.withResolvers()
        mock.method(bandSpaceChatApi, 'getMessages', () => newest.promise)
        const load = store.loadMessages(SPACE_ID)
        const jump = store.jumpToMessage(SPACE_ID, 'pinned')
        const answers = {
          load: () => newest.resolve({ member: [messageOf('m1')], totalItems: 60 }),
          jump: () => windows.pinned.resolve(windowOn('pinned'))
        }
        answers[first]()
        await settled()
        answers[first === 'load' ? 'jump' : 'load']()
        await Promise.all([load, jump])

        assert.deepEqual(heldIds(), ['pinned'])
        assert.equal(store.isLoading, false)
      })
    }

    it('stays on a message already there, asked for after the one still on its way', async () => {
      const jump = store.jumpToMessage(SPACE_ID, 'pinned')
      await store.jumpToMessage(SPACE_ID, 'm1')
      assert.equal(store.jumpingTo, null)
      windows.pinned.resolve(windowOn('pinned'))
      await jump

      assert.deepEqual(heldIds(), ['m1'])
      assert.deepEqual(store.focusRequest, { messageId: 'm1' })
    })

    it('reads the pinned bar again, though a jump landed while the unpinned message was re-read', async () => {
      mock.timers.enable({ apis: ['setTimeout'] })
      const pinned = mock.method(bandSpaceChatApi, 'getPinnedMessages', async () => [])
      const jump = store.jumpToMessage(SPACE_ID, 'pinned')
      store.handleMessageChanged({ bandSpaceId: SPACE_ID, messageId: 'm1', change: 'pin' })
      mock.timers.runAll()
      windows.pinned.resolve(windowOn('pinned'))
      await jump
      windows.m1.resolve(windowOn('m1'))
      await settled()
      mock.timers.reset()

      assert.equal(pinned.mock.callCount(), 1)
      assert.deepEqual(heldIds(), ['pinned'])
    })

    it('neither lands nor says it failed in the band opened meanwhile', async () => {
      for (const answer of ['resolve', 'reject']) {
        const jump = store.jumpToMessage(SPACE_ID, 'pinned')
        store.clear()
        await store.loadMessages(OTHER_SPACE_ID)
        windows.pinned[answer](answer === 'resolve' ? windowOn('pinned') : new Error('500'))
        await jump

        assert.deepEqual(heldIds(), ['m1'])
        assert.equal(store.jumpError, null)
      }
    })

    it('lands on its message though the first load failed meanwhile', async () => {
      store.clear()
      mock.method(bandSpaceChatApi, 'getMessages', () => Promise.reject(new Error('500')))
      const load = store.loadMessages(SPACE_ID)
      const jump = store.jumpToMessage(SPACE_ID, 'pinned')
      await load
      windows.pinned.resolve(windowOn('pinned'))
      await jump

      assert.deepEqual(heldIds(), ['pinned'])
      assert.equal(store.loadError, null)
    })

    it('keeps what arrives during a jump out of the messages it lands on', async () => {
      const newest = Promise.withResolvers()
      mock.method(bandSpaceChatApi, 'getMessages', () => newest.promise)
      const jump = store.jumpToMessage(SPACE_ID, 'pinned')
      const arrival = store.handleIncomingMessage({ bandSpaceId: SPACE_ID, messageId: null })
      windows.pinned.resolve(windowOn('pinned'))
      await jump
      newest.resolve({ member: [messageOf('m2'), messageOf('m1')], totalItems: 61 })
      await arrival

      assert.deepEqual(heldIds(), ['pinned'])
      assert.equal(store.hasNewerMessages, true)
    })

    it('lands on its message, though the reader sent one meanwhile', async () => {
      mock.method(bandSpaceChatApi, 'postMessage', async () => messageOf('m2'))
      const jump = store.jumpToMessage(SPACE_ID, 'pinned')
      await store.sendMessage(SPACE_ID, 'Salut')
      assert.deepEqual(heldIds(), ['m1', 'm2'])

      windows.pinned.resolve(windowOn('pinned'))
      await jump
      assert.deepEqual(heldIds(), ['pinned'])
    })
  })

  describe('from an old part of it (#1667)', () => {
    let windows

    beforeEach(async () => {
      windows = holdWindows()
      const jump = store.jumpToMessage(SPACE_ID, 'read')
      windows.read.resolve(windowOn('read'))
      await jump
    })

    const PAGES = [
      { side: 'older', load: 'loadOlderMessages', error: 'loadOlderError' },
      { side: 'newer', load: 'loadNewerMessages', error: 'loadNewerError' }
    ]

    for (const { side, load, error } of PAGES) {
      it(`drops the ${side} ones asked for while a jump was already on its way`, async () => {
        const jump = store.jumpToMessage(SPACE_ID, 'pinned')
        const page = store[load](SPACE_ID)
        windows.pinned.resolve(windowOn('pinned'))
        await jump
        windows.read.resolve(windowOn('late', { has_older: false, has_newer: false }))
        await page

        assert.deepEqual(heldIds(), ['pinned'])
        assert.equal(store.hasOlderMessages, true)
        assert.equal(store.hasNewerMessages, true)
      })

      it(`says the ${side} ones failed, unless a jump left where they were asked for`, async () => {
        const failed = store[load](SPACE_ID)
        windows.read.reject(new Error('500'))
        await failed
        assert.notEqual(store[error], null)

        const late = store[load](SPACE_ID)
        const jump = store.jumpToMessage(SPACE_ID, 'pinned')
        windows.pinned.resolve(windowOn('pinned'))
        await jump
        windows.read.reject(new Error('500'))
        await late
        assert.equal(store[error], null)
      })
    }

    it('stays at the newest message, reached while a jump that then fails was on its way', async () => {
      const page = store.loadNewerMessages(SPACE_ID)
      const jump = store.jumpToMessage(SPACE_ID, 'pinned')
      const newest = messageOf('newest', { creation_datetime: '2027-01-01T10:00:00+00:00' })
      windows.read.resolve(windowOn('newest', { has_newer: false, messages: [newest] }))
      await page
      windows.pinned.reject(new Error('500'))
      await jump

      assert.deepEqual(heldIds(), ['read', 'newest'])
      assert.equal(store.isAtTail, true)
      assert.equal(store.hasOlderMessages, true)
    })
  })
})

describe('a message of the band chat edited by its author', () => {
  let store
  let refreshInboxAtOnce

  beforeEach(async () => {
    setActivePinia(createPinia())
    clearUnsentDrafts()
    refreshInboxAtOnce = mock.method(useMessageStore(), 'refreshInboxAtOnce', () => {})
    store = useBandSpaceChatStore()
    const quote = { id: 'm1', author_name: LEA.display_name, content: 'Samedi', is_deleted: false }
    const member = [
      messageOf('m2', { reply_to: quote }),
      messageOf('m1', { content: 'Samedi', reply_to: null })
    ]
    mock.method(bandSpaceChatApi, 'getMessages', async () => ({ member, totalItems: 2 }))
    await store.loadMessages(SPACE_ID)
  })

  afterEach(() => {
    store.clear()
    mock.restoreAll()
  })

  it('is quoted with its new text, and previewed with it in the inbox', async () => {
    mock.method(bandSpaceChatApi, 'updateMessage', async () =>
      messageOf('m1', { content: 'Dimanche' })
    )
    await store.editMessage(SPACE_ID, 'm1', 'Dimanche')

    assert.match(JSON.stringify(store.messages[1].reply_to), /Dimanche/)
    assert.equal(refreshInboxAtOnce.mock.callCount(), 1)
  })

  it('stays out of the band opened before the answer', async () => {
    let answer
    const answered = new Promise((resolve) => {
      answer = resolve
    })
    mock.method(bandSpaceChatApi, 'updateMessage', () => answered)
    const edited = store.editMessage(SPACE_ID, 'm1', 'Dimanche')
    mock.method(bandSpaceChatApi, 'getMessages', async () => ({
      member: [messageOf('other')],
      totalItems: 1
    }))
    store.clear()
    await store.loadMessages('space-2')
    answer(messageOf('m1', { content: 'Dimanche' }))
    await edited

    assert.deepEqual(
      store.messages.map(({ id }) => id),
      ['other']
    )
  })

  it('is gone from the inbox too when it is deleted', async () => {
    mock.method(bandSpaceChatApi, 'deleteMessage', async () => {})
    await store.deleteMessage(SPACE_ID, 'm1')
    assert.equal(refreshInboxAtOnce.mock.callCount(), 1)
  })
})
