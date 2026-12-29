import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { isForTheOpenConversation, isMessageAlreadyListed } from './messageSignal.js'

describe('isForTheOpenConversation', () => {
  it('is false when nothing is open', () => {
    assert.equal(isForTheOpenConversation('a-conversation', null), false)
  })

  it('is true for the conversation on screen', () => {
    assert.equal(isForTheOpenConversation('the-open-one', 'the-open-one'), true)
  })

  it('is false for another conversation', () => {
    assert.equal(isForTheOpenConversation('another-one', 'the-open-one'), false)
  })

  it('is true on a reconnect, which names no conversation', () => {
    // We know something was missed but not what, so what is on screen counts as stale.
    assert.equal(isForTheOpenConversation(null, 'the-open-one'), true)
  })

  it('is false on a reconnect with nothing open', () => {
    assert.equal(isForTheOpenConversation(null, null), false)
  })
})

describe('isMessageAlreadyListed', () => {
  const listed = [{ '@id': '/api/messages/one' }, { '@id': '/api/messages/two' }]

  it('recognises a message the refetch already added', () => {
    assert.equal(isMessageAlreadyListed(listed, { '@id': '/api/messages/two' }), true)
  })

  it('does not recognise one that is genuinely new', () => {
    assert.equal(isMessageAlreadyListed(listed, { '@id': '/api/messages/three' }), false)
  })

  it('treats an empty conversation as having nothing in it', () => {
    assert.equal(isMessageAlreadyListed([], { '@id': '/api/messages/one' }), false)
  })

  it('treats a message with no identifier as new rather than as a duplicate', () => {
    // Matching on two undefined identifiers would swallow every message after the first. Showing one
    // twice is recoverable on the next refetch; dropping somebody's message is not.
    assert.equal(isMessageAlreadyListed([{}], {}), false)
  })
})
