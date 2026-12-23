import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import {
  announceDistanceLabel,
  areAllFar,
  FAR_DISTANCE_KM,
  splitByDistance
} from './announceDistance.js'

const ad = (id, distance) => ({ id, distance })

describe('splitByDistance', () => {
  it('puts every ad within the limit near', () => {
    const ads = [ad('a', 0), ad('b', 42.5)]

    assert.deepEqual(splitByDistance(ads), { near: ads, far: [] })
  })

  it('puts every ad past the limit far', () => {
    const ads = [ad('a', 640.2), ad('b', 712)]

    assert.deepEqual(splitByDistance(ads), { near: [], far: ads })
  })

  it('separates the two, each in the order given', () => {
    assert.deepEqual(splitByDistance([ad('a', 3), ad('b', 99.9), ad('c', 180), ad('d', 700)]), {
      near: [ad('a', 3), ad('b', 99.9)],
      far: [ad('c', 180), ad('d', 700)]
    })
  })

  it('keeps an ad at exactly the limit near', () => {
    assert.equal(FAR_DISTANCE_KM, 100)
    assert.deepEqual(splitByDistance([ad('a', 100), ad('b', 100.1)]), {
      near: [ad('a', 100)],
      far: [ad('b', 100.1)]
    })
  })

  it('has nothing far when the ads were searched without a city', () => {
    const ads = [{ id: 'a' }, ad('b', null)]

    assert.deepEqual(splitByDistance(ads), { near: ads, far: [] })
  })

  it('adds the next page to the right groups, the first far ad coming with it', () => {
    const firstPage = [ad('a', 12), ad('b', 60)]
    const nextPage = [ad('c', 95), ad('d', 300)]

    assert.deepEqual(splitByDistance(firstPage).far, [])
    assert.deepEqual(splitByDistance([...firstPage, ...nextPage]), {
      near: [ad('a', 12), ad('b', 60), ad('c', 95)],
      far: [ad('d', 300)]
    })
  })

  it('has two empty groups for an empty list', () => {
    assert.deepEqual(splitByDistance([]), { near: [], far: [] })
  })
})

describe('areAllFar', () => {
  it('is true only when there are ads and none is near', () => {
    assert.equal(areAllFar([ad('a', 101), ad('b', 700)]), true)
    assert.equal(areAllFar([ad('a', 100), ad('b', 700)]), false)
    assert.equal(areAllFar([]), false)
  })

  it('is false for ads without a distance, searched without a city', () => {
    assert.equal(areAllFar([{ id: 'a' }, ad('b', null)]), false)
  })
})

describe('announceDistanceLabel', () => {
  it('keeps a decimal under 10 km, and rounds past it', () => {
    assert.equal(announceDistanceLabel(4.23), '4.2 km')
    assert.equal(announceDistanceLabel(10), '10 km')
    assert.equal(announceDistanceLabel(711.6), '712 km')
    assert.equal(announceDistanceLabel('42.5'), '43 km')
  })

  it('says nothing without a distance, or at the very same point', () => {
    assert.equal(announceDistanceLabel(undefined), '')
    assert.equal(announceDistanceLabel(null), '')
    assert.equal(announceDistanceLabel(0), '')
  })
})
