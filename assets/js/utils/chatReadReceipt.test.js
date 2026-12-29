import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { readReceiptLabel } from './chatReadReceipt.js'

/**
 * Pins the French the chat pane prints under its last message, and the point past which it counts
 * instead of naming.
 *
 * Run with `npm test`.
 */

/** Members with no name of their own in the band, so both lists are the same. */
const readBy = (...names) => ({ read_by_usernames: names, read_by_display_names: names })

describe('readReceiptLabel', () => {
  it('says nothing when nobody has read the message', () => {
    assert.equal(readReceiptLabel(readBy()), '')
  })

  it('says nothing when the field is missing, which is what an empty pane hands it', () => {
    assert.equal(readReceiptLabel(null), '')
    assert.equal(readReceiptLabel({}), '')
  })

  it('names a single reader', () => {
    assert.equal(readReceiptLabel(readBy('batteur')), 'Vu par batteur')
  })

  it('joins two readers with « et »', () => {
    assert.equal(readReceiptLabel(readBy('batteur', 'guitariste')), 'Vu par batteur et guitariste')
  })

  it('joins three readers with commas and a final « et »', () => {
    assert.equal(
      readReceiptLabel(readBy('batteur', 'chanteuse', 'guitariste')),
      'Vu par batteur, chanteuse et guitariste'
    )
  })

  it('counts the rest past three, never « et 1 autre »', () => {
    assert.equal(
      readReceiptLabel(readBy('batteur', 'chanteuse', 'guitariste', 'pianiste')),
      'Vu par batteur, chanteuse et 2 autres'
    )
    assert.equal(
      readReceiptLabel(readBy('batteur', 'chanteuse', 'guitariste', 'pianiste', 'violoniste')),
      'Vu par batteur, chanteuse et 3 autres'
    )
  })

  it('leaves out who is looking, by username since two members can share a name', () => {
    const message = {
      read_by_usernames: ['lea', 'admin', 'tom'],
      read_by_display_names: ['Léa', 'Alex', 'Alex']
    }
    assert.equal(readReceiptLabel(message, 'admin'), 'Vu par Léa et Alex')
    assert.equal(readReceiptLabel(readBy('admin'), 'admin'), '')
  })
})
