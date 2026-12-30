import '../store/browserGlobals.testHelper.js'
import assert from 'node:assert/strict'
import { afterEach, beforeEach, describe, it, mock } from 'node:test'
import { createPinia } from 'pinia'
import ToastService from 'primevue/toastservice'
import { useBandSpaceChatStore } from '../store/bandSpace/bandSpaceChat.js'
import { mountComposable, settled } from './mountComposable.testHelper.js'
import { useChatPin } from './useChatPin.js'

describe('useChatPin', () => {
  let pin
  let unmount
  let unpinRequests

  beforeEach(() => {
    const pinia = createPinia()
    const mounted = mountComposable(() => useChatPin('b1'), { plugins: [pinia, ToastService] })
    pin = mounted.result
    unmount = mounted.unmount
    unpinRequests = []
    const store = useBandSpaceChatStore(pinia)
    mock.method(store, 'unpinMessage', (_bandSpaceId, messageId) => {
      unpinRequests.push(messageId)
      return new Promise(() => {})
    })
    Object.defineProperty(store, 'pendingPinMessageId', { get: () => unpinRequests.at(-1) ?? null })
  })

  afterEach(() => unmount())

  it('asks once for a message pressed twice, its button staying enabled to keep the focus', async () => {
    const message = { id: 'm1', is_pinned: true }
    pin.togglePin(message)
    pin.togglePin(message)
    await settled()
    assert.equal(pin.isPending(message), true)
    assert.deepEqual(unpinRequests, ['m1'])

    pin.togglePin({ id: 'm2', is_pinned: true })
    assert.deepEqual(unpinRequests, ['m1', 'm2'])
  })
})
