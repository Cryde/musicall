import assert from 'node:assert/strict'
import { afterEach, beforeEach, describe, it, mock } from 'node:test'
import { chatSendErrorMessage } from './chatSendError.js'

describe('chatSendErrorMessage', () => {
  beforeEach(() => mock.method(console, 'error', () => {}))
  afterEach(() => mock.restoreAll())

  it('words the rate limit itself', () => {
    assert.equal(
      chatSendErrorMessage({ status: 429, message: 'Too Many Requests' }),
      'Trop de messages envoyés. Patiente un instant.'
    )
  })

  it('leaves any other refusal to the server, and words what is not one', () => {
    assert.equal(
      chatSendErrorMessage({ status: 422, message: 'Deux réponses sont identiques' }),
      'Deux réponses sont identiques'
    )
    assert.equal(
      chatSendErrorMessage({ message: 'Network Error' }),
      "Le message n'a pas pu être envoyé."
    )
  })
})
