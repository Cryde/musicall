import assert from 'node:assert/strict'
import { afterEach, beforeEach, describe, it, mock } from 'node:test'
import { nextTick, ref, shallowRef } from 'vue'
import { mountComposable, settled } from './mountComposable.testHelper.js'

/** The browser the composable watches: one ResizeObserver, and a tab in front or not. */
let resize = () => {}
const documentListeners = new Map()
class FakeResizeObserver {
  constructor(callback) {
    resize = callback
  }

  observe() {}
  disconnect() {}
}
const elements = new Map()
globalThis.document = {
  visibilityState: 'visible',
  addEventListener: (type, listener) => documentListeners.set(type, listener),
  removeEventListener() {},
  getElementById: (id) => elements.get(id) ?? null
}
globalThis.ResizeObserver = FakeResizeObserver
globalThis.window = { document: globalThis.document, ResizeObserver: FakeResizeObserver }
globalThis.requestAnimationFrame = (callback) => setImmediate(callback)

// VueUse looks for the browser as it loads.
const { useConversationScroll } = await import('./useConversationScroll.js')

const PANE_HEIGHT = 500
/** The bars above the list: a message is placed from there, not from the top of the screen. */
const PANE_TOP = 120
const isMine = (message) => message.author === 'me'

/** A pane that clamps its scroll as a browser does, and tells of it. */
class FakePane {
  constructor(scrollHeight) {
    this.height = scrollHeight
    this.clientHeight = PANE_HEIGHT
    this.position = 0
    this.listeners = []
  }

  get scrollHeight() {
    return Math.max(this.height, this.clientHeight)
  }

  get scrollTop() {
    return this.position
  }

  set scrollTop(value) {
    this.position = Math.max(0, Math.min(value, this.scrollHeight - this.clientHeight))
  }

  addEventListener(_type, listener) {
    this.listeners.push(listener)
  }

  removeEventListener() {}

  getBoundingClientRect() {
    return { top: PANE_TOP, height: this.clientHeight }
  }

  /** A message `offset` pixels down the conversation. */
  messageAt(offset, height) {
    return {
      getBoundingClientRect: () => ({ top: PANE_TOP + offset - this.scrollTop, height }),
      focus: mock.fn()
    }
  }

  /** The reader's own scroll. */
  scrollTo(position) {
    this.scrollTop = position
    for (const listener of this.listeners) listener({ currentTarget: this })
  }

  get distanceToBottom() {
    return this.scrollHeight - this.scrollTop - this.clientHeight
  }
}

