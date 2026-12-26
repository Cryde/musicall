import '../browserGlobals.testHelper.js'
import assert from 'node:assert/strict'
import { beforeEach, describe, it, mock } from 'node:test'
import { createPinia, setActivePinia } from 'pinia'
import messageApi from '../../api/message/message.js'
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
