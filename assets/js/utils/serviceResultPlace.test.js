import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { resultPlace } from './serviceResultPlace.js'

describe('resultPlace', () => {
  it('says how far the member is when a city is searched, alone', () => {
    assert.deepEqual(resultPlace({ distance: 2.2, city: 'Ixelles', online: true }), {
      type: 'distance',
      distance: 2.2
    })
  })

  it('names the city otherwise, and whether they also work online', () => {
    assert.deepEqual(resultPlace({ distance: null, city: 'Ixelles', online: true }), {
      type: 'city',
      city: 'Ixelles',
      online: true
    })
    assert.deepEqual(resultPlace({ city: 'Ixelles' }), {
      type: 'city',
      city: 'Ixelles',
      online: false
    })
  })

  it('says online for a member without a city who works that way', () => {
    assert.deepEqual(resultPlace({ distance: null, online: true }), { type: 'online' })
  })

  it('says nothing when there is nothing to say', () => {
    assert.equal(resultPlace({ distance: null, online: false }), null)
    assert.equal(resultPlace({ online: null }), null)
  })
})
