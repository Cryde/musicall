import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { buildModel } from '../../registry.js'

/** The furniture draws no canvas, so it builds under `npm test` and keeps the budget every model keeps. */
const FURNITURE = ['table', 'chair', 'bar_stool', 'sofa', 'armchair']
const MAX_TRIANGLES = 10000
const MAX_MATERIALS = 8

const meshes = (model) => model.children.filter((child) => child.isMesh)
const triangles = (model) =>
  meshes(model).reduce((sum, mesh) => sum + mesh.geometry.attributes.position.count / 3, 0)

describe('the furniture', () => {
  for (const slug of FURNITURE) {
    it(`${slug} stays within ${MAX_TRIANGLES} triangles and ${MAX_MATERIALS} materials`, () => {
      const model = buildModel(slug, { colour: '#7a3b1e' })

      assert.ok(triangles(model) <= MAX_TRIANGLES, `${triangles(model)} triangles`)
      assert.ok(meshes(model).length <= MAX_MATERIALS, `${meshes(model).length} materials`)
    })
  }

  it('carries at the table top only', () => {
    assert.ok(Math.abs(buildModel('table').userData.top - 0.75) < 1e-6)
    for (const slug of ['chair', 'bar_stool', 'sofa', 'armchair'])
      assert.equal(buildModel(slug).userData.top, null, slug)
  })
})

/** The decor (#1527), each one the plot sizes at the largest size it allows: its fringe and border grow with it. */
const DECOR = {
  rug: { width: 6, depth: 6 },
  backdrop: { width: 12 },
  roll_up_banner: {},
  floor_lamp: {},
  crt_tv: {},
  flat_screen: {},
  stage_fan: {}
}

describe('the decor', () => {
  for (const [slug, size] of Object.entries(DECOR)) {
    it(`${slug} stays within ${MAX_TRIANGLES} triangles and ${MAX_MATERIALS} materials`, () => {
      const model = buildModel(slug, { colour: '#7a3b1e', ...size })

      assert.ok(triangles(model) <= MAX_TRIANGLES, `${triangles(model)} triangles`)
      assert.ok(meshes(model).length <= MAX_MATERIALS, `${meshes(model).length} materials`)
    })
  }
})
