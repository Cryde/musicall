import '../browserGlobals.testHelper.js'
import assert from 'node:assert/strict'
import { beforeEach, describe, it, mock } from 'node:test'
import { createPinia, setActivePinia } from 'pinia'
import messageApi from '../../api/message/message.js'
import { settled } from '../../composables/mountComposable.testHelper.js'
import { clearUnsentDrafts } from '../../utils/unsentDrafts.js'
import { useNotificationStore } from '../notification/notification.js'
import { useMessageStore } from './message.js'

describe('the conversations that could not be loaded', () => {
  let answer
  let store

  beforeEach(() => {
    setActivePinia(createPinia())
    mock.restoreAll()
    mock.method(console, 'error', () => {})
    mock.method(messageApi, 'getThreads', () => answer())
    store = useMessageStore()
  })

  const fail = () => Promise.reject(new Error('500'))
  const succeed = () => Promise.resolve({ member: [{ id: 'meta', thread: { id: 'thread' } }] })

  it('says so, and forgets it as soon as they are asked for again', async () => {
    answer = fail
    await store.loadThreads()
    assert.equal(store.haveThreadsFailed, true)
    assert.equal(store.hasLoadedThreads, false)

    answer = succeed
    const retried = store.loadThreads()
    assert.equal(store.haveThreadsFailed, false)
    await retried
    assert.equal(store.haveThreadsFailed, false)
    assert.equal(store.threads.length, 1)
  })

  it('does not say so of a silent refresh, which keeps the list', async () => {
    answer = succeed
    await store.loadThreads()
    answer = fail
    await store.loadThreads({ silent: true })
    assert.equal(store.haveThreadsFailed, false)
    assert.equal(store.threads.length, 1)
  })

  it('stops waiting, and says so, when a silent refresh overtook the load and failed', async () => {
    answer = () => new Promise(() => {})
    store.loadThreads()
    answer = fail
    await store.loadThreads({ silent: true })
    assert.equal(store.isLoading, false)
    assert.equal(store.haveThreadsFailed, true)
  })

  it('stops waiting when a silent refresh overtook the load and answered', async () => {
    answer = () => new Promise(() => {})
    store.loadThreads()
    answer = succeed
    await store.loadThreads({ silent: true })
    assert.equal(store.isLoading, false)
    assert.equal(store.haveThreadsFailed, false)
    assert.equal(store.threads.length, 1)
  })

  it('still says so until a silent refresh succeeds', async () => {
    answer = fail
    await store.loadThreads()
    await store.loadThreads({ silent: true })
    assert.equal(store.haveThreadsFailed, true)

    answer = succeed
    await store.loadThreads({ silent: true })
    assert.equal(store.haveThreadsFailed, false)
  })
})

