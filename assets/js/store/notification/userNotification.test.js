import '../browserGlobals.testHelper.js'
import assert from 'node:assert/strict'
import { beforeEach, describe, it, mock } from 'node:test'
import { createPinia, setActivePinia } from 'pinia'
import userNotificationApi from '../../api/notification/userNotification.js'
import { useUserNotificationStore } from './userNotification.js'

describe('the notifications that could not be loaded', () => {
  let requests
  let store

  beforeEach(() => {
    setActivePinia(createPinia())
    requests = []
    mock.restoreAll()
    mock.method(console, 'error', () => {})
    mock.method(
      userNotificationApi,
      'getFeed',
      () => new Promise((resolve, reject) => requests.push({ resolve, reject }))
    )
    store = useUserNotificationStore()
  })

  it('says so, and forgets it as soon as they are asked for again', async () => {
    const failed = store.loadFeed()
    requests[0].reject(new Error('500'))
    await failed
    assert.equal(store.hasFeedFailed, true)
    assert.equal(store.isLoading, false)

    const retried = store.loadFeed()
    assert.equal(store.hasFeedFailed, false)
    assert.equal(store.isLoading, true)
    requests[1].resolve({ items: [{ id: 'n' }] })
    await retried
    assert.equal(store.hasFeedFailed, false)
    assert.equal(store.items.length, 1)
  })

  it('keeps the ones already shown', async () => {
    const loaded = store.loadFeed()
    requests[0].resolve({ items: [{ id: 'n' }] })
    await loaded

    const failed = store.loadFeed()
    requests[1].reject(new Error('500'))
    await failed
    assert.equal(store.items.length, 1)
  })

  it('goes by the newest of two loads, whichever answers last', async () => {
    const loads = [store.loadFeed(), store.loadFeed()]
    requests[1].resolve({ items: [{ id: 'new' }] })
    requests[0].reject(new Error('500'))
    await Promise.all(loads)
    assert.equal(store.hasFeedFailed, false)
    assert.deepEqual(
      store.items.map(({ id }) => id),
      ['new']
    )
  })
})
