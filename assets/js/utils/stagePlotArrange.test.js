import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import {
  alignedPlacements,
  arrangedItems,
  distributedPlacements,
  panelTurn,
  placementsAtGap,
  turnedTo
} from './stagePlotArrange.js'
import {
  applyPlacements,
  quarterTurned,
  startTurnDrag,
  turnDraggedSelection
} from './stagePlotDrag.js'
import { selectionCentre } from './stagePlotMeasurements.js'

/** 10 m by 5 m: a hundredth of the stage is 10 cm across and 5 cm in depth. */
const STAGE = { width: 10, aspect_ratio: 2 }
const ICONS = {
  box: { footprint_width: 1, footprint_depth: 1 },
  wide: { footprint_width: 2, footprint_depth: 1 }
}

/**
 * In metres: a's footprint runs 1.5 to 2.5 across and 1 to 2 in depth, b's 4 to 6 and 2 to 3, c's 6.5
 * to 7.5 and 3.5 to 4.5, d's 8.5 to 9.5 and 2 to 3.
 */
function plot(groupOfAb = null) {
  const group = groupOfAb ? { group: groupOfAb } : {}

  return [
    { id: 'a', icon: 'box', x: 0.2, y: 0.3, rotation: 0, ...group },
    { id: 'b', icon: 'wide', x: 0.5, y: 0.5, rotation: 0, ...group },
    { id: 'c', icon: 'box', x: 0.7, y: 0.8, rotation: 0 },
    { id: 'd', icon: 'box', x: 0.9, y: 0.5, rotation: 0 }
  ]
}

/** Each placement as `id: [x, y]`. */
function placed(placements) {
  return Object.fromEntries(placements.map(({ id, x, y }) => [id, [x, y]]))
}

describe('arrangedItems', () => {
  it('counts a group selected whole as one item, and any other element as itself', () => {
    const elements = plot('g')

    assert.deepEqual(
      arrangedItems(elements.slice(0, 3), elements).map((item) => item.map(({ id }) => id)),
      [['a', 'b'], ['c']]
    )
    assert.deepEqual(
      arrangedItems([elements[1], elements[2]], elements).map((item) => item.map(({ id }) => id)),
      [['b'], ['c']]
    )
  })
})

describe('« Aligner »', () => {
  const elements = plot()
  const selected = elements.slice(0, 3)
  const align = (edge) => placed(alignedPlacements(selected, elements, edge, ICONS, STAGE))

  it('brings each footprint to an edge or the middle of the selection, across', () => {
    assert.deepEqual(align('left'), { a: [0.2, 0.3], b: [0.25, 0.5], c: [0.2, 0.8] })
    assert.deepEqual(align('centre'), { a: [0.45, 0.3], b: [0.45, 0.5], c: [0.45, 0.8] })
    assert.deepEqual(align('right'), { a: [0.7, 0.3], b: [0.65, 0.5], c: [0.7, 0.8] })
  })

  it('and in depth', () => {
    assert.deepEqual(align('back'), { a: [0.2, 0.3], b: [0.5, 0.3], c: [0.7, 0.3] })
    assert.deepEqual(align('middle'), { a: [0.2, 0.55], b: [0.5, 0.55], c: [0.7, 0.55] })
    assert.deepEqual(align('front'), { a: [0.2, 0.8], b: [0.5, 0.8], c: [0.7, 0.8] })
  })

  it('aligns a group by its box, its members keeping their places in it', () => {
    const grouped = plot('g')
    const groupAndC = grouped.slice(0, 3)

    assert.deepEqual(placed(alignedPlacements(groupAndC, grouped, 'left', ICONS, STAGE)), {
      a: [0.2, 0.3],
      b: [0.5, 0.5],
      c: [0.2, 0.8]
    })
    assert.deepEqual(placed(alignedPlacements(groupAndC, grouped, 'right', ICONS, STAGE)), {
      a: [0.35, 0.3],
      b: [0.65, 0.5],
      c: [0.7, 0.8]
    })
  })

  it('keeps a group whole at the stage edge, stopping where its first centre reaches it', () => {
    // c, 2 m wide, overhangs the right edge by a metre: the group's box would go 3.5 m right.
    const elements = [
      { id: 'a', icon: 'box', x: 0.5, y: 0.3, rotation: 0, group: 'g' },
      { id: 'b', icon: 'box', x: 0.7, y: 0.5, rotation: 0, group: 'g' },
      { id: 'c', icon: 'wide', x: 1, y: 0.8, rotation: 0 }
    ]

    assert.deepEqual(placed(alignedPlacements(elements, elements, 'right', ICONS, STAGE)), {
      a: [0.8, 0.3],
      b: [1, 0.5],
      c: [1, 0.8]
    })
  })
})