describe('an open conversation', () => {
  const LEA = { id: 'lea', username: 'lea', display_name: 'Léa' }
  const messageOf = (id, overrides = {}) => ({
    '@id': `/messages/${id}`,
    id,
    author: LEA,
    content: id,
    creation_datetime: '2026-12-29T10:00:00+00:00',
    ...overrides
  })
  const metaOf = (id, overrides = {}) => ({
    id: `meta-${id}`,
    unread_count: 1,
    thread: { id, last_message: null, message_participants: [], ...overrides }
  })

  let store
  let threads
  let pages
  let markRead

  beforeEach(async () => {
    setActivePinia(createPinia())
    mock.restoreAll()
    mock.method(console, 'error', () => {})
    clearUnsentDrafts()
    threads = [metaOf('a'), metaOf('b'), metaOf('band', { band_space_id: 'space' })]
    pages = { a: [messageOf('a1')], b: [messageOf('b1')] }

    mock.method(useNotificationStore(), 'loadNotifications', async () => {})
    mock.method(messageApi, 'getThreads', async () => ({ member: structuredClone(threads) }))
    mock.method(messageApi, 'getMessages', async ({ threadId }) => {
      if (!pages[threadId]) throw new Error('Network Error')
      return { member: pages[threadId].toReversed(), totalItems: pages[threadId].length }
    })
    markRead = mock.method(messageApi, 'markThreadAsRead', async () => {})
    store = useMessageStore()
    await store.loadThreads()
  })

  // As on the page: the list is there, at the bottom, before the messages are.
  const open = (id) => {
    const opened = store.selectThread(threadOf(id))
    store.setSeeingLatest(true)
    return opened
  }
  const threadOf = (id) => store.threads.find(({ thread }) => thread.id === id)
  const heldIds = () => store.messages.map(({ id }) => id)

  async function receive(id) {
    pages.a = [...pages.a, messageOf(id)]
    await store.handleIncomingMessage('a')
  }

  it('says it could not be loaded, and stays unread until it is', async () => {
    const page = pages.a
    delete pages.a
    await open('a')
    assert.equal(store.loadError, 'Impossible de charger la conversation.')
    assert.equal(markRead.mock.callCount(), 0)
    assert.equal(threadOf('a').unread_count, 1)

    // Reaching the bottom of nothing is not reading it.
    await store.setSeeingLatest(true)
    assert.equal(markRead.mock.callCount(), 0)

    pages.a = page
    await open('a')
    assert.equal(store.loadError, null)
    assert.deepEqual(heldIds(), ['a1'])
    assert.equal(markRead.mock.callCount(), 1)
  })

  it('is not marked read when left before it answered', async () => {
    const opened = open('a')
    await Promise.all([opened, open('b')])
    assert.deepEqual(heldIds(), ['b1'])
    assert.deepEqual(
      markRead.mock.calls.map(({ arguments: [{ threadMetaId }] }) => threadMetaId),
      ['meta-b']
    )
  })

  it('is not marked read when the page is left before it answered', async () => {
    const opened = open('a')
    store.clearCurrentThread()
    await opened
    assert.deepEqual(heldIds(), [])
    assert.equal(store.isLoadingMessages, false)
    assert.equal(markRead.mock.callCount(), 0)
  })

  it('is marked read when the other person reads it while it is loading', async () => {
    const opened = open('a')
    store.handleThreadRead('a')
    await opened
    await settled()
    assert.deepEqual(heldIds(), ['a1'])
    assert.equal(markRead.mock.callCount(), 1)
  })

  it('stays unread in a background tab, until it comes to the front', async () => {
    await store.selectThread(threadOf('a'))
    assert.deepEqual(heldIds(), ['a1'])
    assert.equal(markRead.mock.callCount(), 0)

    await store.setSeeingLatest(true)
    assert.equal(markRead.mock.callCount(), 1)
  })

  it('shows its own messages only, when one arrives while it is loading', async () => {
    await open('b')
    await Promise.all([open('a'), store.handleIncomingMessage('a')])
    assert.equal(store.isLoadingMessages, false)
    assert.deepEqual(heldIds(), ['a1'])
  })

  it('leaves what arrives unread until the reader sees the newest message', async () => {
    await open('a')
    await store.setSeeingLatest(false)
    markRead.mock.resetCalls()

    await receive('a2')
    assert.deepEqual(heldIds(), ['a1', 'a2'])
    assert.equal(markRead.mock.callCount(), 0)

    await store.setSeeingLatest(true)
    assert.equal(markRead.mock.callCount(), 1)
    await store.setSeeingLatest(true)
    assert.equal(markRead.mock.callCount(), 1)

    await receive('a3')
    assert.equal(markRead.mock.callCount(), 2)
  })

  it('has seen nothing of a conversation just opened, whatever was seen of the one before', async () => {
    await open('b')
    markRead.mock.resetCalls()
    await store.selectThread(threadOf('a'))
    await receive('a2')
    assert.equal(markRead.mock.callCount(), 0)
  })

  it('does not mark read a message it could not fetch', async () => {
    await open('a')
    markRead.mock.resetCalls()
    delete pages.a
    await store.handleIncomingMessage('a')
    assert.equal(markRead.mock.callCount(), 0)
    assert.deepEqual(heldIds(), ['a1'])
    assert.equal(store.loadError, null)
  })

  it('gives back the reply being written, unless its message was deleted meanwhile', async () => {
    await open('a')
    store.startReply(store.messages[0])
    await open('b')
    assert.equal(store.replyTarget, null)
    await open('a')
    assert.equal(store.replyTarget.id, 'a1')

    await open('b')
    pages.a = [messageOf('a1', { is_deleted: true })]
    await open('a')
    assert.equal(store.replyTarget, null)
  })

  it('drops the reply too when its deleted message is further up than what is loaded', async () => {
    mock.timers.enable({ apis: ['setTimeout'] })
    await open('a')
    store.startReply(store.messages[0])
    await open('b')
    pages.a = [messageOf('a2')]
    mock.method(messageApi, 'getMessageWindow', async () => ({
      messages: [messageOf('a1', { is_deleted: true })]
    }))
    await open('a')
    assert.equal(store.replyTarget.id, 'a1')

    mock.timers.runAll()
    await settled()
    assert.equal(store.replyTarget, null)
    assert.deepEqual(heldIds(), ['a2'])
    mock.timers.reset()
  })

  it('keeps a message sent out of the conversation opened meanwhile, and its reply with it', async () => {
    await open('a')
    store.startReply(store.messages[0])
    let answer
    mock.method(
      messageApi,
      'postMessageInThread',
      () => new Promise((resolve) => (answer = resolve))
    )

    const sent = store.postMessageInThread({ threadId: 'a', content: 'Salut' })
    await open('b')
    answer(messageOf('a2'))
    await sent

    assert.deepEqual(heldIds(), ['b1'])
    assert.equal(threadOf('a').thread.last_message.id, 'a2')
    await open('a')
    assert.equal(store.replyTarget, null)
  })
})
