import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { asRiderLanguage, inRiderLanguage } from './riderLanguage.js'

describe('the language of a rider (#1498)', () => {
  it('is French or English, French for any other', () => {
    assert.equal(asRiderLanguage('en'), 'en')
    assert.equal(asRiderLanguage('fr'), 'fr')
    assert.equal(asRiderLanguage('de'), 'fr')
    assert.equal(asRiderLanguage(undefined), 'fr')
  })

  it('writes a text given per language in that language, and one given once as it is', () => {
    const text = { fr: 'Praticable', en: 'Riser' }

    assert.equal(inRiderLanguage(text, 'en'), 'Riser')
    assert.equal(inRiderLanguage(text, 'fr'), 'Praticable')
    assert.equal(inRiderLanguage('KICK IN', 'en'), 'KICK IN')
  })
})
