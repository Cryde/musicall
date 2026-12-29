import assert from 'node:assert/strict'
import { afterEach, beforeEach, describe, it, mock } from 'node:test'
import { chatActionErrorMessage, chatSendErrorMessage } from './chatSendError.js'

// As handleApiError() leaves it when nothing answered.
const unanswered = Object.assign(new Error('Network Error'), {
  originalError: { isAxiosError: true, message: 'Network Error' }
})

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

  it('says the draft is kept when nothing answered', () => {
    assert.equal(
      chatSendErrorMessage(unanswered),
      'Impossible de joindre MusicAll. Ton brouillon est gardé, réessaie.'
    )
  })
})

describe('chatActionErrorMessage', () => {
  const FALLBACK = "Le message n'a pas pu être modifié."

  it('blames the connection rather than show the English of the browser', () => {
    assert.equal(
      chatActionErrorMessage(unanswered, FALLBACK),
      'Impossible de joindre MusicAll. Vérifie ta connexion internet et réessaie.'
    )
  })

  it('leaves a refusal to the server, and says what failed for its breakdowns', () => {
    const refused = { status: 409, message: 'Cet espace est en attente de suppression' }
    assert.equal(chatActionErrorMessage(refused, FALLBACK), refused.message)
    assert.equal(
      chatActionErrorMessage({ status: 500, message: 'Internal Server Error' }, FALLBACK),
      FALLBACK
    )
  })
})
