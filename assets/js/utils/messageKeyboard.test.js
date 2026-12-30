import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { messageIndexAfterKey } from './messageKeyboard.js'

describe('messageIndexAfterKey', () => {
  it('goes to the message above or below, and stops at either end', () => {
    assert.equal(messageIndexAfterKey('ArrowUp', 2, 4), 1)
    assert.equal(messageIndexAfterKey('ArrowUp', 0, 4), 0)
    assert.equal(messageIndexAfterKey('ArrowDown', 2, 4), 3)
    assert.equal(messageIndexAfterKey('ArrowDown', 3, 4), 3)
  })

  it('goes to the first and the last message held', () => {
    assert.equal(messageIndexAfterKey('Home', 2, 4), 0)
    assert.equal(messageIndexAfterKey('End', 2, 4), 3)
  })

  it('leaves every other key alone', () => {
    assert.equal(messageIndexAfterKey('Enter', 2, 4), null)
    assert.equal(messageIndexAfterKey('PageUp', 2, 4), null)
    assert.equal(messageIndexAfterKey('a', 2, 4), null)
  })
})
