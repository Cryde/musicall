import assert from 'node:assert/strict'
import { after, before, describe, it } from 'node:test'
import { TYPES_ANNOUNCE_BAND, TYPES_ANNOUNCE_MUSICIAN } from '../constants/types.js'
import en from '../i18n/en/index.js'
import { i18n } from '../i18n/index.js'
import { LOOKING_FOR_BAND, LOOKING_FOR_MUSICIAN } from './homeSearch.js'
import {
  criteriaForInstrument,
  hasPostedFor,
  instrumentsWithPicked,
  searchStartFor,
  startPromise,
  startQuestions,
  startTitle
} from './memberStart.js'

const BASS = { type: TYPES_ANNOUNCE_MUSICIAN, instrumentId: 'bass', instrumentName: 'Bassiste' }
const RENNES = { name: 'Rennes', latitude: 48.11, longitude: -1.68 }

describe('startQuestions', () => {
  it('asks for both on a new account', () => {
    assert.deepEqual(startQuestions({ criteria: null, city: null }), {
      asksInstrument: true,
      asksCity: true
    })
  })

  it('asks only for what is missing', () => {
    assert.deepEqual(startQuestions({ criteria: null, city: RENNES }), {
      asksInstrument: true,
      asksCity: false
    })
    assert.deepEqual(startQuestions({ criteria: BASS, city: null }), {
      asksInstrument: false,
      asksCity: true
    })
  })

  it('asks nothing once the profile has both', () => {
    assert.equal(startQuestions({ criteria: BASS, city: RENNES }), null)
  })
})

describe('the words of the questions', () => {
  it('names what is asked', () => {
    assert.equal(
      startTitle({ asksInstrument: true, asksCity: true }),
      'De quel instrument joues-tu ?'
    )
    assert.equal(
      startTitle({ asksInstrument: true, asksCity: false }),
      'De quel instrument joues-tu ?'
    )
    assert.equal(startTitle({ asksInstrument: false, asksCity: true }), 'Où joues-tu ?')
  })

  it('names the city once it is known, elided before a vowel', () => {
    assert.equal(
      startPromise(null),
      "Tu verras d'abord les groupes qui te cherchent près de chez toi."
    )
    assert.equal(
      startPromise(RENNES),
      "Tu verras d'abord les groupes qui te cherchent près de Rennes."
    )
    assert.equal(
      startPromise({ name: 'Anvers' }),
      "Tu verras d'abord les groupes qui te cherchent près d'Anvers."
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

    it('takes the city as it is', () => {
      assert.equal(
        startPromise({ name: 'Antwerp' }),
        "You'll see the bands looking for you near Antwerp first."
      )
    })
  })
})

describe('searchStartFor', () => {
  it('looks for a band, with what the profile says', () => {
    assert.deepEqual(searchStartFor({ criteria: BASS, city: RENNES }), {
      initialLookingFor: LOOKING_FOR_BAND,
      initialInstrumentId: 'bass',
      initialCity: RENNES
    })
  })

  it('looks for a musician of any instrument when the member skipped the questions', () => {
    assert.deepEqual(searchStartFor({ criteria: BASS, city: null }, { isStartSkipped: true }), {
      initialLookingFor: LOOKING_FOR_MUSICIAN,
      initialInstrumentId: null,
      initialCity: null
    })
    assert.deepEqual(searchStartFor({ criteria: null, city: RENNES }, { isStartSkipped: true }), {
      initialLookingFor: LOOKING_FOR_MUSICIAN,
      initialInstrumentId: null,
      initialCity: RENNES
    })
  })

  it('fills nothing in when the profile could not be read', () => {
    assert.deepEqual(searchStartFor(null), {
      initialLookingFor: LOOKING_FOR_BAND,
      initialInstrumentId: null,
      initialCity: null
    })
  })
})

describe('criteriaForInstrument', () => {
  it('looks for the bands seeking the picked instrument', () => {
    assert.deepEqual(criteriaForInstrument({ id: 'bass', musician_name: 'Bassiste' }), BASS)
  })
})

describe('instrumentsWithPicked', () => {
  const picked = { instrument: { id: 'bass' }, skillLevel: 'advanced' }

  it('is the picked instrument alone without a profile, or without an instrument on it', () => {
    const alone = [{ instrument_id: 'bass', skill_level: 'advanced' }]
    assert.deepEqual(instrumentsWithPicked(null, picked), alone)
    assert.deepEqual(instrumentsWithPicked({ instruments: [] }, picked), alone)
  })

  it('goes before the ones added meanwhile, which stay', () => {
    const profile = {
      instruments: [
        { instrument_id: 'drums', instrument_name: 'Batteur', skill_level: 'beginner' },
        { instrument_id: 'bass', instrument_name: 'Bassiste', skill_level: 'beginner' }
      ]
    }
    assert.deepEqual(instrumentsWithPicked(profile, picked), [
      { instrument_id: 'bass', skill_level: 'advanced' },
      { instrument_id: 'drums', skill_level: 'beginner' }
    ])
  })
})

describe('hasPostedFor', () => {
  const ad = (type, instrumentId) => ({ type, instrument: { id: instrumentId } })

  it('is true for an ad looking for a band with this instrument', () => {
    assert.equal(hasPostedFor([ad(TYPES_ANNOUNCE_BAND, 'bass')], BASS), true)
  })

  it('is false without an ad, with another instrument, or for a band looking for a bassist', () => {
    assert.equal(hasPostedFor([], BASS), false)
    assert.equal(hasPostedFor([ad(TYPES_ANNOUNCE_BAND, 'drums')], BASS), false)
    assert.equal(hasPostedFor([ad(TYPES_ANNOUNCE_MUSICIAN, 'bass')], BASS), false)
  })
})
