import assert from 'node:assert/strict'
import { afterEach, beforeEach, describe, it } from 'node:test'
import { effectScope, ref } from 'vue'
import { useFocusReturn } from './useFocusReturn.js'

const TITLE_ID = 'title'
const originalDocument = globalThis.document

/** An element that can be focused while it is on the page. */
function onPage(elements, id) {
  const element = {
    id,
    focus: () => {
      if (elements.has(element)) document.activeElement = element
    }
  }
  elements.add(element)
  return element
}

const drawn = () => new Promise((resolve) => setImmediate(resolve))

describe('useFocusReturn', () => {
  let elements
  let scope
  let title
  let opener

  beforeEach(() => {
    elements = new Set()
    const body = { focus() {} }
    globalThis.document = {
      body,
      activeElement: body,
      getElementById: (id) => [...elements].find((element) => element.id === id) ?? null
    }
    title = onPage(elements, TITLE_ID)
    opener = onPage(elements, 'opener')
    scope = effectScope()
  })
  afterEach(() => {
    scope.stop()
    globalThis.document = originalDocument
  })

  /** Opens a dialog from `opener`, then closes it, `change` being what the page did meanwhile. */
  async function openThenClose(change = () => {}) {
    const isOpen = ref(false)
    scope.run(() => useFocusReturn(isOpen, TITLE_ID))
    opener.focus()
    isOpen.value = true
    document.activeElement = document.body
    await drawn()
    change()
    isOpen.value = false
    await drawn()
  }

  it('gives it back to what opened the dialog', async () => {
    await openThenClose()
    assert.equal(document.activeElement, opener)
  })

  it('falls back on the title when the opener left the page', async () => {
    await openThenClose(() => elements.delete(opener))
    assert.equal(document.activeElement, title)
  })

  it('leaves the focus where something else has put it', async () => {
    const field = onPage(elements, 'field')
    await openThenClose(() => field.focus())
    assert.equal(document.activeElement, field)
  })
})
