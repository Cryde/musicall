import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import {
  cosSin,
  footprintOf,
  legacyRiserSide,
  pdfPlotWidth,
  percentOfStageWidth,
  riserSide,
  rotatedHalfExtent,
  stageDepthOf,
  stageSizeFrom,
  stageWidthOf,
  storedSize,
  toMetres,
  withStageWidth
} from './stagePlotScale.js'

const KIT = { slug: 'drum_kit', footprint_width: 1.8, footprint_depth: 1.6, is_resizable: false }
const RISER = { slug: 'riser', footprint_width: 1, footprint_depth: 1, is_resizable: true }

describe('stageWidthOf and stageDepthOf', () => {
  it('reads a plot saved before the width existed as 8 m wide', () => {
    assert.equal(stageWidthOf({ aspect_ratio: 2 }), 8)
    assert.equal(stageDepthOf({ aspect_ratio: 2 }), 4)
  })

  it('takes the depth from the width and the aspect ratio', () => {
    assert.equal(stageWidthOf({ width: 12, aspect_ratio: 1.5 }), 12)
    assert.equal(stageDepthOf({ width: 12, aspect_ratio: 1.5 }), 8)
  })

  it('falls back on the default ratio when the stage says nothing', () => {
    assert.equal(stageDepthOf(undefined), 8 / 1.4)
  })
})

describe('toMetres', () => {
  it('turns fractions of the stage into metres from its back left corner', () => {
    assert.deepEqual(toMetres({ x: 0.25, y: 0.5 }, { width: 12, aspect_ratio: 1.5 }), {
      x: 3,
      y: 4
    })
  })
})

describe('percentOfStageWidth', () => {
  it('gives an element its real width as a share of the stage', () => {
    assert.equal(percentOfStageWidth(1.8, 12), 15)
    assert.equal(percentOfStageWidth(2, 8), 25)
  })
})

describe('riserSide', () => {
  it('rounds to the step', () => {
    assert.equal(riserSide(2.04), 2)
    assert.equal(riserSide(2.06), 2.1)
  })

  it('keeps a side within what the server accepts', () => {
    assert.equal(riserSide(0.1), 0.5)
    assert.equal(riserSide(30), 12)
  })
})

describe('legacyRiserSide', () => {
  it('reads a riser saved with a scale as 6% of the stage width per unit of scale', () => {
    assert.equal(legacyRiserSide(1, 10), 0.6)
    assert.equal(legacyRiserSide(2.5, 8), 1.2)
  })

  it('reads a riser with no scale at all as scale 1', () => {
    assert.equal(legacyRiserSide(undefined, 10), 0.6)
  })

  it('keeps a tiny legacy riser above the smallest size the server accepts', () => {
    assert.equal(legacyRiserSide(0.5, 4), 0.5)
  })
})

describe('storedSize', () => {
  it('keeps a resizable element its own width and depth', () => {
    assert.deepEqual(storedSize({ icon: 'riser', width: 3, depth: 2 }, RISER, 8), {
      width: 3,
      depth: 2
    })
  })

  it('reads a legacy riser as a square', () => {
    assert.deepEqual(storedSize({ icon: 'riser', scale: 2 }, RISER, 10), { width: 1.2, depth: 1.2 })
  })

  it('stores no size for an element its model sizes', () => {
    assert.deepEqual(storedSize({ icon: 'drum_kit', width: 3, scale: 2 }, KIT, 8), {})
  })

  it('stores no size while the catalogue has not loaded', () => {
    assert.deepEqual(storedSize({ icon: 'riser', width: 3, depth: 2 }, undefined, 8), {})
  })
})

describe('footprintOf', () => {
  it('takes a model its size from the catalogue, whatever its old scale said', () => {
    assert.deepEqual(footprintOf({ icon: 'drum_kit', scale: 3 }, KIT, 8), {
      width: 1.8,
      depth: 1.6
    })
  })

  it('takes a resizable element its size from the plot', () => {
    assert.deepEqual(footprintOf({ icon: 'riser', width: 2.4, depth: 2 }, RISER, 8), {
      width: 2.4,
      depth: 2
    })
  })

  it('covers nothing while the catalogue has not loaded', () => {
    assert.deepEqual(footprintOf({ icon: 'drum_kit' }, undefined, 8), { width: 0, depth: 0 })
  })
})

describe('cosSin', () => {
  it('turns degrees into the cosine and sine CSS rotate() turns by', () => {
    const quarter = cosSin(90)

    assert.ok(Math.abs(quarter.cos) < 1e-9)
    assert.equal(quarter.sin, 1)
    assert.deepEqual(cosSin(undefined), { cos: 1, sin: 0 })
  })
})

describe('rotatedHalfExtent', () => {
  it('is half the footprint unrotated', () => {
    assert.deepEqual(rotatedHalfExtent({ width: 2, depth: 1 }, 0), { x: 1, y: 0.5 })
  })

  it('swaps width and depth on a quarter turn', () => {
    const extent = rotatedHalfExtent({ width: 2, depth: 1 }, 90)

    assert.ok(Math.abs(extent.x - 0.5) < 1e-9)
    assert.ok(Math.abs(extent.y - 1) < 1e-9)
  })

  it('grows to the diagonal box at 45 degrees', () => {
    const extent = rotatedHalfExtent({ width: 2, depth: 2 }, 45)

    assert.ok(Math.abs(extent.x - Math.SQRT2) < 1e-9)
    assert.ok(Math.abs(extent.y - Math.SQRT2) < 1e-9)
  })
})

describe('stageSizeFrom', () => {
  it('stores the width and the depth as a ratio', () => {
    assert.deepEqual(stageSizeFrom(8.4, 6), { width: 8.4, aspect_ratio: 1.4 })
    assert.deepEqual(stageSizeFrom(4, 3), { width: 4, aspect_ratio: 1.333 })
  })

  it('keeps the width on the step and within range', () => {
    assert.deepEqual(stageSizeFrom(1, 1), { width: 2, aspect_ratio: 2 })
    assert.deepEqual(stageSizeFrom(55, 20), { width: 40, aspect_ratio: 2 })
    assert.equal(stageSizeFrom(6.04, 4).width, 6)
  })

  it('keeps the ratio within what the server accepts', () => {
    assert.equal(stageSizeFrom(12, 1).aspect_ratio, 3)
    assert.equal(stageSizeFrom(4, 20).aspect_ratio, 0.5)
    assert.equal(stageSizeFrom(4, 0).aspect_ratio, 3)
  })
})

describe('withStageWidth', () => {
  it('keeps the stored ratio, so a rounded depth never rewrites it', () => {
    assert.deepEqual(withStageWidth({ width: 8, aspect_ratio: 1.4 }, 10), {
      width: 10,
      aspect_ratio: 1.4
    })
  })

  it('keeps the width on the step and within range', () => {
    assert.equal(withStageWidth({ width: 8, aspect_ratio: 1.4 }, 6.04).width, 6)
    assert.equal(withStageWidth({ width: 8, aspect_ratio: 1.4 }, 55).width, 40)
  })

  it('takes the default ratio for a plot saved before the stage existed', () => {
    assert.equal(withStageWidth(undefined, 10).aspect_ratio, 1.4)
  })
})

describe('pdfPlotWidth', () => {
  it('fills the page width on a wide stage', () => {
    assert.equal(pdfPlotWidth(1.4), 182)
  })

  it('narrows a deep stage so it fits the page height', () => {
    assert.equal(pdfPlotWidth(0.5), 100)
  })
})
