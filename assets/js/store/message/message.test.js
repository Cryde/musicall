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
    mock.method(messageApi, 'getMessageWindow', (_threadId, { around, before, after }) => {
      const answer = Promise.withResolvers()
      windows[around ?? before ?? after] = answer
      return answer.promise
    })
    return windows
  }

  async function receive(id) {
    pages.a = [...pages.a, messageOf(id)]
    await store.handleIncomingMessage({ threadId: 'a', messageId: id })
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
    await Promise.all([open('a'), store.handleIncomingMessage({ threadId: 'a', messageId: null })])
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
    await store.handleIncomingMessage({ threadId: 'a', messageId: null })
    assert.equal(markRead.mock.callCount(), 0)
    assert.deepEqual(heldIds(), ['a1'])
    assert.equal(store.loadError, null)
  })

  describe('when more were missed than a page holds (#1683)', () => {
    const late = (id) => messageOf(id, { creation_datetime: '2026-12-29T12:00:00+00:00' })

    beforeEach(async () => {
      threads[0].unread_count = 0
      await open('a')
      markRead.mock.resetCalls()
      mock.method(messageApi, 'getMessages', async () => ({
        member: [late('a62'), late('a61')],
        totalItems: 62
      }))
      threads[0].unread_count = 61
    })

    const reconnect = () => store.handleIncomingMessage({ threadId: 'a', messageId: null })

    it('starts again from the newest ones, for who was reading them', async () => {
      await reconnect()
      assert.deepEqual(heldIds(), ['a61', 'a62'])
      assert.equal(store.isAtTail, true)
      assert.equal(store.hasOlderMessages, true)
      assert.equal(markRead.mock.callCount(), 1)
    })

    it('keeps what is read higher up, the missing ones being loaded on the way down', async () => {
      await store.setSeeingLatest(false)
      await reconnect()
      assert.deepEqual(heldIds(), ['a1'])
      assert.equal(store.isAtTail, false)
      assert.equal(store.hasOlderMessages, false)
      assert.equal(store.hasNewerMessages, true)
      assert.equal(markRead.mock.callCount(), 0)

      const windows = holdWindows()
      const newer = store.loadNewerMessages()
      windows.a1.resolve({ messages: [late('a60'), late('a61'), late('a62')], has_newer: false })
      await newer
      assert.deepEqual(heldIds(), ['a1', 'a60', 'a61', 'a62'])
      assert.equal(store.isAtTail, true)
      await store.setSeeingLatest(true)
      assert.equal(markRead.mock.callCount(), 1)
    })

    it('goes to the message the reader sends from there', async () => {
      await store.setSeeingLatest(false)
      await reconnect()
      mock.method(messageApi, 'postMessageInThread', async () => late('a62'))
      await store.postMessageInThread({ threadId: 'a', content: 'Salut' })
      assert.deepEqual(heldIds(), ['a61', 'a62'])
      assert.equal(store.isAtTail, true)
    })
  })

  it('is marked read once, when the refresh of a read overtakes the one of an arrival (#1683)', async () => {
    threads[0].unread_count = 0
    await open('a')
    markRead.mock.resetCalls()
    mock.timers.enable({ apis: ['setTimeout'] })
    const overtaken = Promise.withResolvers()
    mock.method(messageApi, 'getMessages', () => overtaken.promise, { times: 1 })
    const arrival = receive('a2')
    await settled()

    for (let i = 0; i < 2; i++) {
      store.handleThreadRead('a')
      mock.timers.runAll()
      await settled()
    }
    overtaken.resolve({ member: pages.a.toReversed(), totalItems: 2 })
    await arrival

    assert.deepEqual(heldIds(), ['a1', 'a2'])
    assert.equal(markRead.mock.callCount(), 1)
    mock.timers.reset()
  })

  describe('when messages arrive (#1678)', () => {
    let requests

    /** What is asked of the server, in order, each answered at once unless a test holds it back. */
    beforeEach(async () => {
      await open('a')
      requests = []
      const record = (name, target, method) => {
        const answer = target[method]
        mock.method(target, method, (...args) => {
          requests.push(name)
          return answer(...args)
        })
      }
      record('messages', messageApi, 'getMessages')
      record('read', messageApi, 'markThreadAsRead')
      record('inbox', messageApi, 'getThreads')
      record('badges', useNotificationStore(), 'loadNotifications')
    })

    const signal = (messageId, threadId = 'a') =>
      store.handleIncomingMessage({ threadId, messageId })

    function holdInbox() {
      const answers = []
      mock.method(messageApi, 'getThreads', () => {
        const answer = Promise.withResolvers()
        answers.push(answer)
        return answer.promise
      })
      return answers
    }

    it('shows the message first, then marks it read, then reads the inbox and the badges', async () => {
      await receive('a2')
      await settled()
      assert.deepEqual(heldIds(), ['a1', 'a2'])
      assert.deepEqual(requests, ['messages', 'read', 'badges', 'inbox'])
    })

    it('shows it without waiting for the inbox', async () => {
      holdInbox()
      await receive('a2')
      await receive('a3')
      assert.deepEqual(heldIds(), ['a1', 'a2', 'a3'])
    })

    it('shows the next one without waiting for the read mark of this one', async () => {
      mock.method(messageApi, 'markThreadAsRead', () => new Promise(() => {}))
      await receive('a2')
      await receive('a3')
      assert.deepEqual(heldIds(), ['a1', 'a2', 'a3'])
    })

    it('refreshes twice for five at once, and holds them all', async () => {
      const five = ['a2', 'a3', 'a4', 'a5', 'a6']
      const arrivals = five.map((id) => receive(id))
      await Promise.all(arrivals)
      await settled()
      assert.deepEqual(heldIds(), ['a1', ...five])
      for (const name of ['messages', 'read', 'inbox', 'badges']) {
        assert.equal(requests.filter((request) => request === name).length, 2, name)
      }
    })

    it('leaves the pane and the read mark alone for another conversation', async () => {
      await signal('b2', 'b')
      await settled()
      assert.deepEqual(requests, ['inbox', 'badges'])
    })

    it('asks for the badges alone when the inbox was never opened', async () => {
      setActivePinia(createPinia())
      const badges = mock.method(useNotificationStore(), 'loadNotifications', async () => {})
      await useMessageStore().handleIncomingMessage({ threadId: 'a', messageId: 'a2' })
      assert.deepEqual(requests, [])
      assert.equal(badges.mock.callCount(), 1)
    })

    it('leaves an open channel to the band chat, on a reconnect too', async () => {
      await store.selectThread(threadOf('band'))
      requests.length = 0
      await signal(null, null)
      await settled()
      assert.deepEqual(requests, ['inbox', 'badges'])
    })

    it('refreshes the conversation opened meanwhile, not the one the signal was about', async () => {
      const held = Promise.withResolvers()
      mock.method(messageApi, 'getMessages', () => held.promise, { times: 1 })
      const first = signal('a2')
      const second = signal('a3')
      await settled()
      await open('b')
      held.resolve({ member: [messageOf('a2')], totalItems: 2 })
      await Promise.all([first, second])
      assert.deepEqual(heldIds(), ['b1'])
    })

    it('stays read when the inbox answers from before the reader came down to it', async () => {
      await store.setSeeingLatest(false)
      const answers = holdInbox()
      await receive('a2')
      await settled()
      await store.setSeeingLatest(true)
      assert.equal(requests.filter((request) => request === 'read').length, 1)

      answers[0].resolve({ member: [metaOf('a'), metaOf('b')] })
      await settled()
      assert.equal(threadOf('a').unread_count, 0)
      assert.equal(threadOf('b').unread_count, 1)
    })

    it('counts what arrived after the reader left the newest message', async () => {
      await store.setSeeingLatest(false)
      await receive('a2')
      await settled()
      assert.equal(threadOf('a').unread_count, 1)
      assert.ok(!requests.includes('read'))
    })

    describe('sent by the reader', () => {
      const ME = { id: 'me', username: 'me', display_name: 'Moi' }
      const sent = messageOf('mine', { author: ME, content_preview: 'mine' })
      let send

      beforeEach(() => {
        send = Promise.withResolvers()
        mock.method(messageApi, 'postMessageInThread', () => send.promise)
      })

      function answerSend() {
        pages.a = [...pages.a, sent]
        send.resolve(sent)
      }

      it('asks for nothing once the send was answered', async () => {
        const post = store.postMessageInThread({ threadId: 'a', content: 'mine' })
        answerSend()
        await post
        await signal('mine')
        await settled()
        assert.deepEqual(requests, [])
        assert.deepEqual(heldIds(), ['a1', 'mine'])
        assert.equal(threadOf('a').thread.last_message.content_preview, 'mine')
      })

      it('asks for nothing when its signal comes before the answer', async () => {
        const post = store.postMessageInThread({ threadId: 'a', content: 'mine' })
        const signalled = signal('mine')
        await settled()
        answerSend()
        await Promise.all([post, signalled])
        await settled()
        assert.deepEqual(requests, [])
        assert.deepEqual(heldIds(), ['a1', 'mine'])
      })

      it('stays on the inbox row when a list asked for before it answers after it', async () => {
        const rowEndingWith = (last_message) => ({
          member: [metaOf('a', { last_message }), metaOf('b')]
        })
        const answers = holdInbox()
        await signal('b2', 'b')
        const post = store.postMessageInThread({ threadId: 'a', content: 'mine' })
        answerSend()
        await post
        await signal('mine')
        const before = messageOf('a1', { creation_datetime: '2026-12-29T09:59:00+00:00' })
        answers[0].resolve(rowEndingWith(before))
        await settled()
        assert.equal(threadOf('a').thread.last_message.id, 'mine')

        await signal('b3', 'b')
        const after = messageOf('a3', { creation_datetime: '2026-12-29T10:01:00+00:00' })
        answers[1].resolve(rowEndingWith(after))
        await settled()
        assert.equal(threadOf('a').thread.last_message.id, 'a3')
      })

      it('shows what somebody else sent meanwhile', async () => {
        const post = store.postMessageInThread({ threadId: 'a', content: 'mine' })
        const arrival = receive('a2')
        answerSend()
        await Promise.all([post, arrival])
        assert.deepEqual(new Set(heldIds()), new Set(['a1', 'a2', 'mine']))
      })

      it('shows what they sent from another tab or device', async () => {
        pages.a = [...pages.a, sent]
        await signal('mine')
        assert.deepEqual(heldIds(), ['a1', 'mine'])
      })

      it('keeps it on screen when the conversation was still loading', async () => {
        const page = Promise.withResolvers()
        mock.method(messageApi, 'getMessages', () => page.promise, { times: 1 })
        const opened = open('a')
        const post = store.postMessageInThread({ threadId: 'a', content: 'mine' })
        answerSend()
        await post
        await signal('mine')
        page.resolve({ member: [messageOf('a1')], totalItems: 1 })
        await opened
        assert.deepEqual(heldIds(), ['a1', 'mine'])
      })
    })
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
      const loads = [
        store.loadOlderMessages(),
        store.handleIncomingMessage({ threadId: 'a', messageId: null })
      ]
      await settled()
      return loads
    }

    it('still offers them once the reader has sent as many as there are left', async () => {
      for (const { id } of older) {
        const sent = messageOf(`mine-${id}`)
        mock.method(messageApi, 'postMessageInThread', async () => sent)
        await store.postMessageInThread({ threadId: 'a', content: 'mine' })
        await store.handleIncomingMessage({ threadId: 'a', messageId: sent.id })
      }
      assert.equal(heldIds().length, 60)
      assert.equal(store.hasOlderMessages, true)
    })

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
      mock.timers.enable({ apis: ['setTimeout'] })
      store.handleThreadRead('a')
      mock.timers.runAll()
      const answerRead = answers[1]
      const arrival = store.handleIncomingMessage({ threadId: 'a', messageId: null })
      await settled()
      answers[1]({ member: [{ ...arrived, content: 'edited' }], totalItems: 61 })
      await arrival
      answerRead({ member: [arrived], totalItems: 61 })
      await settled()
      assert.equal(store.messages.at(-1).content, 'edited')
      mock.timers.reset()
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
  })

  describe('jumping away from its newest messages (#1667)', () => {
    let windows

    beforeEach(async () => {
      mock.method(messageApi, 'getMessages', async () => ({
        member: pages.a.toReversed(),
        totalItems: 60
      }))
      await open('a')
      windows = holdWindows()
    })

    it('stays at them when the second of two jumps in a row fails', async () => {
      const jumps = [store.jumpToMessage('older'), store.jumpToMessage('quoted')]
      windows.older.resolve(windowOn('older'))
      windows.quoted.reject(new Error('500'))
      await Promise.all(jumps)

      assert.deepEqual(heldIds(), ['a1'])
      assert.equal(store.isAtTail, true)
      assert.equal(store.hasOlderMessages, true)
      assert.notEqual(store.jumpError, null)
    })

    it('shows what arrives during a jump that then fails', async () => {
      const jump = store.jumpToMessage('quoted')
      await receive('a2')
      assert.deepEqual(heldIds(), ['a1', 'a2'])
      windows.quoted.reject(new Error('500'))
      await jump

      assert.deepEqual(heldIds(), ['a1', 'a2'])
    })

    it('shows and reads what was arriving when a jump that then fails started', async () => {
      threads[0].unread_count = 1
      markRead.mock.resetCalls()
      const newest = Promise.withResolvers()
      mock.method(messageApi, 'getMessages', () => newest.promise)
      const arrival = store.handleIncomingMessage({ threadId: 'a', messageId: null })
      await settled()
      const jump = store.jumpToMessage('quoted')
      newest.resolve({ member: [messageOf('a2'), messageOf('a1')], totalItems: 61 })
      await arrival
      windows.quoted.reject(new Error('500'))
      await jump

      assert.deepEqual(heldIds(), ['a1', 'a2'])
      assert.equal(markRead.mock.callCount(), 1)
    })

    it('stays on a message already there, asked for after the one still on its way', async () => {
      const jump = store.jumpToMessage('quoted')
      await store.jumpToMessage('a1')
      windows.quoted.resolve(windowOn('quoted'))
      await jump

      assert.deepEqual(heldIds(), ['a1'])
      assert.deepEqual(store.focusRequest, { messageId: 'a1' })
    })

    it('neither lands nor says it failed once the conversation is opened again', async () => {
      for (const answer of ['resolve', 'reject']) {
        const jump = store.jumpToMessage('quoted')
        store.clearCurrentThread()
        await open('a')
        windows.quoted[answer](answer === 'resolve' ? windowOn('quoted') : new Error('500'))
        await jump

        assert.deepEqual(heldIds(), ['a1'])
        assert.equal(store.jumpError, null)
      }
    })

    it('keeps what arrives during a jump out of the messages it lands on', async () => {
      const newest = Promise.withResolvers()
      mock.method(messageApi, 'getMessages', () => newest.promise)
      const jump = store.jumpToMessage('quoted')
      const arrival = store.handleIncomingMessage({ threadId: 'a', messageId: null })
      await settled()
      windows.quoted.resolve(windowOn('quoted'))
      await jump
      newest.resolve({ member: [messageOf('a2'), messageOf('a1')], totalItems: 61 })
      await arrival

      assert.deepEqual(heldIds(), ['quoted'])
      assert.equal(store.hasNewerMessages, true)
    })

    it('lands on its message, though the reader sent one meanwhile', async () => {
      mock.method(messageApi, 'postMessageInThread', async () => messageOf('a2'))
      const jump = store.jumpToMessage('quoted')
      await store.postMessageInThread({ threadId: 'a', content: 'Salut' })
      assert.deepEqual(heldIds(), ['a1', 'a2'])

      windows.quoted.resolve(windowOn('quoted'))
      await jump
      assert.deepEqual(heldIds(), ['quoted'])
    })
  })

  describe('from an old part of it', () => {
    let windows

    beforeEach(async () => {
      await open('a')
      windows = holdWindows()
      const jump = store.jumpToMessage('read')
      windows.read.resolve(windowOn('read'))
      await jump
    })

    const PAGES = [
      { side: 'older', load: 'loadOlderMessages', error: 'loadOlderError' },
      { side: 'newer', load: 'loadNewerMessages', error: 'loadNewerError' }
    ]

    for (const { side, load, error } of PAGES) {
      it(`drops the ${side} ones asked for while a jump was already on its way`, async () => {
        const jump = store.jumpToMessage('quoted')
        const page = store[load]()
        windows.quoted.resolve(windowOn('quoted'))
        await jump
        windows.read.resolve(windowOn('late', { has_older: false, has_newer: false }))
        await page

        assert.deepEqual(heldIds(), ['quoted'])
        assert.equal(store.hasOlderMessages, true)
        assert.equal(store.hasNewerMessages, true)
      })

      it(`says the ${side} ones failed, unless a jump left where they were asked for`, async () => {
        const failed = store[load]()
        windows.read.reject(new Error('500'))
        await failed
        assert.notEqual(store[error], null)

        const late = store[load]()
        const jump = store.jumpToMessage('quoted')
        windows.quoted.resolve(windowOn('quoted'))
        await jump
        windows.read.reject(new Error('500'))
        await late
        assert.equal(store[error], null)
      })
    }

    it('stays at the newest message, reached while a jump that then fails was on its way', async () => {
      const page = store.loadNewerMessages()
      const jump = store.jumpToMessage('quoted')
      const newest = messageOf('newest', { creation_datetime: '2026-12-29T11:00:00+00:00' })
      windows.read.resolve(windowOn('newest', { has_newer: false, messages: [newest] }))
      await page
      windows.quoted.reject(new Error('500'))
      await jump

      assert.deepEqual(heldIds(), ['read', 'newest'])
      assert.equal(store.isAtTail, true)
      assert.equal(store.hasOlderMessages, true)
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
