import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { TILE_FLOOR, TILE_FULL_RADIUS, tileShare } from './tile.js'

/**
 * The catalogue tiles used to fill every tile with its model, so a viola read as large as a drum kit
 * (#1495). Run with `npm test`.
 */
describe('tileShare', () => {
  it('fills the tile with a drum kit, and with anything larger', () => {
    assert.equal(tileShare(TILE_FULL_RADIUS), 1)
    assert.equal(tileShare(1.803), 1)
  })

  it('draws a model by the cube root of its size: 0.512 of the drum kit, 0.8 of the width', () => {
    assert.ok(Math.abs(tileShare(TILE_FULL_RADIUS * 0.512) - 0.8) < 1e-9)
  })

  it('draws a smaller model smaller, down to the floor', () => {
    const guitarOnItsStand = tileShare(0.588)
    const vocalMic = tileShare(0.866)

    assert.ok(guitarOnItsStand < vocalMic)
    assert.ok(vocalMic < tileShare(TILE_FULL_RADIUS))
    assert.ok(guitarOnItsStand > TILE_FLOOR)
  })

  it('keeps the smallest model legible at the floor', () => {
    assert.equal(tileShare(0.097), TILE_FLOOR)
    assert.equal(tileShare(0), TILE_FLOOR)
  })
})
