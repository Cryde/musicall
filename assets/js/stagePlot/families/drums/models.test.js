import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { finishMaterial, MAT } from '../../materials.js'
import SCHEMA from '../../propertySchema.json' with { type: 'json' }
import { buildModel, MODELS } from '../../registry.js'
import { MAX_MATERIALS, MAX_TRIANGLES, meshes, triangles } from '../../testModels.js'
import { modelName } from '../../variants.js'
import { BUILDERS } from './models.js'

/**
 * A kick drum, in every variant (#1528), a tom on its stand and an overhead mic (#1538) draw no canvas,
 * so they build under `npm test`.
 */
const BUILT = MODELS.filter((model) =>
  ['kick_drum', 'tom_stand', 'overhead_mic'].includes(model.slug)
)
const sizeOf = (variant = null, props = {}) =>
  buildModel('kick_drum', { variant, props }).userData.size

/** Whether a model, `kick_drum.one_tom`, is a drum's: DRAWN below lists the drums' sizes only. */
const isDrum = (name) => Object.hasOwn(BUILDERS, name.split('.')[0])

/** Each drum model with properties, by its schema (#1537), a mirror of TechRiderStagePlotIcon::properties(). */
const SIZED = MODELS.filter(({ name }) => isDrum(name))
  .map((model) => ({ ...model, schema: SCHEMA[model.name] }))
  .filter((model) => model.schema)

/** Every size of a model at one end of its range: `min` or `max`. */
const atEnd = (schema, end) =>
  Object.fromEntries(
    schema.filter((property) => end in property).map((property) => [property.name, property[end]])
  )

/** Every property of a model at its default. */
const defaultsOf = (schema) =>
  Object.fromEntries(schema.map((property) => [property.name, property.default]))

/**
 * The size of each model as drawn before its sizes could be set, in metres: its defaults in inches
 * are this model within 2 mm, the kick 22" where it was drawn 0.56 m and its toms 8" deep where 0.2 m.
 */
const DRAWN = {
  kick_drum: [0.6837, 0.5841, 0.8739],
  'kick_drum.one_tom': [0.6837, 1.0025, 0.8739],
  'kick_drum.two_toms': [0.6944, 1.0028, 0.8739],
  'kick_drum.double_pedal': [0.8019, 0.5841, 0.8739],
  'kick_drum.double_pedal_one_tom': [0.8019, 1.0025, 0.8739],
  'kick_drum.double_pedal_two_toms': [0.8125, 1.0028, 0.8739],
  snare_drum: [0.4281, 0.6717, 0.4394],
  floor_tom: [0.5075, 0.6301, 0.5047],
  tom_stand: [0.4281, 0.7353, 0.4189],
  hi_hat: [0.4639, 0.98, 0.6417],
  cymbal_straight: [0.5436, 1.4044, 0.5388],
  cymbal_boom: [0.5656, 1.2621, 0.9261]
}
const DRAWN_TOLERANCE = 0.002

describe('the kick drum, the tom on its stand and the overhead mic', () => {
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

describe("a drum's and a cymbal's properties (#1537)", () => {
  for (const { name, slug, variant, schema } of SIZED) {
    for (const end of ['min', 'max']) {
      it(`${name}, at its ${end}, a china if a cymbal, stays within budget`, () => {
        const model = buildModel(slug, { variant, props: { ...atEnd(schema, end), type: 'china' } })

        assert.ok(triangles(model) <= MAX_TRIANGLES, `${triangles(model)} triangles`)
        assert.ok(meshes(model).length <= MAX_MATERIALS, `${meshes(model).length} materials`)
      })
    }

    it(`${name} at its defaults is the model drawn before, and the model without props`, () => {
      const size = buildModel(slug, { variant, props: defaultsOf(schema) }).userData.size
      const drawn = DRAWN[modelName(slug, variant)]

      ;[size.x, size.y, size.z].forEach((side, axis) => {
        assert.ok(Math.abs(side - drawn[axis]) <= DRAWN_TOLERANCE, `${side} against ${drawn[axis]}`)
      })
      assert.deepEqual(buildModel(slug, { variant }).userData.size, size)
    })
  }

  it('sizes every drum model the schema names', () => {
    assert.deepEqual(
      SIZED.map(({ slug, variant }) => modelName(slug, variant)),
      Object.keys(SCHEMA).filter(isDrum)
    )
  })

  it('sizes a kick drum by its diameter and its depth, and lifts its toms with its top', () => {
    const small = sizeOf('one_tom', { diameter: 16, depth: 10 })
    const large = sizeOf('one_tom', { diameter: 28, depth: 24 })

    assert.ok(small.y < sizeOf('one_tom').y && sizeOf('one_tom').y < large.y)
    assert.ok(small.z < sizeOf('one_tom').z && sizeOf('one_tom').z < large.z)
  })

  it('moves two toms apart as they grow, so they keep their gap', () => {
    assert.ok(
      sizeOf('two_toms', { tom_1_diameter: 16, tom_2_diameter: 16 }).x > sizeOf('two_toms').x
    )
  })

  it('dresses the shells in a finish of their own, the shared burgundy left as it was', () => {
    const burgundy = MAT.shell.color.getHex()
    const black = buildModel('snare_drum', { props: { finish: 'black' } })
    const own = buildModel('snare_drum')

    assert.ok(meshes(black).some((mesh) => mesh.material === finishMaterial('black')))
    assert.ok(!meshes(black).some((mesh) => mesh.material === MAT.shell))
    assert.ok(meshes(own).some((mesh) => mesh.material === MAT.shell))
    assert.equal(MAT.shell.color.getHex(), burgundy)
    assert.equal(finishMaterial(null), null)
    assert.equal(finishMaterial('chrome_plated'), null)
  })

  it('dresses a kick and the toms it carries in the same finish', () => {
    const kick = buildModel('kick_drum', { variant: 'two_toms', props: { finish: 'red' } })

    assert.ok(!meshes(kick).some((mesh) => mesh.material === MAT.shell))
  })
})
