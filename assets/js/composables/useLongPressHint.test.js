import assert from 'node:assert/strict'
import { beforeEach, describe, it } from 'node:test'
import { nextTick } from 'vue'

const stored = new Map()
let hasNoHover = true
globalThis.window = {
  localStorage: {
    getItem: (key) => stored.get(key) ?? null,
    setItem: (key, value) => stored.set(key, value),
    removeItem: (key) => stored.delete(key)
  },
  matchMedia: (query) => ({
    matches: query === '(hover: none)' && hasNoHover,
    addEventListener() {},
    removeEventListener() {}
  }),
  addEventListener() {},
  removeEventListener() {},
  dispatchEvent() {}
}
globalThis.document = { addEventListener() {}, removeEventListener() {} }
globalThis.Storage = class {}

// VueUse looks for the browser as it loads.
const { mountComposable } = await import('./mountComposable.testHelper.js')
const { useLongPressHint } = await import('./useLongPressHint.js')

/** The hint on a page of its own, as a later visit would show it. */
function visit() {
  const { result, unmount } = mountComposable(useLongPressHint)
  return { hint: result, leave: unmount }
}

describe('useLongPressHint', () => {
  beforeEach(() => {
    stored.clear()
    hasNoHover = true
  })

  it('shows until it is dismissed, then never again on this device', async () => {
    const first = visit()
    assert.equal(first.hint.isShown.value, true)

    first.hint.dismiss()
    await nextTick()
    assert.equal(first.hint.isShown.value, false)
    first.leave()

    const second = visit()
    assert.equal(second.hint.isShown.value, false)
    second.leave()
  })

  it('never shows where a pointer hovers over the messages', () => {
    hasNoHover = false
    const { hint, leave } = visit()
    assert.equal(hint.isShown.value, false)
    leave()
  })
})
