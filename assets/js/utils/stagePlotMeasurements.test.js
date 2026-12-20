import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { toFraction } from '../constants/stagePlot.js'
import {
  boxGaps,
  edgeGaps,
  endTicks,
  footprintCorners,
  footprintsOverlap,
  gapBetween,
  isNewGap,
  measurements,
  measurementsFor,
  positionAtGap,
  selectionBox,
  selectionMeasurements
} from './stagePlotMeasurements.js'

const STAGE = { width: 8, depth: 6 }

function square(x, y, side = 1, rotation = 0) {
  return { centre: { x, y }, size: { width: side, depth: side }, rotation }
}

function rounded(point) {
  return { x: Math.round(point.x * 1000) / 1000, y: Math.round(point.y * 1000) / 1000 }
}

function linesBySide(lines) {
  return Object.fromEntries(
    lines.map((line) => [
      line.side,
      {
        from: rounded(line.from),
        to: rounded(line.to),
        length: Math.round(line.length * 1000) / 1000
      }
    ])
  )
}

describe('footprintCorners', () => {
  it('puts the corners of an unrotated footprint around its centre', () => {
    assert.deepEqual(
      footprintCorners({ centre: { x: 2, y: 1 }, size: { width: 2, depth: 1 }, rotation: 0 }),
      [
        { x: 1, y: 0.5 },
        { x: 3, y: 0.5 },
        { x: 3, y: 1.5 },
        { x: 1, y: 1.5 }
      ]
    )
  })

  it('turns them clockwise on screen, as CSS rotate() does', () => {
    const corners = footprintCorners({
      centre: { x: 0, y: 0 },
      size: { width: 2, depth: 1 },
      rotation: 90
    })

    assert.deepEqual(corners.map(rounded), [
      { x: 0.5, y: -1 },
      { x: 0.5, y: 1 },
      { x: -0.5, y: 1 },
      { x: -0.5, y: -1 }
    ])
  })
})

describe('footprintsOverlap', () => {
  it('sees two footprints sharing ground', () => {
    assert.equal(
      footprintsOverlap(footprintCorners(square(0, 0, 2)), footprintCorners(square(1.5, 0, 2))),
      true
    )
  })

  it('sees two footprints apart', () => {
    assert.equal(
      footprintsOverlap(footprintCorners(square(0, 0, 2)), footprintCorners(square(3, 0, 2))),
      false
    )
  })

  it('counts touching as overlapping', () => {
    assert.equal(
      footprintsOverlap(footprintCorners(square(0, 0, 2)), footprintCorners(square(2, 0, 2))),
      true
    )
  })

  it('separates a turned footprint whose box alone would overlap', () => {
    const diamond = footprintCorners(square(2.3, 2.3, 2, 45))

    assert.equal(footprintsOverlap(footprintCorners(square(0, 0, 2)), diamond), false)
  })
})

describe('gapBetween', () => {
  it('joins the nearest points of two footprints', () => {
    const gap = gapBetween(footprintCorners(square(0, 0)), footprintCorners(square(3, 0)))

    assert.equal(gap.length, 2)
    assert.equal(gap.from.x, 0.5)
    assert.equal(gap.to.x, 2.5)
    assert.equal(gap.from.y, gap.to.y)
  })

  it('measures to a turned footprint from its nearest corner', () => {
    const gap = gapBetween(
      footprintCorners(square(0, 0)),
      footprintCorners(square(3, 0, Math.SQRT2, 45))
    )

    assert.deepEqual(rounded(gap.to), { x: 2, y: 0 })
    assert.equal(Math.round(gap.length * 1000) / 1000, 1.5)
  })
})

