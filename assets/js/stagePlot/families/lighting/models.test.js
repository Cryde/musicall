import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import * as THREE from 'three'
import { STAGE_PLOT_BEAM_COLOURS, WARM_LIGHT } from '../../beamColours.js'
import { LIGHTS_LAYER } from '../../constants.js'
import { MAT } from '../../materials.js'
import { buildModel } from '../../registry.js'
import { MAX_MATERIALS, MAX_TRIANGLES, meshes, triangles } from '../../testModels.js'
import { TEXTURES } from '../../textures.js'
import { BUILDERS, COLOURED } from './models.js'

/**
 * The lights draw no canvas, so they build under `npm test`: each stays within the budget every
 * model keeps, and lights up only through lightsUp(), which the « Lumières » switch shows.
 */
const RED = '#dc2626'
const SLUGS = Object.keys(BUILDERS)

const lit = (model) => meshes(model).filter((mesh) => mesh.userData.lightsUp)
const isBeam = (mesh) => mesh.material.alphaMap === TEXTURES.beamFade
const isPool = (mesh) => mesh.material.alphaMap === TEXTURES.poolFade

describe('the lights', () => {
  for (const slug of SLUGS) {
    it(`${slug} stays within ${MAX_TRIANGLES} triangles and ${MAX_MATERIALS} materials`, () => {
      const model = buildModel(slug, { colour: RED })

      assert.ok(triangles(model) <= MAX_TRIANGLES, `${triangles(model)} triangles`)
      assert.ok(meshes(model).length <= MAX_MATERIALS, `${meshes(model).length} materials`)
    })

    it(`${slug} lights up on the switch's layer only, and never counts in its size`, () => {
      const model = buildModel(slug, { colour: RED })
      const body = meshes(model).filter((mesh) => !mesh.userData.lightsUp)

      assert.ok(lit(model).length > 0)
      for (const mesh of lit(model)) assert.equal(mesh.layers.mask, 1 << LIGHTS_LAYER)
      for (const mesh of body) assert.equal(mesh.layers.mask, 1)
      const bounds = new THREE.Box3()
      for (const mesh of body) bounds.expandByObject(mesh)
      assert.ok(bounds.getSize(new THREE.Vector3()).equals(model.userData.size))
    })
  }

  it('each has a beam, but the tube, which is the light, and the fog machines', () => {
    const withoutBeam = SLUGS.filter((slug) => !lit(buildModel(slug)).some(isBeam))

    assert.deepEqual(withoutBeam, ['led_tube', 'smoke_machine', 'hazer'])
  })

  it('rolls the same cloud out of every smoke machine, toward the audience and along the floor', () => {
    const cloud = (model) => lit(model).filter((mesh) => mesh.material === MAT.smoke)
    const [first] = cloud(buildModel('smoke_machine'))
    const [second] = cloud(buildModel('smoke_machine'))
    const bounds = new THREE.Box3().setFromObject(first)

    assert.deepEqual(
      first.geometry.attributes.position.array,
      second.geometry.attributes.position.array
    )
    assert.ok(bounds.max.z > 3, `${bounds.max.z} m toward the audience`)
    assert.ok(bounds.max.y < 1, `${bounds.max.y} m high`)
  })

  it('fills the stage with haze from the hazer only', () => {
    const hazing = SLUGS.filter((slug) => buildModel(slug).userData.hazes)

    assert.deepEqual(hazing, ['hazer'])
  })

  it("takes the element's colour in its lens and its beam", () => {
    for (const slug of COLOURED) {
      for (const mesh of lit(buildModel(slug, { colour: RED })))
        assert.equal(`#${mesh.material.color.getHexString()}`, RED, `${slug}`)
    }
  })

  it('shines its « Couleur du faisceau » before its « Couleur sur le plan » (#1540)', () => {
    const BLUE = STAGE_PLOT_BEAM_COLOURS.blue
    for (const slug of COLOURED) {
      for (const mesh of lit(buildModel(slug, { colour: RED, props: { beam_colour: 'blue' } })))
        assert.equal(`#${mesh.material.color.getHexString()}`, BLUE, `${slug}`)
    }
  })

  it('shines a warm white with no colour of its own nor on the plan', () => {
    for (const mesh of lit(buildModel('par_can')))
      assert.equal(`#${mesh.material.color.getHexString()}`, WARM_LIGHT)
    for (const mesh of lit(buildModel('par_can', { props: { beam_colour: 'warm_white' } })))
      assert.equal(`#${mesh.material.color.getHexString()}`, WARM_LIGHT)
  })

  it('flashes white from a strobe, whatever its colour', () => {
    const colours = lit(buildModel('strobe', { colour: RED })).map(
      (mesh) => `#${mesh.material.color.getHexString()}`
    )

    assert.deepEqual([...new Set(colours)], ['#f8fafc'])
  })

  it('lays a pool where a beam meets the floor, and none under a beam aimed up', () => {
    assert.ok(lit(buildModel('led_par_bar_set')).some(isPool))
    assert.ok(lit(buildModel('followspot')).some(isPool))
    assert.ok(!lit(buildModel('par_can')).some(isPool))
  })
})
