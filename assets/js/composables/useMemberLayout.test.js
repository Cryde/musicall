import assert from 'node:assert/strict'
import { afterEach, beforeEach, describe, it, mock } from 'node:test'
import { createPinia, setActivePinia } from 'pinia'
import bandSpaceApi from '../api/bandSpace/band-space.js'
import { MEMBER_LAYOUT_BAND, MEMBER_LAYOUT_SEARCH } from '../utils/memberHome.js'
import { mountComposable, settled } from './mountComposable.testHelper.js'
import { useMemberLayout } from './useMemberLayout.js'

describe('useMemberLayout', () => {
  let requests
  let mounted

  beforeEach(() => {
    setActivePinia(createPinia())
    requests = []
    mock.method(
      bandSpaceApi,
      'getMyBandSpaces',
      () => new Promise((resolve, reject) => requests.push({ resolve, reject }))
    )
    mounted = mountComposable(() => useMemberLayout())
  })
  afterEach(() => {
    mounted.unmount()
    mock.restoreAll()
  })

  const state = () => {
    const { layout, isWaiting, hasFailed } = mounted.result
    return { layout: layout.value, isWaiting: isWaiting.value, hasFailed: hasFailed.value }
  }

  it('waits for the spaces, then follows them', async () => {
    assert.deepEqual(state(), { layout: null, isWaiting: true, hasFailed: false })

    requests[0].resolve([{ id: 'a' }])
    await settled()
    assert.deepEqual(state(), { layout: MEMBER_LAYOUT_BAND, isWaiting: false, hasFailed: false })
  })

  it('gives the search to a member the server says has no band', async () => {
    requests[0].resolve([])
    await settled()
    assert.deepEqual(state(), { layout: MEMBER_LAYOUT_SEARCH, isWaiting: false, hasFailed: false })
  })

  it('takes a failed list for a failure, never for no band', async () => {
    requests[0].reject(new Error('500'))
    await settled()
    assert.deepEqual(state(), { layout: null, isWaiting: false, hasFailed: true })
  })

  it('keeps the page during a retry, whatever it answers', async () => {
    requests[0].reject(new Error('500'))
    await settled()

    mounted.result.load()
    assert.deepEqual(state(), { layout: null, isWaiting: false, hasFailed: false })
    requests[1].reject(new Error('500'))
    await settled()
    assert.deepEqual(state(), { layout: null, isWaiting: false, hasFailed: true })

    mounted.result.load()
    requests[2].resolve([{ id: 'a' }])
    await settled()
    assert.deepEqual(state(), { layout: MEMBER_LAYOUT_BAND, isWaiting: false, hasFailed: false })
  })
})