describe('useConversationScroll', () => {
  let pane
  let messages
  let isAtTail
  let focusRequest
  let seeing
  let scroll
  let unmount

  beforeEach(async () => {
    documentListeners.clear()
    elements.clear()
    globalThis.document.visibilityState = 'visible'
    pane = new FakePane(2000)
    messages = ref([{ id: 'm1', author: 'lea' }])
    isAtTail = ref(true)
    focusRequest = ref(null)
    mount()
    scroll.scrollToLatest()
    await settled()
  })

  function mount() {
    seeing = []
    const mounted = mountComposable(() =>
      useConversationScroll({
        container: shallowRef(pane),
        content: shallowRef({}),
        messages: () => messages.value,
        isAtTail: () => isAtTail.value,
        isMine,
        onSeeingLatest: (isSeeing) => seeing.push(isSeeing),
        focusRequest: () => focusRequest.value,
        elementIdOf: (id) => id
      })
    )
    scroll = mounted.result
    unmount = mounted.unmount
  }

  afterEach(() => unmount())

  async function grow(height, ...arrived) {
    messages.value = [...messages.value, ...arrived]
    pane.height += height
    await nextTick()
    resize()
  }

  async function setTabVisible(isVisible) {
    globalThis.document.visibilityState = isVisible ? 'visible' : 'hidden'
    documentListeners.get('visibilitychange')()
    await nextTick()
  }

  it('stays at the bottom whatever grows, by however much, and when the pane shrinks', async () => {
    assert.equal(pane.distanceToBottom, 0)
    await grow(20)
    assert.equal(pane.distanceToBottom, 0)
    await grow(900, { id: 'm2', author: 'lea' })
    assert.equal(pane.distanceToBottom, 0)

    pane.clientHeight = 300
    resize()
    assert.equal(pane.distanceToBottom, 0)
    assert.equal(scroll.newBelowCount.value, 0)
    assert.deepEqual(seeing, [true])
  })

  it('never moves a reader higher up, and counts what others write until they are back', async () => {
    pane.scrollTo(400)
    await grow(100, { id: 'm2', author: 'lea' }, { id: 'm3', author: 'me' })
    await grow(100, { id: 'm4', author: 'max' })
    assert.equal(pane.scrollTop, 400)
    assert.equal(scroll.newBelowCount.value, 2)
    assert.deepEqual(seeing, [true, false])

    pane.scrollTo(pane.scrollHeight)
    await nextTick()
    assert.equal(scroll.newBelowCount.value, 0)
    assert.deepEqual(seeing, [true, false, true])
  })

  it('goes to the newest message when asked', async () => {
    pane.scrollTo(400)
    await grow(100, { id: 'm2', author: 'lea' })
    scroll.scrollToLatest()
    await settled()
    assert.equal(pane.distanceToBottom, 0)
    assert.equal(scroll.newBelowCount.value, 0)
    assert.deepEqual(seeing, [true, false, true])
  })

  it('waits for a menu or the picker, then goes on following', async () => {
    const position = pane.scrollTop
    scroll.holdForOverlay(true)
    await grow(20)
    assert.equal(pane.scrollTop, position)

    scroll.holdForOverlay(false)
    assert.equal(pane.distanceToBottom, 0)
  })

  it('shows what came under a menu or the picker, when it does not fit in view', async () => {
    scroll.holdForOverlay(true)
    await grow(400, { id: 'm2', author: 'lea' })
    assert.equal(scroll.newBelowCount.value, 1)

    scroll.holdForOverlay(false)
    await nextTick()
    assert.equal(pane.distanceToBottom, 400)
    assert.equal(scroll.newBelowCount.value, 1)
    assert.deepEqual(seeing, [true, false])
  })

  it('has seen nothing in a background tab, until it comes back', async () => {
    await setTabVisible(false)
    await grow(100, { id: 'm2', author: 'lea' })
    assert.deepEqual(seeing, [true, false])

    await setTabVisible(true)
    assert.deepEqual(seeing, [true, false, true])
  })

  it('keeps the message being read in place while older ones load above it, and one arrives below', async () => {
    pane.scrollTo(0)
    elements.set('m1', pane.messageAt(0, 40))
    await scroll.loadAbove(async () => {
      messages.value = [{ id: 'm0', author: 'lea' }, ...messages.value, { id: 'm2', author: 'lea' }]
      pane.height += 700 + 60
      elements.set('m1', pane.messageAt(700, 40))
    })
    resize()
    assert.equal(pane.scrollTop, 700)
  })

  it('leaves the reader where newer messages start, though they were at the end of the window', async () => {
    isAtTail.value = false
    pane.scrollTo(pane.scrollHeight)
    await scroll.loadBelow(async () => {
      messages.value = [...messages.value, { id: 'm2', author: 'lea' }]
      pane.height += 700
      isAtTail.value = true
      pane.scrollTo(pane.scrollTop)
      resize()
    })
    resize()
    assert.equal(pane.scrollTop, 1500)
    assert.equal(scroll.newBelowCount.value, 1)
  })

  it('is not pulled down from a message it was asked to show, which takes the focus', async () => {
    const shown = pane.messageAt(530, 40)
    elements.set('m1', shown)
    focusRequest.value = { messageId: 'm1' }
    await nextTick()
    resize()
    await settled()
    await settled()
    resize()
    assert.equal(pane.scrollTop, 300)
    assert.equal(scroll.highlightedMessageId.value, 'm1')
    // The browser's own scroll would undo the one above.
    assert.deepEqual(shown.focus.mock.calls[0].arguments, [{ preventScroll: true }])
  })

  it('leaves the newest message once, when what it jumps to replaces it (#1667)', async () => {
    elements.set('pinned', pane.messageAt(530, 40))
    messages.value = [
      { id: 'pinned', author: 'lea' },
      { id: 'next', author: 'lea' }
    ]
    isAtTail.value = false
    focusRequest.value = { messageId: 'pinned' }
    await nextTick()
    resize()
    await settled()
    await settled()
    resize()
    assert.equal(pane.scrollTop, 300)
    assert.deepEqual(seeing, [true, false])
    assert.equal(scroll.newBelowCount.value, 0)
  })

  it('has not seen what is below the message it opens on', async () => {
    unmount()
    messages.value = [...messages.value, { id: 'm2', author: 'lea' }]
    elements.set('m1', pane.messageAt(530, 40))
    focusRequest.value = { messageId: 'm1' }
    mount()
    scroll.focusMessage('m1')
    await settled()
    await settled()
    assert.deepEqual(seeing, [false])

    await grow(100, { id: 'm3', author: 'lea' })
    assert.equal(scroll.newBelowCount.value, 1)
    pane.scrollTo(pane.scrollHeight)
    await nextTick()
    assert.deepEqual(seeing, [false, true])
  })

  it('goes on following when the message to show is not there', async () => {
    focusRequest.value = { messageId: 'gone' }
    await settled()
    await settled()
    await grow(100)
    assert.equal(pane.distanceToBottom, 0)
  })
})
