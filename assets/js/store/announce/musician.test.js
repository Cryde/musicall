import assert from 'node:assert/strict'
import { beforeEach, describe, it, mock } from 'node:test'
import { createPinia, setActivePinia } from 'pinia'
import musicianAnnounceApi from '../../api/announce/musician.js'
import { useMusicianAnnounceStore } from './musician.js'

describe('the last announces that could not be loaded', () => {
  let requests
  let store

  beforeEach(() => {
    setActivePinia(createPinia())
    requests = []
    mock.restoreAll()
    mock.method(
      musicianAnnounceApi,
      'getLastAnnounces',
      () => new Promise((resolve, reject) => requests.push({ resolve, reject }))
    )
    store = useMusicianAnnounceStore()
  })

  it('says so, and stops loading', async () => {
    const load = store.loadLastAnnounces()
    requests[0].reject(new Error('500'))
    await load

    assert.equal(store.hasLastFailed, true)
    assert.equal(store.isLoadingLast, false)
  })

  it('forgets the failure as soon as it is asked again', async () => {
    const failed = store.loadLastAnnounces()
    requests[0].reject(new Error('500'))
    await failed

    const retried = store.loadLastAnnounces()
    assert.equal(store.hasLastFailed, false)
    requests[1].resolve({ member: [{ id: 'drummer' }] })
    await retried
    assert.equal(store.hasLastFailed, false)
    assert.deepEqual(store.lastAnnounces, [{ id: 'drummer' }])
  })

  it('drops the list of the filter shown before', async () => {
    const shown = store.loadLastAnnounces(1)
    requests[0].resolve({ member: [{ id: 'drummer' }] })
    await shown

    const failed = store.loadLastAnnounces()
    requests[1].reject(new Error('500'))
    await failed
    assert.deepEqual(store.lastAnnounces, [])
  })

  it('ignores the failure of a filter another one replaced', async () => {
    const replaced = store.loadLastAnnounces(1)
    const latest = store.loadLastAnnounces(2)
    requests[0].reject(new Error('500'))
    await replaced
    assert.equal(store.hasLastFailed, false)
    assert.equal(store.isLoadingLast, true)

    requests[1].resolve({ member: [{ id: 'drummer' }] })
    await latest
    assert.deepEqual(store.lastAnnounces, [{ id: 'drummer' }])
  })
})