describe('measurements', () => {
  it('measures to each edge of the stage from the middle of the element', () => {
    assert.deepEqual(linesBySide(measurements(square(2, 3), [], STAGE)), {
      left: { from: { x: 0, y: 3 }, to: { x: 1.5, y: 3 }, length: 1.5 },
      right: { from: { x: 2.5, y: 3 }, to: { x: 8, y: 3 }, length: 5.5 },
      back: { from: { x: 2, y: 0 }, to: { x: 2, y: 2.5 }, length: 2.5 },
      front: { from: { x: 2, y: 3.5 }, to: { x: 2, y: 6 }, length: 2.5 }
    })
  })

  it('measures from the box a turned element fills', () => {
    const lines = linesBySide(
      measurements(
        { centre: { x: 4, y: 3 }, size: { width: 2, depth: 1 }, rotation: 90 },
        [],
        STAGE
      )
    )

    assert.equal(lines.left.length, 3.5)
    assert.equal(lines.back.length, 2)
  })

  it('measures to the nearest neighbour', () => {
    const lines = linesBySide(measurements(square(2, 3), [square(4, 3), square(5.5, 3)], STAGE))

    // Between two parallel faces any level line is as short; the proof of concept draws it from a corner.
    assert.equal(lines.neighbour.length, 1)
    assert.equal(lines.neighbour.from.x, 2.5)
    assert.equal(lines.neighbour.to.x, 3.5)
    assert.equal(lines.neighbour.from.y, lines.neighbour.to.y)
  })

  it('skips a neighbour it stands on, and measures to the next one', () => {
    const riser = { centre: { x: 2, y: 3 }, size: { width: 3, depth: 2 }, rotation: 0 }
    const lines = linesBySide(measurements(square(2, 3), [riser, square(5, 3)], STAGE))

    assert.equal(lines.neighbour.length, 2)
  })

  it('leaves out a neighbour further than 4 m', () => {
    const lines = linesBySide(measurements(square(1, 3), [square(6.6, 3)], STAGE))

    assert.equal(lines.neighbour, undefined)
  })

  it('leaves out a line too short to read', () => {
    const lines = linesBySide(measurements(square(0.52, 3), [], STAGE))

    assert.equal(lines.left, undefined)
    assert.equal(lines.right.length, 6.98)
  })
})

describe('measurementsFor', () => {
  const icons = {
    guitar_amp: { is_resizable: false, footprint_width: 0.6, footprint_depth: 0.4 },
    riser: {
      is_resizable: true,
      size_ranges: { width: { min: 0.5, max: 12 }, depth: { min: 0.5, max: 12 } }
    }
  }

  it('reads the plot in metres, each element with its model’s footprint', () => {
    const amp = { id: 'amp', icon: 'guitar_amp', x: 0.25, y: 0.5, rotation: 0 }
    const riser = { id: 'riser', icon: 'riser', x: 0.75, y: 0.5, width: 2, depth: 2 }

    const { lines, outline } = measurementsFor(amp, [amp, riser], icons, {
      width: 8,
      aspect_ratio: 2
    })

    assert.deepEqual(outline.map(rounded), [
      { x: 1.7, y: 1.8 },
      { x: 2.3, y: 1.8 },
      { x: 2.3, y: 2.2 },
      { x: 1.7, y: 2.2 }
    ])
    assert.deepEqual(linesBySide(lines), {
      left: { from: { x: 0, y: 2 }, to: { x: 1.7, y: 2 }, length: 1.7 },
      right: { from: { x: 2.3, y: 2 }, to: { x: 8, y: 2 }, length: 5.7 },
      back: { from: { x: 2, y: 0 }, to: { x: 2, y: 1.8 }, length: 1.8 },
      front: { from: { x: 2, y: 2.2 }, to: { x: 2, y: 4 }, length: 1.8 },
      neighbour: { from: { x: 2.3, y: 1.8 }, to: { x: 5, y: 1.8 }, length: 2.7 }
    })
  })

  it('reads a riser at the size the plot gives it, on a stage saved without a width', () => {
    const riser = { id: 'riser', icon: 'riser', x: 0.5, y: 0.5, width: 3, depth: 2 }

    assert.deepEqual(measurementsFor(riser, [riser], icons, { aspect_ratio: 2 }).outline, [
      { x: 2.5, y: 1 },
      { x: 5.5, y: 1 },
      { x: 5.5, y: 3 },
      { x: 2.5, y: 3 }
    ])
  })

  it('never measures an element against itself', () => {
    const amp = { id: 'amp', icon: 'guitar_amp', x: 0.5, y: 0.5 }

    const { lines } = measurementsFor(amp, [amp], icons, { width: 8, aspect_ratio: 2 })

    assert.deepEqual(
      lines.map((line) => line.side),
      ['left', 'right', 'back', 'front']
    )
  })
})

