import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { isPickedRecipient } from './messageRecipient.js'

describe('isPickedRecipient', () => {
  it('takes a person of the list, not what is typed in the field', () => {
    assert.equal(isPickedRecipient({ id: 'u1', username: 'bassiste' }), true)
    assert.equal(isPickedRecipient('bassiste'), false)
    assert.equal(isPickedRecipient(''), false)
    assert.equal(isPickedRecipient(null), false)
  })
})