describe('« Répartir »', () => {
  it('spaces the centres equally across, the first and the last staying', () => {
    const elements = plot()

    assert.deepEqual(placed(distributedPlacements(elements, elements, 'x', ICONS, STAGE)), {
      a: [0.2, 0.3],
      b: [0.4333, 0.5],
      c: [0.6667, 0.8],
      d: [0.9, 0.5]
    })
  })

  it('and in depth, in the order the centres stand', () => {
    const elements = plot()

    assert.deepEqual(placed(distributedPlacements(elements, elements, 'y', ICONS, STAGE)), {
      a: [0.2, 0.3],
      b: [0.5, 0.4667],
      d: [0.9, 0.6333],
      c: [0.7, 0.8]
    })
  })

  it('spaces a group as one item, by the centre of its box', () => {
    const elements = plot('g')

    assert.deepEqual(placed(distributedPlacements(elements, elements, 'x', ICONS, STAGE)), {
      a: [0.2, 0.3],
      b: [0.5, 0.5],
      c: [0.6375, 0.8],
      d: [0.9, 0.5]
    })
  })

  it('does nothing for fewer than three items', () => {
    const elements = plot('g')

    assert.deepEqual(distributedPlacements(elements.slice(0, 3), elements, 'x', ICONS, STAGE), [])
  })
})

describe('the position fields of a selection', () => {
  it('place its box from the left edge or from the front edge, the shape kept', () => {
    const elements = plot()
    const selected = [elements[0], elements[2]]

    assert.deepEqual(placed(placementsAtGap('left', 1, selected, ICONS, STAGE)), {
      a: [0.15, 0.3],
      c: [0.65, 0.8]
    })
    assert.deepEqual(placed(placementsAtGap('front', 1, selected, ICONS, STAGE)), {
      a: [0.2, 0.2],
      c: [0.7, 0.7]
    })
  })
})

describe('a selection turned from « Propriétés »', () => {
  it('turns about the box, then back to where it was along the same turn', () => {
    const elements = plot()
    const selected = elements.slice(0, 2)

    const first = turnedTo(panelTurn(null, selected, ICONS, STAGE), 90, STAGE)
    assert.deepEqual(first.placements, [
      { id: 'a', x: 0.425, y: 0.05, rotation: 90 },
      { id: 'b', x: 0.325, y: 0.65, rotation: 90 }
    ])
    applyPlacements(elements, first.placements)

    const same = panelTurn(first.turn, selected, ICONS, STAGE)
    assert.equal(same, first.turn)
    applyPlacements(elements, turnedTo(same, 0, STAGE).placements)
    assert.deepEqual(placed(selected), { a: [0.2, 0.3], b: [0.5, 0.5] })
  })

  it('starts again once something else moved the selection', () => {
    const elements = plot()
    const selected = elements.slice(0, 2)
    const { turn } = turnedTo(panelTurn(null, selected, ICONS, STAGE), 90, STAGE)

    assert.notEqual(panelTurn(turn, selected, ICONS, STAGE), turn)
  })

  it('refuses an angle that would take a centre off the stage', () => {
    const elements = plot()
    const selected = [elements[0], elements[3]]

    assert.equal(turnedTo(panelTurn(null, selected, ICONS, STAGE), 90, STAGE), null)
  })
})

describe('one turn rule, for one element and for a group (#1536)', () => {
  // The grip grabbed right of a pivot drawn at (100, 100), then turned 10 degrees.
  const CENTRE = { x: 100, y: 100 }
  const GRAB = { x: 200, y: 100 }
  const TEN_DEGREES = {
    x: 100 + 100 * Math.cos(Math.PI / 18),
    y: 100 + 100 * Math.sin(Math.PI / 18)
  }
  const one = () => [{ id: 'a', icon: 'box', x: 0.5, y: 0.5, rotation: 37 }]
  const group = () => [
    { id: 'a', icon: 'box', x: 0.45, y: 0.5, rotation: 37, group: 'g' },
    { id: 'b', icon: 'box', x: 0.55, y: 0.5, rotation: 100, group: 'g' }
  ]
  const rotations = (elements) => elements.map(({ rotation }) => rotation)
  const pivotOf = (elements) => selectionCentre(elements, ICONS, STAGE)

  function byGrip(elements, snap) {
    const drag = startTurnDrag(elements, CENTRE, GRAB, 1, pivotOf(elements))
    turnDraggedSelection(drag, elements, TEN_DEGREES, snap, STAGE)

    return rotations(elements)
  }

  function byQuarterButton(elements) {
    applyPlacements(elements, quarterTurned(elements, pivotOf(elements), STAGE))

    return rotations(elements)
  }

  function byPanel(elements, rotation) {
    const turn = panelTurn(null, elements, ICONS, STAGE)
    applyPlacements(elements, turnedTo(turn, rotation, STAGE).placements)

    return rotations(elements)
  }

  it('lands the first on the 15 degree steps with the grip, to the degree off them, the others by as much', () => {
    assert.deepEqual(byGrip(one(), true), [45])
    assert.deepEqual(byGrip(group(), true), [45, 108])
    assert.deepEqual(byGrip(one(), false), [47])
    assert.deepEqual(byGrip(group(), false), [47, 110])
  })

  it('takes the first on to its next quarter turn with the button, the others by as much', () => {
    assert.deepEqual(byQuarterButton(one()), [90])
    assert.deepEqual(byQuarterButton(group()), [90, 153])
  })

  it('gives the first the angle the panel asks for, the others by as much', () => {
    assert.deepEqual(byPanel(one(), 90), [90])
    assert.deepEqual(byPanel(group(), 90), [90, 153])
  })

  it('turns one element about its own centre, so it stays where it stands', () => {
    const elements = one()
    byGrip(elements, true)
    byQuarterButton(elements)
    byPanel(elements, 270)

    assert.deepEqual(placed(elements), { a: [0.5, 0.5] })
  })
})
