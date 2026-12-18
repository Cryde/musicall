import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import * as THREE from 'three'
import { buildModel } from './registry.js'

/**
 * A catalogue tile frames the part a model names with tileSubject(), so the tambourine and the cowbell
 * are not mostly stand (#1495). These models use no canvas texture, so they build under `npm test`.
 */
function wholeModel(model) {
  const bounds = new THREE.Box3().setFromObject(model)
  return {
    centre: bounds.getCenter(new THREE.Vector3()),
    radius: bounds.getSize(new THREE.Vector3()).length() / 2
  }
}

describe('the part a catalogue tile frames', () => {
  it('is the tambourine, not the stand it is clipped to', () => {
    const model = buildModel('tambourine')
    const whole = wholeModel(model)

    assert.ok(model.tile.radius < whole.radius / 2, `${model.tile.radius} of ${whole.radius}`)
    // The tambourine lies flat near the stand's top, at about 1 m: the stand is half that.
    assert.ok(Math.abs(model.tile.centre.y - 0.985) < 0.03, `${model.tile.centre.y}`)
  })

  it('is the bar holding the cowbell and the wood block, not the stand under it', () => {
    const model = buildModel('cowbell')
    const whole = wholeModel(model)

    assert.ok(model.tile.radius < whole.radius / 2, `${model.tile.radius} of ${whole.radius}`)
    assert.ok(Math.abs(model.tile.centre.y - 0.74) < 0.05, `${model.tile.centre.y}`)
  })

  it('is the whole model when it names no part', () => {
    const model = buildModel('snare_drum')
    const whole = wholeModel(model)

    assert.ok(Math.abs(model.tile.radius - whole.radius) < 1e-9)
    assert.ok(model.tile.centre.distanceTo(whole.centre) < 1e-9)
  })
})
