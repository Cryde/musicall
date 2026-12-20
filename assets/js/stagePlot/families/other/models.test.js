import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { STAGE_PLOT_FINISHES } from '../../finishes.js'
import { buildModel } from '../../registry.js'
import { MAX_MATERIALS, MAX_TRIANGLES, meshes, triangles } from '../../testModels.js'

/** The furniture draws no canvas, so it builds under `npm test` and keeps the budget every model keeps. */
const FURNITURE = ['table', 'chair', 'bar_stool', 'sofa', 'armchair']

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

/** How high a riser stands, in metres, its height in centimetres (#1540) in `props`. */
const riserHeight = (props) => buildModel('riser', { props }).userData.size.y
// Its geometry is single precision.
const sameHeight = (metres, expected) => Math.abs(metres - expected) < 1e-6

describe("a riser's height (#1540)", () => {
  it('stands 40 cm high by default, as every riser did before', () => {
    assert.ok(sameHeight(riserHeight(undefined), 0.4))
    assert.ok(sameHeight(riserHeight({ height: 40 }), 0.4))
  })

  it('stands at the height it is given', () => {
    for (const height of [20, 60, 100])
      assert.ok(sameHeight(riserHeight({ height }), height / 100), `${height} cm`)
  })

  it('stays within budget at its tallest and its widest', () => {
    const model = buildModel('riser', { width: 12, depth: 12, props: { height: 100 } })

    assert.ok(triangles(model) <= MAX_TRIANGLES, `${triangles(model)} triangles`)
    assert.ok(meshes(model).length <= MAX_MATERIALS, `${meshes(model).length} materials`)
  })
})

describe('a fabric in its « Finition » (#1540)', () => {
  const RED = '#dc2626'
  const fabricColours = (slug, options) =>
    meshes(buildModel(slug, options)).map((mesh) => `#${mesh.material.color.getHexString()}`)

  it('takes its finish before its « Couleur sur le plan », and that colour without one', () => {
    for (const slug of ['sofa', 'rug', 'backdrop', 'roll_up_banner']) {
      const finished = fabricColours(slug, { colour: RED, props: { finish: 'green' } })

      assert.ok(finished.includes(STAGE_PLOT_FINISHES.green.colour), slug)
      assert.ok(!finished.includes(RED), slug)
      assert.ok(fabricColours(slug, { colour: RED }).includes(RED), slug)
    }
  })
})
