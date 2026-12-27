import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { isCardOnlyMessage } from './cardOnlyMessage.js'

const CARD = {
  type: 'task',
  target_id: '01a1a58d',
  label: 'Changer les cordes',
  is_available: true
}

function message(overrides = {}) {
  return {
    content: '',
    image: null,
    voice_note: null,
    reply_to: null,
    attachments: [CARD],
    ...overrides
  }
}

describe('isCardOnlyMessage', () => {
  it('is a message carrying cards and nothing else', () => {
    assert.equal(isCardOnlyMessage(message()), true)
  })

  it('is a poll, whose card says the question and what it answers', () => {
    const poll = { question: 'On en est où ?' }

    assert.equal(
      isCardOnlyMessage(
        message({ attachments: [], poll, content: 'On en est où ?', reply_to: { id: '01a1' } })
      ),
      true
    )
  })

  it('is not one with something for the bubble to hold', () => {
    assert.equal(isCardOnlyMessage(message({ content: 'On en est où ?' })), false)
    assert.equal(isCardOnlyMessage(message({ image: { file_id: '01a1' } })), false)
    assert.equal(isCardOnlyMessage(message({ voice_note: { file_id: '01a1' } })), false)
    assert.equal(isCardOnlyMessage(message({ reply_to: { id: '01a1' } })), false)
  })

  it('is not a message without cards, a direct one included, which has no attachments at all', () => {
    assert.equal(isCardOnlyMessage(message({ attachments: [] })), false)
    assert.equal(isCardOnlyMessage(message({ attachments: undefined })), false)
  })
})