describe('the position fields', () => {
  const AMP = { is_resizable: false, footprint_width: 0.6, footprint_depth: 0.4 }
  // 8 m by 4 m.
  const DOC_STAGE = { width: 8, aspect_ratio: 2 }

  /** As the fields show them: to the centimetre, the stored fractions being to 4 decimals. */
  function shown(gaps) {
    return { left: Math.round(gaps.left * 100) / 100, front: Math.round(gaps.front * 100) / 100 }
  }

  it('reads the gaps from the left edge and the front edge to the footprint', () => {
    const amp = { id: 'amp', icon: 'guitar_amp', x: 0.25, y: 0.5, rotation: 0 }

    assert.deepEqual(shown(edgeGaps(amp, AMP, DOC_STAGE)), { left: 1.7, front: 1.8 })
  })

  it('reads the footprint turned with the element', () => {
    const amp = { id: 'amp', icon: 'guitar_amp', x: 0.25, y: 0.5, rotation: 90 }

    assert.deepEqual(shown(edgeGaps(amp, AMP, DOC_STAGE)), { left: 1.8, front: 1.7 })
  })

  it('shows what the left and front dimension lines show', () => {
    const amp = { id: 'amp', icon: 'guitar_amp', x: 0.3141, y: 0.7183, rotation: 30 }
    const gaps = edgeGaps(amp, AMP, DOC_STAGE)
    const { lines } = measurementsFor(amp, [amp], { guitar_amp: AMP }, DOC_STAGE)
    const length = (side) => lines.find((line) => line.side === side).length

    assert.ok(Math.abs(length('left') - gaps.left) < 1e-12)
    assert.ok(Math.abs(length('front') - gaps.front) < 1e-12)
  })

  it('turns a gap into the centre that leaves it, and back', () => {
    const amp = { id: 'amp', icon: 'guitar_amp', x: 0.5, y: 0.5, rotation: 90 }

    // 1.25 m from the left edge, plus half the turned depth: a centre 1.45 m in.
    assert.deepEqual(positionAtGap('left', 1.25, amp, AMP, DOC_STAGE), { x: toFraction(1.45 / 8) })
    // 0.8 m from the front edge, plus half the turned width: a centre 1.1 m from it.
    assert.deepEqual(positionAtGap('front', 0.8, amp, AMP, DOC_STAGE), {
      y: toFraction(1 - 1.1 / 4)
    })

    const moved = {
      ...amp,
      ...positionAtGap('left', 1.25, amp, AMP, DOC_STAGE),
      ...positionAtGap('front', 0.8, amp, AMP, DOC_STAGE)
    }
    assert.deepEqual(shown(edgeGaps(moved, AMP, DOC_STAGE)), { left: 1.25, front: 0.8 })
  })

  it('keeps a typed value as typed, off the grid', () => {
    const amp = { id: 'amp', icon: 'guitar_amp', x: 0.5, y: 0.5, rotation: 0 }
    const moved = { ...amp, ...positionAtGap('left', 1.23, amp, AMP, DOC_STAGE) }

    assert.equal(shown(edgeGaps(moved, AMP, DOC_STAGE)).left, 1.23)
  })

  it('keeps the centre within the stage', () => {
    const amp = { id: 'amp', icon: 'guitar_amp', x: 0.5, y: 0.5, rotation: 0 }

    assert.deepEqual(positionAtGap('left', 20, amp, AMP, DOC_STAGE), { x: 1 })
    assert.deepEqual(positionAtGap('front', -3, amp, AMP, DOC_STAGE), { y: 1 })
  })
})

