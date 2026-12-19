import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import * as THREE from 'three'
import { LIGHTS_LAYER } from './constants.js'
import { beam, beamPool, poolsUnderBeams } from './geometry.js'

const close = (actual, expected, label) =>
  assert.ok(Math.abs(actual - expected) < 1e-6, `${label}: ${actual}, expected ${expected}`)

/** A beam from `at` toward `toward`, in a model whose frame is its floor's. */
function modelWithBeam(at, toward, { length = 4, start = 0, end = 1 } = {}) {
  const root = new THREE.Group()
  const mesh = beam(root, '#dc2626', { length, start, end, at, toward })
  root.updateMatrixWorld(true)
  return { root, mesh }
}

/** Where the pool's matrix takes a point of the flat unit square. */
const onPool = (pool, x, z) => new THREE.Vector3(x, 0, z).applyMatrix4(pool.matrix)

describe('where a beam meets the floor', () => {
  it('lies under a beam aimed straight down, as wide as the beam is there', () => {
    const { mesh } = modelWithBeam([0.3, 2, -0.2], [0, -1, 0])
    const pool = beamPool(mesh)

    close(pool.distance, 2, 'distance')
    // Halfway along a beam ending 1 m wide: half that.
    assert.deepEqual(pool.section, [0.5, 0.5])
    const centre = onPool(pool, 0, 0)
    close(centre.x, 0.3, 'x')
    close(centre.z, -0.2, 'z')
    assert.ok(centre.y > 0 && centre.y < 0.01, 'just above the floor')
    close(onPool(pool, 0.5, 0).distanceTo(centre), 0.5, 'across')
    close(onPool(pool, 0, 0.5).distanceTo(centre), 0.5, 'deep')
  })

  it('stretches along the beam when it comes in at a slant', () => {
    const { mesh } = modelWithBeam([0, 2, 0], [0, -1, 1])
    const pool = beamPool(mesh)

    close(pool.distance, 2 * Math.SQRT2, 'distance')
    const centre = onPool(pool, 0, 0)
    close(centre.z, 2, 'z')
    const half = pool.section[0]
    // Across the beam, its section; along it, the section seen at 45°.
    close(onPool(pool, 0.5, 0).distanceTo(centre), half, 'across')
    close(onPool(pool, 0, 0.5).distanceTo(centre), half * Math.SQRT2, 'along')
  })

  it('is nowhere for a beam aimed up, or ending before the floor', () => {
    assert.equal(beamPool(modelWithBeam([0, 0.2, 0], [0, 1, 1]).mesh), null)
    assert.equal(beamPool(modelWithBeam([0, 2, 0], [0, -1, 2], { length: 3 }).mesh), null)
  })
})

describe('a pool under each beam', () => {
  it('cuts a beam reaching the floor there, and lays a pool that lights up', () => {
    const { root, mesh } = modelWithBeam([0, 2, 0], [0, -1, 0])
    poolsUnderBeams(root)
    root.updateMatrixWorld(true)

    const lowest = new THREE.Box3().setFromObject(mesh).min.y
    close(lowest, 0, 'the beam ends on the floor')
    const pools = root.children.filter((child) => child !== mesh)
    assert.equal(pools.length, 1)
    assert.equal(pools[0].userData.lightsUp, true)
    assert.ok(pools[0].layers.isEnabled(LIGHTS_LAYER) && !pools[0].layers.isEnabled(0))
  })

  it('leaves a beam aimed up as it is', () => {
    const { root, mesh } = modelWithBeam([0, 0.2, 0], [0, 1, 0])
    const geometry = mesh.geometry
    poolsUnderBeams(root)

    assert.equal(mesh.geometry, geometry)
    assert.deepEqual(root.children, [mesh])
  })
})
