import '../browserGlobals.testHelper.js'
import assert from 'node:assert/strict'
import { afterEach, beforeEach, describe, it, mock } from 'node:test'
import { createPinia, setActivePinia } from 'pinia'
import bandSpaceChatApi from '../../api/bandSpace/band-space-chat.js'
import { chosenOptionIds, pollResultOf } from '../../utils/chatPoll.js'
import { closedPollWith, LEA, MAX, pollOption, pollWith } from '../../utils/chatPoll.testHelper.js'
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
    // Read only on the store, and its own load asks for a session.
    Object.defineProperty(useUserSecurityStore(), 'userProfile', { value: { id: MAX.id } })
    store = useBandSpaceChatStore()
    await show(pollMessage(pollOption('a', [LEA]), pollOption('b')))
  })

  afterEach(() => mock.restoreAll())

  function show(...messages) {
    mock.method(bandSpaceChatApi, 'getMessages', async () => ({
      member: messages,
      totalItems: messages.length
    }))
    return store.loadMessages(SPACE_ID)
  }

  const shownPoll = () => store.messages[0].poll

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

    await store.addPollOption(SPACE_ID, 'm1', 'c')

    assert.deepEqual(add.mock.calls[0].arguments, [SPACE_ID, 'm1', 'c'])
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

    async function letTheRereadLand() {
      mock.timers.tick(1000)
      // The re-read is not awaited by whoever asked for it.
      await new Promise(setImmediate)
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

      assert.deepEqual(close.mock.calls[0].arguments, [SPACE_ID, 'm1'])
      assert.deepEqual(shownPoll(), closedMessage.poll)
      assert.deepEqual(store.messages[1], resultMessage)

      lateRead.resolve({ member: [pollMessage(pollOption('a', [LEA]), pollOption('b'))] })
      await refetch
      assert.deepEqual(shownPoll(), closedMessage.poll)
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
})