describe('isNewGap', () => {
  it('ignores the gap sent back as the field shows it, so leaving a field moves nothing', () => {
    assert.equal(isNewGap(1.68, 1.68234), false)
    assert.equal(isNewGap(-0.3, -0.29999), false)
  })

  it('takes a value typed a centimetre or more away', () => {
    assert.equal(isNewGap(1.69, 1.68234), true)
    assert.equal(isNewGap(0, 0.3), true)
  })
})

describe('endTicks', () => {
  it('crosses each end of a dimension line, 9 cm long', () => {
    const line = { from: { x: 0, y: 1 }, to: { x: 2, y: 1 }, length: 2 }

    assert.deepEqual(
      endTicks(line).map(({ from, to }) => [rounded(from), rounded(to)]),
      [
        [
          { x: 0, y: 0.955 },
          { x: 0, y: 1.045 }
        ],
        [
          { x: 2, y: 0.955 },
          { x: 2, y: 1.045 }
        ]
      ]
    )
  })
})

describe('a selection measured by its box (#1536)', () => {
  const icons = {
    guitar_amp: { is_resizable: false, footprint_width: 0.6, footprint_depth: 0.4 },
    riser: {
      is_resizable: true,
      size_ranges: { width: { min: 0.5, max: 12 }, depth: { min: 0.5, max: 12 } }
    }
  }
  // 8 m by 4 m: the first amp at (2, 2), the second at (3, 2) turned a quarter, the riser at (6, 2).
  const DOC_STAGE = { width: 8, aspect_ratio: 2 }
  const amp = { id: 'amp', icon: 'guitar_amp', x: 0.25, y: 0.5, rotation: 0 }
  const turned = { id: 'turned', icon: 'guitar_amp', x: 0.375, y: 0.5, rotation: 90 }
  const riser = { id: 'riser', icon: 'riser', x: 0.75, y: 0.5, width: 2, depth: 2 }

  it('is the box around every turned footprint, its gaps read as the position fields read them', () => {
    const box = selectionBox([amp, turned], icons, DOC_STAGE)

    assert.deepEqual(rounded({ x: box.left, y: box.back }), { x: 1.7, y: 1.7 })
    assert.deepEqual(rounded({ x: box.right, y: box.front }), { x: 3.2, y: 2.3 })
    const gaps = boxGaps(box, DOC_STAGE)
    assert.deepEqual(rounded({ x: gaps.left, y: gaps.front }), { x: 1.7, y: 1.7 })
  })

  it('measures the box to each edge, and to the nearest element outside it', () => {
    const { lines, outline } = selectionMeasurements(
      [amp, turned],
      [amp, turned, riser],
      icons,
      DOC_STAGE
    )

    assert.deepEqual(outline.map(rounded), [
      { x: 1.7, y: 1.7 },
      { x: 3.2, y: 1.7 },
      { x: 3.2, y: 2.3 },
      { x: 1.7, y: 2.3 }
    ])
    assert.deepEqual(linesBySide(lines), {
      left: { from: { x: 0, y: 2 }, to: { x: 1.7, y: 2 }, length: 1.7 },
      right: { from: { x: 3.2, y: 2 }, to: { x: 8, y: 2 }, length: 4.8 },
      back: { from: { x: 2.45, y: 0 }, to: { x: 2.45, y: 1.7 }, length: 1.7 },
      front: { from: { x: 2.45, y: 2.3 }, to: { x: 2.45, y: 4 }, length: 1.7 },
      neighbour: { from: { x: 3.2, y: 1.7 }, to: { x: 5, y: 1.7 }, length: 1.8 }
    })
  })

  it('measures one element as measurementsFor() does, turned outline included', () => {
    assert.deepEqual(
      selectionMeasurements([turned], [amp, turned, riser], icons, DOC_STAGE),
      measurementsFor(turned, [amp, turned, riser], icons, DOC_STAGE)
    )
  })
})
