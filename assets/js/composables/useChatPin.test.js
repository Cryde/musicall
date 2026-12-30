import '../store/browserGlobals.testHelper.js'
import assert from 'node:assert/strict'
import { afterEach, beforeEach, describe, it, mock } from 'node:test'
import { createPinia } from 'pinia'
import ToastEventBus from 'primevue/toasteventbus'
import ToastService from 'primevue/toastservice'
import bandSpaceChatApi from '../api/bandSpace/band-space-chat.js'
import { MESSAGES_ID } from '../constants/conversationLayout.js'
import { useBandSpaceChatStore } from '../store/bandSpace/bandSpaceChat.js'
import { mountComposable, settled } from './mountComposable.testHelper.js'
import { useChatPin } from './useChatPin.js'

describe('useChatPin', () => {
  let pin
  let store
  let unmount
  let toasts
  const keepToast = (toast) => toasts.push(toast)

  beforeEach(() => {
    window.innerHeight = 667
    globalThis.document = {
      getElementById: (id) =>
        id === MESSAGES_ID ? { getBoundingClientRect: () => ({ bottom: 530 }) } : null
    }
    const pinia = createPinia()
    const mounted = mountComposable(() => useChatPin('b1'), { plugins: [pinia, ToastService] })
    pin = mounted.result
    unmount = mounted.unmount
    store = useBandSpaceChatStore(pinia)
    toasts = []
    ToastEventBus.on('add', keepToast)
  })

  afterEach(() => {
    unmount()
    ToastEventBus.off('add', keepToast)
    mock.restoreAll()
    delete globalThis.document
  })

  it('asks once for a message pressed twice, its button staying enabled to keep the focus', async () => {
    const unpinRequests = []
    mock.method(bandSpaceChatApi, 'unpinMessage', (_bandSpaceId, messageId) => {
      unpinRequests.push(messageId)
      return new Promise(() => {})
    })

    const message = { id: 'm1', is_pinned: true }
    pin.togglePin(message)
    pin.togglePin(message)
    await settled()
    assert.equal(pin.isPending(message), true)
    assert.deepEqual(unpinRequests, ['m1'])

    pin.togglePin({ id: 'm2', is_pinned: true })
    assert.deepEqual(unpinRequests, ['m1', 'm2'])
  })

  describe('undoing an unpin', () => {
    let pinned
    let pinRequests

    beforeEach(async () => {
      pinned = [{ id: 'm1', is_pinned: true }]
      pinRequests = []
      mock.method(bandSpaceChatApi, 'getMessages', async () => ({ member: [] }))
      mock.method(bandSpaceChatApi, 'getPinnedMessages', async () => pinned)
      mock.method(bandSpaceChatApi, 'unpinMessage', async (_bandSpaceId, id) => {
        pinned = []
        return { id, is_pinned: false }
      })
      mock.method(bandSpaceChatApi, 'pinMessage', async (_bandSpaceId, id) => {
        pinRequests.push(id)
        pinned = [{ id, is_pinned: true }]
        return pinned[0]
      })
      await store.loadMessages('b1')
      await store.loadPinnedMessages('b1')
    })

    it('says that it is for the whole band, and pins the message again', async () => {
      await pin.togglePin(store.pinnedMessages[0])
      const [{ detail, data: undo }] = toasts
      assert.equal(detail, 'Message détaché pour tout le groupe.')
      assert.equal(undo.label, 'Annuler')
      assert.equal(undo.isAvailable(), true)

      await undo.run()
      assert.deepEqual(pinRequests, ['m1'])
      assert.equal(undo.isAvailable(), false)
    })

    it('shows above the text box, whatever its height', async () => {
      await pin.togglePin(store.pinnedMessages[0])
      assert.equal(toasts[0].raisedBy, 137)
    })

    it('is not offered once somebody else pinned it again', async () => {
      await pin.togglePin(store.pinnedMessages[0])
      pinned = [{ id: 'm1', is_pinned: true }]
      await store.loadPinnedMessages('b1')
      assert.equal(toasts[0].data.isAvailable(), false)
    })

    it('is not offered on another page', async () => {
      await pin.togglePin(store.pinnedMessages[0])
      unmount()
      assert.equal(toasts[0].data.isAvailable(), false)
    })

    it('says why the server refuses, and offers nothing to undo', async () => {
      mock.method(console, 'error', () => {})
      bandSpaceChatApi.unpinMessage.mock.mockImplementation(async () => {
        throw new Error('réseau')
      })
      await pin.togglePin(store.pinnedMessages[0])
      assert.equal(toasts.length, 1)
      assert.equal(toasts[0].severity, 'error')
      assert.equal(toasts[0].data, undefined)
    })

    it('offers nothing after a pin', async () => {
      await pin.togglePin({ id: 'm3', is_pinned: false })
      assert.deepEqual(pinRequests, ['m3'])
      assert.deepEqual(toasts, [])
    })
  })
})
