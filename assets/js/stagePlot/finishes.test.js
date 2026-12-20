import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { beamColourHex, STAGE_PLOT_BEAM_COLOURS } from './beamColours.js'
import { BUILDERS as DRUMS } from './families/drums/models.js'
import { finishColour, STAGE_PLOT_FINISHES } from './finishes.js'
import { coveringMaterial, finishMaterial, MAT } from './materials.js'
import SCHEMA from './propertySchema.json' with { type: 'json' }
import { buildModel } from './registry.js'
import { drawNothing, MAX_MATERIALS, MAX_TRIANGLES, meshes, triangles } from './testModels.js'

drawNothing()

const materials = (model) => new Set(meshes(model).map((mesh) => mesh.material))
const choiceOf = (properties, name) => properties.find((property) => property.name === name)

/** Every model but a drum's (#1537) whose schema offers a finish, with the values it offers. */
const FINISHED = Object.entries(SCHEMA).flatMap(([name, properties]) => {
  const [slug, variant = null] = name.split('.')
  const finish = choiceOf(properties, 'finish')

  return finish && !Object.hasOwn(DRUMS, slug)
    ? [{ name, slug, variant, values: finish.values }]
    : []
})

describe('the finishes and the beam colours an entry offers (#1540)', () => {
  it('are each one this build draws', () => {
    for (const [name, properties] of Object.entries(SCHEMA)) {
      for (const value of choiceOf(properties, 'finish')?.values ?? [])
        assert.ok(Object.hasOwn(STAGE_PLOT_FINISHES, value), `${name}: ${value}`)
      for (const value of choiceOf(properties, 'beam_colour')?.values ?? [])
        assert.ok(Object.hasOwn(STAGE_PLOT_BEAM_COLOURS, value), `${name}: ${value}`)
    }
  })

  it('give no colour for none, or for one this build does not know', () => {
    for (const value of [null, undefined, 'gold_sparkle']) {
      assert.equal(finishColour(value), null)
      assert.equal(beamColourHex(value), null)
    }
    assert.equal(finishColour('grey'), STAGE_PLOT_FINISHES.grey.colour)
    assert.equal(beamColourHex('blue'), STAGE_PLOT_BEAM_COLOURS.blue)
  })
})

describe('gear in its « Finition » (#1540)', () => {
  it('offers a finish on the guitars, the amps, the keyboards and the fabrics', () => {
    assert.deepEqual(
      FINISHED.map(({ name }) => name),
      [
        'electric_guitar',
        'electric_guitar_single_cut',
        'electric_guitar_hollow',
        'electric_guitar_slab',
        'bass_guitar',
        'bass_guitar_5',
        'keyboard',
        'keyboard.no_stand',
        'synth',
        'synth.no_stand',
        'electric_piano',
        'guitar_amp',
        'guitar_stack',
        'guitar_combo',
        'guitar_combo_small',
        'bass_amp',
        'bass_combo',
        'bass_cab',
        'keyboard_amp',
        'sofa',
        'armchair',
        'rug',
        'backdrop',
        'roll_up_banner',
        'floor_lamp'
      ]
    )
  })

  for (const { name, slug, variant, values } of FINISHED) {
    it(`${name} swaps its own material for each finish it offers, within budget`, () => {
      const own = materials(buildModel(slug, { variant }))

      for (const finish of values) {
        const model = buildModel(slug, { variant, props: { finish } })
        const swapped = [...materials(model)].filter((material) => !own.has(material))

        assert.ok(triangles(model) <= MAX_TRIANGLES, `${finish}: ${triangles(model)} triangles`)
        assert.ok(meshes(model).length <= MAX_MATERIALS, `${finish}: ${meshes(model).length}`)
        assert.equal(materials(model).size, own.size, `${finish} adds no material`)
        assert.ok(swapped.length > 0, `${finish} is not the model's own look`)
      }
    })
  }

  it("dresses a guitar's body, an amp's covering and a keyboard's body in their finish", () => {
    const uses = (model, material) => materials(model).has(material)

    assert.ok(
      uses(buildModel('electric_guitar', { props: { finish: 'white' } }), finishMaterial('white'))
    )
    assert.ok(uses(buildModel('bass_guitar', { props: { finish: 'red' } }), finishMaterial('red')))
    assert.ok(uses(buildModel('guitar_amp', { props: { finish: 'red' } }), coveringMaterial('red')))
    assert.ok(
      uses(buildModel('electric_piano', { props: { finish: 'cream' } }), coveringMaterial('cream'))
    )
    assert.ok(
      uses(
        buildModel('keyboard', { variant: 'no_stand', props: { finish: 'black' } }),
        finishMaterial('black')
      )
    )
  })

  it('leaves the shared tolex, black lacquer and keyboard red as they were', () => {
    const shared = [MAT.tolex, MAT.blackLacquer, MAT.keyboardBody]
    const colours = shared.map((material) => material.color.getHex())

    buildModel('guitar_stack', { props: { finish: 'grey' } })
    buildModel('bass_guitar', { props: { finish: 'white' } })
    buildModel('keyboard', { props: { finish: 'silver' } })

    assert.deepEqual(
      shared.map((material) => material.color.getHex()),
      colours
    )
    assert.ok(materials(buildModel('guitar_stack')).has(MAT.tolex))
    assert.ok(materials(buildModel('bass_guitar')).has(MAT.blackLacquer))
    assert.ok(materials(buildModel('keyboard')).has(MAT.keyboardBody))
  })

  it('covers tolex in one matte material per finish, none for no finish', () => {
    assert.equal(coveringMaterial('blue'), coveringMaterial('blue'))
    assert.equal(
      `#${coveringMaterial('blue').color.getHexString()}`,
      STAGE_PLOT_FINISHES.blue.colour
    )
    assert.ok(coveringMaterial('blue').roughness > STAGE_PLOT_FINISHES.blue.roughness)
    assert.equal(coveringMaterial(null), null)
    assert.equal(coveringMaterial('gold_sparkle'), null)
  })
})
