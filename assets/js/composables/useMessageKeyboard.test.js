import assert from 'node:assert/strict'
import { beforeEach, describe, it } from 'node:test'
import { shallowRef } from 'vue'
import { useMessageKeyboard } from './useMessageKeyboard.js'

globalThis.Node = { DOCUMENT_POSITION_PRECEDING: 2, DOCUMENT_POSITION_FOLLOWING: 4 }

const VIEW_HEIGHT = 300
const MESSAGE_HEIGHT = 100

let focused = null

/** What the composable reads of an element, with the few selectors it uses. */
class FakeElement {
  constructor(tag, attributes = {}, children = []) {
    this.tag = tag
    this.attributes = attributes
    this.children = children
    this.disabled = attributes.disabled !== undefined
    this.isContentEditable = attributes.contenteditable === 'true'
    this.tabIndex = Number(attributes.tabindex ?? (['button', 'a', 'input'].includes(tag) ? 0 : -1))
    this.isDrawn = true
    this.top = 0
    this.height = MESSAGE_HEIGHT
    for (const child of children) child.parent = this
  }

  matches(selector) {
    return selector.split(', ').some((part) => {
      const [, tag, name, value] = part.match(/^([a-z]*)(?:\[([a-z-]+)(?:="(.*)")?\])?$/)
      if (tag && tag !== this.tag) return false
      if (!name) return true
      const attribute = this.attributes[name]
      return value === undefined ? attribute !== undefined : attribute === value
    })
  }

  closest(selector) {
    return this.matches(selector) ? this : (this.parent?.closest(selector) ?? null)
  }

  descendants() {
    return this.children.flatMap((child) => [child, ...child.descendants()])
  }

  querySelectorAll(selector) {
    return this.descendants().filter((element) => element.matches(selector))
  }

  root() {
    return this.parent?.root() ?? this
  }

  compareDocumentPosition(other) {
    if (other === this) return 0
    const order = [this.root(), ...this.root().descendants()]
    return order.indexOf(other) < order.indexOf(this)
      ? Node.DOCUMENT_POSITION_PRECEDING
      : Node.DOCUMENT_POSITION_FOLLOWING
  }

  getClientRects() {
    return this.isDrawn ? [{}] : []
  }

  getBoundingClientRect() {
    const top = this.top - (this.parent?.scrollTop ?? 0)
    return { top, height: this.height, bottom: top + this.height }
  }

  focus() {
    focused = this
  }
}

const button = (attributes) => new FakeElement('button', attributes)
const message = (...children) =>
  new FakeElement('div', { 'data-message': '', tabindex: '-1' }, children)

describe('useMessageKeyboard', () => {
  let list
  let messages
  let loadOlder
  let endOfList
  let handleKeydown

  beforeEach(() => {
    loadOlder = button()
    messages = [1, 2, 3, 4, 5].map(() => message(button(), button()))
    for (const [index, element] of messages.entries()) element.top = index * MESSAGE_HEIGHT
    list = new FakeElement('div', { tabindex: '0' }, [loadOlder, ...messages])
    list.height = VIEW_HEIGHT
    list.scrollTop = 200
    endOfList = new FakeElement('span', { tabindex: '-1' })
    focused = list
    ;({ handleKeydown } = useMessageKeyboard(shallowRef(list), shallowRef(endOfList)))
  })

  /** @returns {boolean} whether the key was taken from the browser */
  function press(key, modifiers = {}) {
    let isPrevented = false
    handleKeydown({
      key,
      target: focused,
      defaultPrevented: false,
      preventDefault: () => {
        isPrevented = true
      },
      ...modifiers
    })
    return isPrevented
  }

  const tab = () => press('Tab')
  const tabBack = () => press('Tab', { shiftKey: true })

  it('stops on one message and what it holds, then leaves the list', () => {
    focused = loadOlder
    for (const stop of [messages[4], ...messages[4].children]) {
      assert.equal(tab(), true)
      assert.equal(focused, stop)
    }

    assert.equal(tab(), false)
    assert.equal(focused, endOfList)
  })

  it('goes back the way it came', () => {
    focused = messages[4].children[1]
    for (const stop of [messages[4].children[0], messages[4], loadOlder, list]) {
      assert.equal(tabBack(), true)
      assert.equal(focused, stop)
    }

    assert.equal(tabBack(), false)
    assert.equal(focused, list)
  })

  it('enters by the last message in view, for a reader up in the history', () => {
    list.scrollTop = 0
    focused = loadOlder
    tab()
    assert.equal(focused, messages[2])

    list.scrollTop = 0
    focused = list
    press('ArrowUp')
    assert.equal(focused, messages[2])
  })

  it('goes to the first and the last one from the list itself too', () => {
    focused = list
    press('Home')
    assert.equal(focused, messages[0])

    focused = loadOlder
    list.scrollTop = 0
    press('End')
    assert.equal(focused, messages[4])
  })

  it('goes from message to message, wherever the focus is in the one it leaves', () => {
    focused = messages[4].children[1]
    assert.equal(press('ArrowUp'), true)
    assert.equal(focused, messages[3])
    press('Home')
    assert.equal(focused, messages[0])
    press('ArrowDown')
    assert.equal(focused, messages[1])
    press('End')
    assert.equal(focused, messages[4])
  })

  it('brings the message it goes to into view', () => {
    focused = messages[2]
    press('Home')
    const { top } = messages[0].getBoundingClientRect()
    assert.ok(top >= 0 && top + MESSAGE_HEIGHT <= VIEW_HEIGHT)
  })

  it('passes over what cannot take the focus', () => {
    const [first, second] = messages[4].children
    first.disabled = true
    focused = messages[4]
    tab()
    assert.equal(focused, second)

    first.disabled = false
    first.isDrawn = false
    focused = messages[4]
    tab()
    assert.equal(focused, second)
  })

  it('stops on the box a message is edited in', () => {
    const editBox = new FakeElement('div', { contenteditable: 'true' })
    messages[4].children[0].children = [editBox]
    editBox.parent = messages[4].children[0]
    focused = messages[4].children[0]
    tab()
    assert.equal(focused, editBox)
  })

  it('leaves the arrows to what moves with them', () => {
    const fields = [
      new FakeElement('input'),
      new FakeElement('div', { contenteditable: 'true' }),
      new FakeElement('div', { role: 'radiogroup' }, [button()])
    ]
    for (const field of fields) {
      field.parent = messages[4]
      focused = field.children[0] ?? field
      const before = focused
      assert.equal(press('ArrowUp'), false)
      assert.equal(press('End'), false)
      assert.equal(focused, before)
    }
  })

  it('leaves the shortcuts of the browser alone, and a key already used', () => {
    focused = messages[2]
    for (const modifier of ['altKey', 'ctrlKey', 'metaKey', 'shiftKey', 'defaultPrevented']) {
      assert.equal(press('ArrowUp', { [modifier]: true }), false)
      assert.equal(focused, messages[2])
    }
  })

  it('has nowhere to go in an empty conversation but out', () => {
    list.children = []
    assert.equal(press('ArrowDown'), false)
    assert.equal(tab(), false)
    assert.equal(focused, endOfList)
  })
})
