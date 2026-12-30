import assert from 'node:assert/strict'
import { after, afterEach, before, beforeEach, describe, it } from 'node:test'
import { shallowRef } from 'vue'
import { mountComposable } from './mountComposable.testHelper.js'

describe('useEnterConversation', () => {
  let useEnterConversation
  let screen
  let focused
  let mounted
  let composer

  const part = (name) => ({ focus: () => focused.push(name) })

  // VueUse reads the browser once, as it is imported: it has to be there before.
  before(async () => {
    screen = Object.assign(new EventTarget(), { matches: false })
    globalThis.document = { body: {}, activeElement: null }
    globalThis.window = { document: globalThis.document, matchMedia: () => screen }
    ;({ useEnterConversation } = await import('./useEnterConversation.js'))
  })
  after(() => {
    delete globalThis.window
    delete globalThis.document
  })

  beforeEach(() => {
    focused = []
    composer = shallowRef(part('text box'))
    open({ hasKeyboardOnScreen: false })
  })
  afterEach(() => mounted.unmount())

  function open({ hasKeyboardOnScreen }) {
    mounted?.unmount()
    screen.matches = hasKeyboardOnScreen
    mounted = mountComposable(() =>
      useEnterConversation({ header: shallowRef(part('name')), composer })
    )
  }

  it('goes to the text box, or to the name where that would open a keyboard', () => {
    mounted.result.enter()
    assert.deepEqual(focused, ['text box'])

    open({ hasKeyboardOnScreen: true })
    mounted.result.enter()
    assert.deepEqual(focused, ['text box', 'name'])
  })

  it('goes to the name when there is nothing to write in', () => {
    composer.value = null
    mounted.result.enter()
    assert.deepEqual(focused, ['name'])
  })

  it('leaves the focus to a reader who has gone elsewhere meanwhile', async () => {
    document.activeElement = {}
    await mounted.result.enterWhenFocusIsLost()
    assert.deepEqual(focused, [])

    document.activeElement = document.body
    await mounted.result.enterWhenFocusIsLost()
    assert.deepEqual(focused, ['text box'])
  })
})
