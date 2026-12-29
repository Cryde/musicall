import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { messageActionItems, messageMenuItems } from './messageActionItems.js'

const EVERYTHING = {
  canReact: true,
  canReply: true,
  canCopy: true,
  canEdit: true,
  canPin: true,
  isPinPending: false,
  canCreateTask: true,
  isTaskPending: false,
  canReport: true,
  canDelete: true
}

const keysOf = (items) => items.map(({ key }) => key)
const itemOf = (key, message, allowed) =>
  messageActionItems(message, allowed).find((item) => item.key === key)

describe('messageActionItems', () => {
  it('offers what the message allows, in the app’s order, the delete last', () => {
    assert.deepEqual(keysOf(messageActionItems({}, EVERYTHING)), [
      'reply',
      'copy',
      'edit',
      'pin',
      'createTask',
      'report',
      'delete'
    ])
    assert.deepEqual(keysOf(messageActionItems({}, { canReport: true, canCopy: true })), [
      'copy',
      'report'
    ])
    assert.deepEqual(messageActionItems({}, {}), [])
  })

  it('unpins what is pinned', () => {
    const pinned = itemOf('pin', { is_pinned: true }, EVERYTHING)
    assert.equal(pinned.labelKey, 'band_space_chat.pin.unpin')
    assert.equal(pinned.icon, 'pi-bookmark-fill')

    const loose = itemOf('pin', { is_pinned: false }, EVERYTHING)
    assert.equal(loose.labelKey, 'band_space_chat.pin.pin')
    assert.equal(loose.icon, 'pi-bookmark')
  })

  it('waits for the pin or the task already asked for', () => {
    const pending = { ...EVERYTHING, isPinPending: true }
    assert.equal(itemOf('pin', {}, pending).isDisabled, true)
    assert.equal(itemOf('createTask', {}, pending).isDisabled, false)
    assert.equal(itemOf('createTask', {}, { ...EVERYTHING, isTaskPending: true }).isDisabled, true)
  })

  it('marks in red what reports or destroys', () => {
    const inRed = messageActionItems({}, EVERYTHING).filter(({ isDanger }) => isDanger)
    assert.deepEqual(keysOf(inRed), ['report', 'delete'])
  })
})

describe('messageMenuItems', () => {
  it('leaves the reply to the button beside the menu', () => {
    assert.deepEqual(keysOf(messageMenuItems({}, EVERYTHING)), [
      'copy',
      'edit',
      'pin',
      'createTask',
      'report',
      'delete'
    ])
    assert.deepEqual(messageMenuItems({}, { canReply: true }), [])
  })
})
