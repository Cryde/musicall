import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { isUnresolvedCity, resolveTypedCity, sameCity } from './cityPick.js'

/**
 * Typing « Lyon » and submitting before picking a suggestion ran the search with no location at
 * all. These pin the fallback: the first suggestion, and nothing invented when there is none.
 *
 * Run with `npm test`.
 */

const LYON = { name: 'Lyon', context: 'Rhône, France', latitude: 45.76, longitude: 4.83 }
const LYONS = { name: 'Lyons-la-Forêt', context: 'Eure, France', latitude: 49.4, longitude: 1.47 }

describe('resolveTypedCity', () => {
  it('keeps a picked city', () => {
    assert.equal(resolveTypedCity(LYONS, [LYON]), LYONS)
  })

  it('takes the first suggestion for typed text', () => {
    assert.equal(resolveTypedCity('lyon', [LYON, LYONS]), LYON)
  })

  it('leaves the text alone when nothing matched', () => {
    assert.equal(resolveTypedCity('xyzzy', []), 'xyzzy')
  })

  it('does not guess from a single letter', () => {
    assert.equal(resolveTypedCity('l', [LYON]), 'l')
  })

  it('keeps an empty field empty', () => {
    assert.equal(resolveTypedCity(null, [LYON]), null)
  })
})

describe('isUnresolvedCity', () => {
  it('flags text that no suggestion settled, one letter included', () => {
    assert.equal(isUnresolvedCity('xyzzy'), true)
    assert.equal(isUnresolvedCity('l'), true)
  })

  it('lets a picked city and an empty field through', () => {
    assert.equal(isUnresolvedCity(LYON), false)
    assert.equal(isUnresolvedCity(null), false)
    assert.equal(isUnresolvedCity(''), false)
    assert.equal(isUnresolvedCity('   '), false)
  })
})

describe('sameCity', () => {
  const VALENCE = { name: 'Valence', context: 'Drôme, France', latitude: 44.93, longitude: 4.89 }
  const VALENCE_AGEN = {
    name: 'Valence',
    context: 'Tarn-et-Garonne',
    latitude: 44.11,
    longitude: 0.89
  }

  it('tells two towns of the same name apart by where they are', () => {
    assert.equal(
      sameCity([VALENCE, VALENCE_AGEN], { latitude: 44.108, longitude: 0.892 }),
      VALENCE_AGEN
    )
  })

  it('is null when none is there', () => {
    assert.equal(sameCity([VALENCE], { latitude: 39.47, longitude: -0.38 }), null)
    assert.equal(sameCity([], VALENCE), null)
  })
})
