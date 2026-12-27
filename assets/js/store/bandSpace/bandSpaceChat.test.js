import '../browserGlobals.testHelper.js'
import assert from 'node:assert/strict'
import { afterEach, beforeEach, describe, it, mock } from 'node:test'
import { createPinia, setActivePinia } from 'pinia'
import bandSpaceChatApi from '../../api/bandSpace/band-space-chat.js'
import { chosenOptionIds } from '../../utils/chatPoll.js'
import { LEA, MAX, pollOption, pollWith } from '../../utils/chatPoll.testHelper.js'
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
})
