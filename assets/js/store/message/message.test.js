import '../browserGlobals.testHelper.js'
import assert from 'node:assert/strict'
import { afterEach, beforeEach, describe, it, mock } from 'node:test'
import { createPinia, setActivePinia } from 'pinia'
import { watch } from 'vue'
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

describe('the last message an inbox row previews', () => {
  const rowOf = (id, content) => ({
    id: `meta-${id}`,
    // As the inbox answers: no `id` on the message.
    thread: { id, last_message: { '@id': `/api/messages/last-${id}`, content_preview: content } }
  })
  const previewOf = (id) =>
    store.threads.find(({ thread }) => thread.id === id).thread.last_message.content_preview
  let store
  let getThreads

  beforeEach(async () => {
    setActivePinia(createPinia())
    mock.restoreAll()
    let calls = 0
    getThreads = mock.method(messageApi, 'getThreads', async () => ({
      member: [rowOf('a', calls++ === 0 ? 'Avant' : 'Après'), rowOf('b', 'Salut')]
    }))
    store = useMessageStore()
    await store.loadThreads()
  })

  it('follows the reader’s own edit and delete at once', async () => {
    mock.method(messageApi, 'updateMessage', async () => ({ id: 'last-a', content: 'Après' }))
    await store.editMessage('last-a', 'Après')
    await settled()
    assert.equal(previewOf('a'), 'Après')

    mock.method(messageApi, 'deleteMessage', async () => {})
    await store.deleteMessage('last-b')
    assert.equal(getThreads.mock.callCount(), 3)
  })

  describe('after live signals', () => {
    beforeEach(() => mock.timers.enable({ apis: ['setTimeout'] }))
    afterEach(() => mock.timers.reset())

    it('is read again once for a burst of edits and deletes', () => {
      for (const change of ['edit', 'delete', 'edit']) store.refreshInboxAfter(change)
      mock.timers.runAll()
      assert.equal(getThreads.mock.callCount(), 2)
    })

    it('is left alone by a reaction, a pin or a vote', () => {
      for (const change of ['reaction', 'pin', 'poll']) store.refreshInboxAfter(change)
      mock.timers.runAll()
      assert.equal(getThreads.mock.callCount(), 1)
    })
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

  // The reader is at the bottom before the messages are in.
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

  it('is marked read once, though its list shows up as the loading ends', async () => {
    // As on the page: the list is mounted by the end of the loading, and says what it sees.
    const stop = watch(
      () => store.isLoadingMessages,
      (isLoading) => !isLoading && store.setSeeingLatest(true)
    )
    await store.selectThread(threadOf('a'))
    await settled()
    stop()
    assert.equal(markRead.mock.callCount(), 1)
    assert.equal(threadOf('a').unread_count, 0)
  })

  it('is unread again when it could not be marked read', async () => {
    mock.method(messageApi, 'markThreadAsRead', () => Promise.reject(new Error('500')))
    await open('a')
    assert.equal(threadOf('a').unread_count, 1)
  })

  it('forgets the message jumped to once back at the newest one', async () => {
    mock.method(messageApi, 'getMessageWindow', async () => ({
      messages: [messageOf('a0')],
      has_older: true,
      has_newer: true
    }))
    await open('a')
    await store.jumpToMessage('a0')
    assert.equal(store.focusRequest.messageId, 'a0')

    await store.returnToLatest()
    assert.deepEqual(heldIds(), ['a1'])
    assert.equal(store.focusRequest, null)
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

  it('is marked read when the other person reads it while it is still loading', async () => {
    mock.timers.enable({ apis: ['setTimeout'] })
    mock.method(messageApi, 'getMessages', () => new Promise(() => {}), { times: 1 })
    open('a')
    store.handleThreadRead('a')
    mock.timers.runAll()
    await settled()
    assert.deepEqual(heldIds(), ['a1'])
    assert.equal(store.isLoadingMessages, false)
    assert.equal(markRead.mock.callCount(), 1)
    mock.timers.reset()
  })

  it('reads « Vu » again once for several reads, and not once left', async () => {
    await open('a')
    const read = mock.method(messageApi, 'getMessages', async () => ({
      member: [messageOf('a1', { is_seen: true })],
      totalItems: 1
    }))
    mock.timers.enable({ apis: ['setTimeout'] })

    for (let i = 0; i < 3; i++) store.handleThreadRead('a')
    mock.timers.runAll()
    await settled()
    assert.equal(read.mock.callCount(), 1)
    assert.equal(store.messages[0].is_seen, true)

    store.handleThreadRead('a')
    store.clearCurrentThread()
    mock.timers.runAll()
    assert.equal(read.mock.callCount(), 1)
    mock.timers.reset()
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

  describe('with older messages to load', () => {
    const history = (from, to) =>
      Array.from({ length: to - from }, (_, index) => {
        const minute = String(from + index).padStart(2, '0')
        return messageOf(`h${minute}`, {
          creation_datetime: `2026-12-29T09:${minute.slice(-2)}:00+00:00`
        })
      })
    const older = history(0, 10)
    const newest = history(10, 60)
    const arrived = messageOf('new')
    /** The answers held back, by page, each let go when the test says so. */
    let answers

    beforeEach(async () => {
      mock.method(messageApi, 'getMessages', async () => ({
        member: newest.toReversed(),
        totalItems: 60
      }))
      await open('a')
      answers = {}
      mock.method(
        messageApi,
        'getMessages',
        ({ page = 1 }) => new Promise((resolve) => (answers[page] = resolve))
      )
    })

    const answerRefresh = () =>
      answers[1]({ member: [arrived, ...newest.toReversed().slice(0, 49)], totalItems: 61 })
    const answerOlder = (totalItems = 61) =>
      answers[2]({ member: [newest[0], ...older.toReversed()], totalItems })

    async function loadBoth() {
      const loads = [store.loadOlderMessages(), store.handleIncomingMessage('a')]
      await settled()
      return loads
    }

    it('keeps both when one arrives while the older ones load', async () => {
      const loads = await loadBoth()
      answerRefresh()
      await settled()
      answerOlder()
      await Promise.all(loads)
      assert.deepEqual(
        heldIds(),
        [...older, ...newest, arrived].map(({ id }) => id)
      )
      assert.equal(store.hasOlderMessages, false)
    })

    it('keeps both when the older ones answer first', async () => {
      const loads = await loadBoth()
      answerOlder(60)
      await settled()
      answerRefresh()
      await Promise.all(loads)
      assert.deepEqual(
        heldIds(),
        [...older, ...newest, arrived].map(({ id }) => id)
      )
      assert.equal(store.totalMessages, 61)
    })

    it('still takes the last refresh asked for, not the last to answer', async () => {
      const first = store.handleIncomingMessage('a')
      await settled()
      const answerFirst = answers[1]
      const second = store.handleIncomingMessage('a')
      await settled()
      answers[1]({ member: [{ ...arrived, content: 'edited' }], totalItems: 61 })
      await second
      answerFirst({ member: [arrived], totalItems: 61 })
      await first
      assert.equal(store.messages.at(-1).content, 'edited')
    })

    it('drops the older ones after a jump elsewhere, and says nothing of their failure', async () => {
      mock.method(messageApi, 'getMessageWindow', async () => ({
        messages: [messageOf('quoted')],
        has_older: true,
        has_newer: true
      }))
      const load = store.loadOlderMessages()
      await store.jumpToMessage('quoted')
      answerOlder()
      await load
      assert.deepEqual(heldIds(), ['quoted'])

      mock.method(messageApi, 'getMessageWindow', () => Promise.reject(new Error('500')))
      const failed = store.loadOlderMessages()
      store.clearCurrentThread()
      await failed
      assert.equal(store.loadOlderError, null)
    })

    it('drops the older ones asked for while a jump was already on its way', async () => {
      const answerWindow = {}
      mock.method(
        messageApi,
        'getMessageWindow',
        (_threadId, { around, before }) =>
          new Promise((resolve) => (answerWindow[around ?? `before ${before}`] = resolve))
      )
      const windowOn = (id) => ({ messages: [messageOf(id)], has_older: true, has_newer: true })
      const firstJump = store.jumpToMessage('quoted')
      answerWindow.quoted(windowOn('quoted'))
      await firstJump

      const secondJump = store.jumpToMessage('other')
      const load = store.loadOlderMessages()
      answerWindow.other(windowOn('other'))
      await secondJump
      answerWindow['before quoted'](windowOn('older'))
      await load
      assert.deepEqual(heldIds(), ['other'])
    })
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
