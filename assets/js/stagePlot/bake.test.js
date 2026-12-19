import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import * as THREE from 'three'
import { bake } from './bake.js'
import { add, boxG, carryingTop, cylG, planOutlined, rboxG } from './geometry.js'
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

describe('the top a model carries on', () => {
  const material = new THREE.MeshBasicMaterial()

  /** A 0.6 m cabinet with a handle on top, its top marked or not. */
  function cabinet(marked) {
    const root = new THREE.Group()
    const body = add(root, boxG(0.6, 0.6, 0.4), material, 0, 0.3, 0)
    if (marked) carryingTop(body)
    add(root, cylG(0.01, 0.01, 0.2), material, 0, 0.62, 0, 0, 0, Math.PI / 2)
    return bake(root)
  }

  it('is the top of the part it names, not of what stands proud of it', () => {
    const model = cabinet(true)

    assert.ok(Math.abs(model.userData.top - 0.6) < 1e-6, `${model.userData.top}`)
    assert.ok(model.userData.size.y > 0.62)
  })

  it('is none when the model names no part', () => {
    assert.equal(cabinet(false).userData.top, null)
  })
})

describe('the outline a rounded part gets on the plan', () => {
  const material = new THREE.MeshBasicMaterial()

  /** A 1.2 x 0.6 table top at 0.75 m, outlined or not. */
  function tableTop(outlined) {
    const root = new THREE.Group()
    const top = add(root, rboxG(1.2, 0.04, 0.6, 0.012), material, 0, 0.73, 0)
    if (outlined) planOutlined(top)
    return bake(root)
  }

  it('is the rectangle the part covers from above, at its top', () => {
    const points = tableTop(true).planOutline

    // Four sides, two points each.
    assert.equal(points.length, 4 * 2 * 3)
    const xs = points.filter((_, i) => i % 3 === 0)
    const ys = points.filter((_, i) => i % 3 === 1)
    const zs = points.filter((_, i) => i % 3 === 2)
    const near = (a, b) => Math.abs(a - b) < 1e-6
    assert.ok(near(Math.min(...xs), -0.6) && near(Math.max(...xs), 0.6), `${xs}`)
    assert.ok(near(Math.min(...zs), -0.3) && near(Math.max(...zs), 0.3), `${zs}`)
    assert.ok(
      ys.every((y) => near(y, 0.75)),
      `${ys}`
    )
  })

  it('is not drawn on a rounded part nobody marked', () => {
    assert.equal(tableTop(false).planOutline.length, 0)
  })
})
