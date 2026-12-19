import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { buildModel, MODELS } from '../../registry.js'

/** A kick drum, in every variant (#1528), and a tom on its stand draw no canvas, so they build under `npm test`. */
const BUILT = MODELS.filter((model) => ['kick_drum', 'tom_stand'].includes(model.slug))
const MAX_TRIANGLES = 10000
const MAX_MATERIALS = 8

const meshes = (model) => model.children.filter((child) => child.isMesh)
const triangles = (model) =>
  meshes(model).reduce((sum, mesh) => sum + mesh.geometry.attributes.position.count / 3, 0)
const sizeOf = (variant = null) => buildModel('kick_drum', { variant }).userData.size

describe('the kick drum and the tom on its stand', () => {
  for (const { name, slug, variant } of BUILT) {
    it(`${name} stays within ${MAX_TRIANGLES} triangles and ${MAX_MATERIALS} materials`, () => {
      const model = buildModel(slug, { variant })

      assert.ok(triangles(model) <= MAX_TRIANGLES, `${triangles(model)} triangles`)
      assert.ok(meshes(model).length <= MAX_MATERIALS, `${meshes(model).length} materials`)
    })
  }

  it('widens a kick drum for its double pedal and raises it for its toms', () => {
    assert.ok(sizeOf('double_pedal').x > sizeOf().x)
    assert.ok(sizeOf('one_tom').y > sizeOf().y)
  })

  it('draws a variant the kick drum does not come in as its default model', () => {
    assert.deepEqual(sizeOf('rack_io_4u'), sizeOf())
  })
})
