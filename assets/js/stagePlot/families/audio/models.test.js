import assert from 'node:assert/strict'
import { readFile } from 'node:fs/promises'
import { describe, it } from 'node:test'
import { standingHeights } from '../../../utils/stagePlot3d.js'
import { MODELS } from '../../registry.js'
import { rackCase } from './models.js'

/**
 * The rack's face draws on a canvas, which `npm test` has none of: its heights are read from its case
 * and from the tops `npm run stage-plot-artwork` measured on the model.
 */
const MANIFEST = new URL(
  '../../../../../public/images/band_space/stage_plot/manifest.json',
  import.meta.url
)

const footprints = async () => JSON.parse(await readFile(MANIFEST, 'utf8')).footprints

/** Each model of « Rack I/O », the default first, by its units. */
const RACKS = { io_rack: 12, 'io_rack.2u': 2, 'io_rack.4u': 4, 'io_rack.6u': 6, 'io_rack.8u': 8 }

const near = (actual, expected) => Math.abs(actual - expected) < 1e-9

describe('the I/O rack in each of its heights (#1539)', () => {
  it('comes in 12U, its default, then 2U, 4U, 6U and 8U', () => {
    assert.deepEqual(
      MODELS.filter((model) => model.slug === 'io_rack').map((model) => model.name),
      Object.keys(RACKS)
    )
  })

  it('keeps the 12U drawn before, on its casters', () => {
    const { h, y, onCasters } = rackCase(12)

    assert.ok(near(h, 0.66), `${h}`)
    assert.deepEqual([y, onCasters], [0.05, true])
  })

  it('rolls on casters from 8U up only', () => {
    assert.deepEqual(
      [2, 4, 6, 8, 12].map((units) => rackCase(units).onCasters),
      [false, false, false, true, true]
    )
  })

  it('carries at the top of its case, 44.45 mm a unit, on the same footprint', async () => {
    const manifest = await footprints()

    assert.deepEqual(
      Object.keys(RACKS).map((name) => manifest[name]),
      [
        { width: 0.57, depth: 0.53, top: 0.71 },
        { width: 0.57, depth: 0.53, top: 0.22 },
        { width: 0.57, depth: 0.53, top: 0.309 },
        { width: 0.57, depth: 0.53, top: 0.398 },
        { width: 0.57, depth: 0.53, top: 0.532 }
      ]
    )
    for (const [name, units] of Object.entries(RACKS)) {
      const { h, y } = rackCase(units)
      assert.ok(Math.abs(manifest[name].top - (y + h)) < 0.001, name)
    }
  })

  it('stands a laptop on a 6U rack on a table', async () => {
    const manifest = await footprints()
    const item = (id, name) => ({
      id,
      centre: { x: 4, y: 1.5 },
      size: { width: manifest[name].width, depth: manifest[name].depth },
      rotation: 0,
      isFloor: false,
      height: 0,
      top: manifest[name].top ?? null
    })

    const heights = standingHeights([
      item('laptop', 'laptop_alone'),
      item('rack', 'io_rack.6u'),
      item('table', 'table')
    ])

    assert.deepEqual([heights.table, heights.rack], [0, 0.75])
    assert.ok(near(heights.laptop, 0.75 + 0.398), `${heights.laptop}`)
  })
})
