import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import {
  cosSin,
  footprintOf,
  measureIn,
  newElementSize,
  pdfPlotWidth,
  percentOfStageWidth,
  percentStyle,
  rotated,
  rotatedHalfExtent,
  sizeFormat,
  sizeWithin,
  stageDepthOf,
  stageSizeFrom,
  stageWidthOf,
  steppedSize,
  storedSize,
  toMetres,
  unitSuffix,
  withStageWidth
} from './stagePlotScale.js'

const KIT = { slug: 'drum_kit', footprint_width: 1.8, footprint_depth: 1.6, is_resizable: false }
const RISER = {
  slug: 'riser',
  footprint_width: 1,
  footprint_depth: 1,
  is_resizable: true,
  size_ranges: { width: { min: 0.5, max: 12 }, depth: { min: 0.5, max: 12 } }
}
const DRUM_RUG = {
  slug: 'drum_rug',
  footprint_width: 2,
  footprint_depth: 1.8,
  is_resizable: true,
  size_ranges: { width: { min: 1, max: 6 }, depth: { min: 1, max: 6 } }
}
const BACKDROP = {
  slug: 'backdrop',
  footprint_width: 3,
  footprint_depth: 0.6,
  is_resizable: true,
  size_ranges: { width: { min: 1, max: 12 } }
}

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

describe('sizeWithin', () => {
  it('rounds to the step', () => {
    assert.equal(sizeWithin(2.04, RISER.size_ranges.width), 2)
    assert.equal(sizeWithin(2.06, RISER.size_ranges.width), 2.1)
  })

  it('keeps a side within the range of its element', () => {
    assert.equal(sizeWithin(0.1, RISER.size_ranges.width), 0.5)
    assert.equal(sizeWithin(30, RISER.size_ranges.width), 12)
    assert.equal(sizeWithin(0.5, DRUM_RUG.size_ranges.width), 1)
    assert.equal(sizeWithin(8, DRUM_RUG.size_ranges.depth), 6)
    assert.equal(sizeWithin(30, BACKDROP.size_ranges.width), 12)
  })
})

describe('steppedSize', () => {
  // A snare's depth in inches (#1537): 3" to 9" on the half inch.
  it('rounds to a step of its own, then keeps the value within the range', () => {
    assert.equal(steppedSize(5.3, 3, 9, 0.5), 5.5)
    assert.equal(steppedSize(5.2, 3, 9, 0.5), 5)
    assert.equal(steppedSize(2, 3, 9, 0.5), 3)
    assert.equal(steppedSize(12, 3, 9, 0.5), 9)
    assert.equal(steppedSize(2.06, 0.5, 12), 2.1)
  })
})

describe('sizeFormat', () => {
  it('writes a size with one decimal at most, in the decimals of the language', () => {
    assert.equal(sizeFormat('fr').format(2.5), '2,5')
    assert.equal(sizeFormat('en').format(2.54), '2.5')
    assert.equal(sizeFormat('fr').format(22), '22')
  })
})

describe('measureIn', () => {
  it("writes a property's size in its unit: a drum's in inches, a riser's in centimetres (#1540)", () => {
    assert.equal(measureIn('fr')(5.5, 'inch'), '5,5"')
    assert.equal(measureIn('en')(5.5, 'inch'), '5.5"')
    assert.equal(measureIn('fr')(22, 'inch'), '22"')
    assert.equal(measureIn('fr')(60, 'cm'), '60 cm')
    assert.equal(measureIn('en')(60, 'cm'), '60 cm')
    assert.equal(measureIn('fr')(60, undefined), '60')
  })

  it("names a unit's suffix, none for a unit it does not know", () => {
    assert.equal(unitSuffix('inch'), '"')
    assert.equal(unitSuffix('cm'), ' cm')
    assert.equal(unitSuffix(undefined), '')
  })
})

describe('storedSize', () => {
  it('keeps a resizable element its own width and depth', () => {
    assert.deepEqual(storedSize({ icon: 'riser', width: 3, depth: 2 }, RISER, 8), {
      width: 3,
      depth: 2
    })
  })

  it('reads a riser saved with a scale as 6% of the stage width per unit of scale, square', () => {
    assert.deepEqual(storedSize({ icon: 'riser', scale: 2 }, RISER, 10), { width: 1.2, depth: 1.2 })
    assert.deepEqual(storedSize({ icon: 'riser', scale: 2.5 }, RISER, 8), {
      width: 1.2,
      depth: 1.2
    })
  })

  it('reads a riser with no scale at all as scale 1', () => {
    assert.deepEqual(storedSize({ icon: 'riser' }, RISER, 10), { width: 0.6, depth: 0.6 })
  })

  it('keeps a tiny legacy riser above the smallest size the server accepts', () => {
    assert.deepEqual(storedSize({ icon: 'riser', scale: 0.5 }, RISER, 4), {
      width: 0.5,
      depth: 0.5
    })
  })

  it('reads a drum rug saved before it could be sized as its model, fringes included', () => {
    assert.deepEqual(storedSize({ icon: 'drum_rug' }, DRUM_RUG, 8), { width: 2, depth: 1.8 })
  })

  it('stores only the width of a backdrop, whose depth its model keeps', () => {
    assert.deepEqual(storedSize({ icon: 'backdrop', width: 6 }, BACKDROP, 8), { width: 6 })
    assert.deepEqual(storedSize({ icon: 'backdrop' }, BACKDROP, 8), { width: 3 })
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

  it('takes a backdrop its width from the plot and its depth from its model', () => {
    assert.deepEqual(footprintOf({ icon: 'backdrop', width: 7.5 }, BACKDROP, 8), {
      width: 7.5,
      depth: 0.6
    })
  })

  it('covers nothing while the catalogue has not loaded', () => {
    assert.deepEqual(footprintOf({ icon: 'drum_kit' }, undefined, 8), { width: 0, depth: 0 })
  })
})

describe('newElementSize', () => {
  it('starts a riser as a drum riser, 2 m square', () => {
    assert.deepEqual(newElementSize(RISER, 8), { width: 2, depth: 2 })
  })

  it('starts any other resizable element at its model size', () => {
    assert.deepEqual(newElementSize(DRUM_RUG, 8), { width: 2, depth: 1.8 })
    assert.deepEqual(newElementSize(BACKDROP, 8), { width: 3 })
  })

  it('gives an element its model sizes nothing to store', () => {
    assert.deepEqual(newElementSize(KIT, 8), {})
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

describe('rotated', () => {
  it('turns a vector clockwise on the Plan, y growing toward the audience', () => {
    const quarter = rotated({ x: 1, y: 0 }, 90)

    assert.ok(Math.abs(quarter.x) < 1e-9 && Math.abs(quarter.y - 1) < 1e-9)
    assert.deepEqual(rotated({ x: 0.3, y: -0.2 }, 0), { x: 0.3, y: -0.2 })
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

describe('percentStyle', () => {
  it('places a rectangle in fractions of the stage as CSS percentages', () => {
    assert.deepEqual(percentStyle({ left: 0.25, top: 0.5, right: 0.75, bottom: 1 }), {
      left: '25%',
      top: '50%',
      width: '50%',
      height: '50%'
    })
  })
})
