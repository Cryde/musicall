import assert from 'node:assert/strict'
import { after, before, describe, it } from 'node:test'
import en from '../i18n/en/index.js'
import { i18n } from '../i18n/index.js'
import { requestFailureMessage } from './requestFailure.js'

const noAnswer = { isAxiosError: true, message: 'Network Error' }
const answered = (status, { data, headers = {} } = {}) => ({
  isAxiosError: true,
  message: `Request failed with status code ${status}`,
  response: { status, data, headers }
})
const normalised = (originalError) =>
  Object.assign(new Error(originalError.message), { originalError })

describe('requestFailureMessage', () => {
  it('blames the connection when nothing answered', () => {
    const expected = 'Impossible de joindre MusicAll. Vérifie ta connexion internet et réessaie.'

    assert.equal(requestFailureMessage(noAnswer), expected)
    assert.equal(requestFailureMessage(normalised(noAnswer)), expected)
  })

  it('says in how many minutes to try again, rounded up', () => {
    const tooMany = (seconds) =>
      requestFailureMessage(answered(429, { headers: { 'retry-after': seconds } }))

    assert.equal(
      tooMany('2401'),
      'Trop de tentatives depuis cette connexion internet. Réessaie dans 41 minutes.'
    )
    assert.equal(
      tooMany('12'),
      'Trop de tentatives depuis cette connexion internet. Réessaie dans 1 minute.'
    )
  })

  it('says to try later when the server gives no usable delay', () => {
    const expected = 'Trop de tentatives depuis cette connexion internet. Réessaie plus tard.'

    assert.equal(requestFailureMessage(answered(429)), expected)
    // The header also allows a date, which our API never sends.
    assert.equal(
      requestFailureMessage(
        answered(429, { headers: { 'retry-after': 'Sun, 27 Dec 2026 10:00:00 GMT' } })
      ),
      expected
    )
  })

  it('never repeats the English of a 429 body', () => {
    const message = requestFailureMessage(
      answered(429, { data: { detail: 'Rate Limit Exceeded' } })
    )
    assert.ok(!message.includes('Rate Limit'))
  })

  it('blames the server for a 5xx, whatever its body says', () => {
    const expected = 'Un problème est survenu de notre côté. Réessaie dans quelques minutes.'

    assert.equal(requestFailureMessage(answered(500)), expected)
    assert.equal(
      requestFailureMessage(answered(500, { data: { detail: 'Internal Server Error' } })),
      expected
    )
    assert.equal(requestFailureMessage(answered(502, { data: '<html></html>' })), expected)
  })

  it('does not blame the connection for a fault of the page itself', () => {
    assert.equal(
      requestFailureMessage(new TypeError('x is not a function')),
      'Un problème est survenu de notre côté. Réessaie dans quelques minutes.'
    )
  })

  it('keeps the words of a refusal the API explains', () => {
    assert.equal(
      requestFailureMessage(normalised(answered(400, { data: { detail: 'Tu es déjà connecté' } }))),
      'Tu es déjà connecté'
    )
  })

  describe('in English', () => {
    before(() => {
      i18n.global.setLocaleMessage('en', en)
      i18n.global.locale.value = 'en'
    })

    after(() => {
      i18n.global.locale.value = 'fr'
    })

    it('says the same three things', () => {
      assert.equal(
        requestFailureMessage(noAnswer),
        "Can't reach MusicAll. Check your internet connection and try again."
      )
      assert.equal(
        requestFailureMessage(answered(500)),
        'Something went wrong on our side. Try again in a few minutes.'
      )
      assert.equal(
        requestFailureMessage(answered(429, { headers: { 'retry-after': '3600' } })),
        'Too many attempts from this internet connection. Try again in 60 minutes.'
      )
    })
  })
})
