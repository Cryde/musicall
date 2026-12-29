import assert from 'node:assert/strict'
import { afterEach, beforeEach, describe, it } from 'node:test'
import { nextTick, ref } from 'vue'
import { mountComposable } from './mountComposable.testHelper.js'
import { useMessageOverlay } from './useMessageOverlay.js'

describe('what is open over a message', () => {
  let messages
  let over
  let unmount

  beforeEach(() => {
    messages = ref([{ id: 'm1' }, { id: 'm2' }])
    const mounted = mountComposable(() => useMessageOverlay(() => messages.value))
    over = mounted.result
    unmount = mounted.unmount
  })

  afterEach(() => unmount())

  const [first, second] = [{ id: 'm1' }, { id: 'm2' }]

  it('is one thing, on one message', () => {
    over.openOverlay('menu', first)
    assert.equal(over.overlayOf(first), 'menu')
    assert.equal(over.overlayOf(second), null)

    over.openOverlay('picker', second)
    assert.equal(over.overlayOf(first), null)
    assert.equal(over.overlayOf(second), 'picker')
  })

  it('stays open when what it replaced finishes closing', () => {
    over.openOverlay('menu', first)
    over.openOverlay('menu', second)
    over.closeOverlay('menu', 'm1')
    assert.equal(over.overlayOf(second), 'menu')

    over.openOverlay('picker', second)
    over.closeOverlay('menu', 'm2')
    assert.equal(over.overlayOf(second), 'picker')

    over.closeOverlay('picker', 'm2')
    assert.equal(over.overlay.value, null)
  })

  it('keeps its message while it slides away', () => {
    over.openOverlay('sheet', first)
    over.closeOverlay('sheet', 'm1')
    assert.equal(over.overlay.value, null)
    assert.equal(over.overlayMessage.value.id, 'm1')
  })

  it('follows a message that changes', async () => {
    over.openOverlay('sheet', first)
    messages.value = [{ id: 'm1', is_pinned: true }, { id: 'm2' }]
    await nextTick()
    assert.equal(over.overlayMessage.value.is_pinned, true)
    assert.equal(over.overlay.value, 'sheet')
  })

  it('closes with a message that leaves the list, or that its author deletes', async () => {
    over.openOverlay('menu', first)
    await nextTick()
    messages.value = [{ id: 'm2' }]
    await nextTick()
    assert.equal(over.overlay.value, null)

    over.openOverlay('picker', second)
    await nextTick()
    messages.value = [{ id: 'm2', is_deleted: true }]
    await nextTick()
    assert.equal(over.overlay.value, null)
  })
})
