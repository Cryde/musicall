import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { gridLines, toFraction } from '../constants/stagePlot.js'
import {
  alignmentTolerance,
  anyLocked,
  applyPlacements,
  carriedElements,
  dropPlacement,
  duplicatePlacements,
  elementKeyAction,
  moveDraggedElement,
  placePoint,
  resizeDraggedElement,
  selectionKeyAction,
  shiftedTogether,
  snapPoint,
  snapsWith,
  startMoveDrag,
  startResizeDrag,
  startTurnDrag,
  turnDraggedSelection,
  turnedTogether
} from './stagePlotDrag.js'
import { stageDepthOf } from './stagePlotScale.js'

/**
 * These pin the fix for the mid gesture reseed: the three drags used to hold the element object
 * itself, and RiderStagePlotEditor.seed() replaces every object rather than mutating it. A save
 * landing while a fresh drag had started but not yet dirtied the document reseeded under the
 * gesture, and the handlers went on writing to an orphan while the keyed v-for had already bound
 * the DOM node to the fresh one. The element stopped following the pointer for the rest of the
 * gesture.
 *
 * Run with `npm test`. Node's own runner, so this costs no dependency. The pointer wiring itself
 * still has no coverage, because that would need jsdom and a component harness.
 */

function element(id, values = {}) {
  return { id, icon: 'ampli', x: 0.5, y: 0.5, rotation: 0, ...values }
}

/** 8 m by 5 m: a grid step is 0.0125 of the stage across and 0.02 in depth. */
const STAGE = { width: 8, aspect_ratio: 1.6 }

/** Where a point sits in metres, across from the centre line and in depth from the front edge. */
function fromReferences(point, stage) {
  return { across: (point.x - 0.5) * stage.width, fromFront: (1 - point.y) * stageDepthOf(stage) }
}

/**
 * Whether `metres` is a whole number of 10 cm steps, give or take what rounding a fraction of a
 * `length` metres side to 4 decimals can move it.
 */
function onGrid(metres, length) {
  const steps = metres / 0.1

  return Math.abs(steps - Math.round(steps)) * 0.1 <= 0.00005 * length + 1e-12
}

/** What seed() does to the list: the same document, rebuilt as brand new objects. */
function reseed(elements) {
  return elements.map((entry) => ({ ...entry }))
}

describe('carriedElements', () => {
  it('resolves the element a gesture was started on', () => {
    const elements = [element('a'), element('b')]
    const drag = startMoveDrag(elements[1], { x: 0.5, y: 0.5 }, 1)

    assert.deepEqual(carriedElements(drag, elements), [elements[1]])
  })

  it('resolves the fresh object after a reseed, never the one the gesture started on', () => {
    const elements = [element('a'), element('b')]
    const grabbed = elements[0]
    const drag = startMoveDrag(grabbed, { x: 0.5, y: 0.5 }, 1)

    const reseeded = reseed(elements)

    assert.equal(carriedElements(drag, reseeded)[0], reseeded[0])
    assert.notEqual(carriedElements(drag, reseeded)[0], grabbed)
  })

  it('returns null when the element left the list, rather than throwing', () => {
    const drag = startMoveDrag(element('a'), { x: 0.5, y: 0.5 }, 1)

    assert.equal(carriedElements(drag, [element('b')]), null)
    assert.equal(carriedElements(drag, []), null)
  })
})

describe('startMoveDrag', () => {
  it('holds the id and not the element, so a reseed has nothing to orphan', () => {
    const drag = startMoveDrag(element('a', { x: 0.5, y: 0.75 }), { x: 0.25, y: 0.75 }, 7)

    assert.deepEqual(drag, {
      elementId: 'a',
      pointerId: 7,
      offsetX: 0.25,
      offsetY: 0,
      starts: [{ id: 'a', x: 0.5, y: 0.75 }]
    })
  })
})

describe('moveDraggedElement', () => {
  it('moves the element the user grabbed after a reseed has replaced it', () => {
    const elements = [element('a', { x: 0.4, y: 0.4 }), element('b', { x: 0.8, y: 0.8 })]
    const grabbed = elements[0]
    const drag = startMoveDrag(grabbed, { x: 0.4, y: 0.4 }, 1)

    // The save from a previous edit lands, the editor reseeds, and the drag is still running.
    const reseeded = reseed(elements)
    const moved = moveDraggedElement(drag, reseeded, { x: 0.6, y: 0.5 }, STAGE, false)

    assert.equal(moved, reseeded[0])
    assert.equal(reseeded[0].x, 0.6)
    assert.equal(reseeded[0].y, 0.5)
    // The object the gesture started on is the one that used to be moved instead, invisibly.
    assert.equal(grabbed.x, 0.4)
    assert.equal(grabbed.y, 0.4)
  })

  it('keeps the grab offset across a reseed, so the element does not jump under the pointer', () => {
    const elements = [element('a', { x: 0.4, y: 0.4 })]
    const drag = startMoveDrag(elements[0], { x: 0.35, y: 0.35 }, 1)

    const reseeded = reseed(elements)
    moveDraggedElement(drag, reseeded, { x: 0.55, y: 0.55 }, STAGE, false)

    assert.equal(reseeded[0].x, 0.6)
    assert.equal(reseeded[0].y, 0.6)
  })

  it('leaves the moved element inside the list, so the guides can skip it by identity', () => {
    const elements = [element('a', { x: 0.4, y: 0.4 }), element('b')]
    const drag = startMoveDrag(elements[0], { x: 0.4, y: 0.4 }, 1)

    const reseeded = reseed(elements)
    const moved = moveDraggedElement(drag, reseeded, { x: 0.6, y: 0.5 }, STAGE, false)

    assert.ok(reseeded.includes(moved))
  })

  it('snaps to the grid, and places freely when the gesture does not snap', () => {
    const elements = [element('a', { x: 0.4, y: 0.4 })]
    const drag = startMoveDrag(elements[0], { x: 0.4, y: 0.4 }, 1)

    // 0.88 m right of the centre line and 1.935 m from the front: 0.9 m and 1.9 m.
    moveDraggedElement(drag, elements, { x: 0.61, y: 0.613 }, STAGE, true)
    assert.deepEqual({ x: elements[0].x, y: elements[0].y }, { x: 0.6125, y: 0.62 })

    moveDraggedElement(drag, elements, { x: 0.61, y: 0.613 }, STAGE, false)
    assert.deepEqual({ x: elements[0].x, y: elements[0].y }, { x: 0.61, y: 0.613 })
  })

  it('leaves a locked element where it is and ends the drag, even locked by a reseed mid drag', () => {
    const elements = [element('a', { x: 0.4, y: 0.4 })]
    const drag = startMoveDrag(elements[0], { x: 0.4, y: 0.4 }, 1)

    const reseeded = reseed([{ ...elements[0], locked: true }])
    const moved = moveDraggedElement(drag, reseeded, { x: 0.61, y: 0.61 }, STAGE, true)

    assert.equal(moved, null)
    assert.equal(carriedElements(drag, reseeded), null)
    assert.deepEqual({ x: reseeded[0].x, y: reseeded[0].y }, { x: 0.4, y: 0.4 })
  })

  it('reports nothing to move once the element has been deleted mid drag', () => {
    const elements = [element('a', { x: 0.4, y: 0.4 }), element('b')]
    const drag = startMoveDrag(elements[0], { x: 0.4, y: 0.4 }, 1)

    // Deleted server side, so the reseed comes back without it.
    const reseeded = reseed([elements[1]])

    assert.equal(moveDraggedElement(drag, reseeded, { x: 0.6, y: 0.5 }, STAGE, false), null)
    assert.deepEqual(reseeded, [element('b')])
  })
})

describe('resizeDraggedElement', () => {
  const CENTRE = { x: 0, y: 0 }
  // 50 pixels to the metre: a 2 m riser is drawn 100 pixels wide, its width grip 50 pixels out.
  const PIXELS_PER_METRE = 50
  const RISER_RANGE = { min: 0.5, max: 12 }

  function riser(id, values = {}) {
    return element(id, { icon: 'riser', width: 2, depth: 2, ...values })
  }

  /** A drag of `axis` grabbed at `point`, within a riser's range unless told otherwise. */
  function grab(grabbed, axis, point, range = RISER_RANGE) {
    return startResizeDrag(grabbed, axis, range, CENTRE, point, PIXELS_PER_METRE, 1)
  }

  it('resizes the riser the user grabbed after a reseed has replaced it', () => {
    const elements = [riser('a'), riser('b')]
    const grabbed = elements[0]
    const drag = grab(grabbed, 'width', { x: 50, y: 0 })

    const reseeded = reseed(elements)
    const resized = resizeDraggedElement(drag, reseeded, { x: 100, y: 0 })

    assert.equal(resized, reseeded[0])
    assert.equal(reseeded[0].width, 4)
    assert.equal(reseeded[0].depth, 2)
    assert.equal(grabbed.width, 2)
  })

  it('sizes the depth from the pointer along the depth, towards the audience', () => {
    const elements = [riser('a')]
    const drag = grab(elements[0], 'depth', { x: 0, y: 50 })

    resizeDraggedElement(drag, elements, { x: 40, y: 75 })

    assert.equal(elements[0].depth, 3)
    assert.equal(elements[0].width, 2)
  })

  it('follows the side turned with the riser', () => {
    // A quarter turn clockwise: the width now runs down the screen.
    const elements = [riser('a', { rotation: 90 })]
    const drag = grab(elements[0], 'width', { x: 0, y: 50 })

    resizeDraggedElement(drag, elements, { x: 0, y: 75 })
    assert.equal(elements[0].width, 3)

    resizeDraggedElement(drag, elements, { x: 75, y: 50 })
    assert.equal(elements[0].width, 2)
  })

  it('does not jump when the grip is grabbed off its middle', () => {
    const elements = [riser('a')]
    const drag = grab(elements[0], 'width', { x: 55, y: 0 })

    resizeDraggedElement(drag, elements, { x: 55, y: 0 })
    assert.equal(elements[0].width, 2)

    resizeDraggedElement(drag, elements, { x: 80, y: 0 })
    assert.equal(elements[0].width, 3)
  })

  it('steps by 10 cm and stays within what a riser may measure', () => {
    const elements = [riser('a')]
    const drag = grab(elements[0], 'width', { x: 50, y: 0 })

    resizeDraggedElement(drag, elements, { x: 57, y: 0 })
    assert.equal(elements[0].width, 2.3)

    resizeDraggedElement(drag, elements, { x: 5000, y: 0 })
    assert.equal(elements[0].width, 12)

    resizeDraggedElement(drag, elements, { x: -40, y: 0 })
    assert.equal(elements[0].width, 0.5)
  })

  it('stays within the range of the element grabbed, 1 to 6 m for a rug', () => {
    const elements = [element('a', { icon: 'rug', width: 2, depth: 2 })]
    const drag = grab(elements[0], 'width', { x: 50, y: 0 }, { min: 1, max: 6 })

    resizeDraggedElement(drag, elements, { x: 5000, y: 0 })
    assert.equal(elements[0].width, 6)

    resizeDraggedElement(drag, elements, { x: -40, y: 0 })
    assert.equal(elements[0].width, 1)
  })

  it('keeps the size of a locked riser', () => {
    const elements = [riser('a', { locked: true })]
    const drag = grab(elements[0], 'width', { x: 50, y: 0 })

    assert.equal(resizeDraggedElement(drag, elements, { x: 100, y: 0 }), null)
    assert.equal(elements[0].width, 2)
  })

  it('reports nothing to resize once the riser has been deleted mid drag', () => {
    const elements = [riser('a'), riser('b')]
    const drag = grab(elements[0], 'width', { x: 50, y: 0 })

    assert.equal(resizeDraggedElement(drag, reseed([elements[1]]), { x: 100, y: 0 }), null)
  })
})

describe('one element turned by the grip', () => {
  const CENTRE = { x: 0, y: 0 }
  const GRABBED_AT = { x: 100, y: 0 }
  // The element's own centre, in metres: a selection of one turns about it.
  const PIVOT = { x: 4, y: 2.5 }
  const turn = (drag, elements, point, snap = true) =>
    turnDraggedSelection(drag, elements, point, snap, STAGE)

  it('turns the element the user grabbed after a reseed has replaced it, where it stands', () => {
    const elements = [element('a', { rotation: 0 }), element('b', { rotation: 0 })]
    const grabbed = elements[0]
    const drag = startTurnDrag([grabbed], CENTRE, GRABBED_AT, 1, PIVOT)

    const reseeded = reseed(elements)
    const turned = turn(drag, reseeded, { x: 0, y: 100 })

    assert.equal(turned, reseeded[0])
    assert.deepEqual(placesOf([reseeded[0]], ['x', 'y', 'rotation']), {
      a: { x: 0.5, y: 0.5, rotation: 90 }
    })
    assert.equal(grabbed.rotation, 0)
  })

  it('keeps the grab offset across a reseed, so the icon does not swing to meet the pointer', () => {
    const elements = [element('a', { rotation: 45 })]
    const drag = startTurnDrag(elements, CENTRE, GRABBED_AT, 1, PIVOT)

    const reseeded = reseed(elements)
    turn(drag, reseeded, GRABBED_AT)

    assert.equal(reseeded[0].rotation, 45)
  })

  it('snaps to fifteen degrees, and takes whole degrees when the pointer asks for it', () => {
    const elements = [element('a', { rotation: 0 })]
    const drag = startTurnDrag(elements, CENTRE, GRABBED_AT, 1, PIVOT)
    const twentyDegrees = { x: Math.cos(Math.PI / 9), y: Math.sin(Math.PI / 9) }

    turn(drag, elements, twentyDegrees)
    assert.equal(elements[0].rotation, 15)

    turn(drag, elements, twentyDegrees, false)
    assert.equal(elements[0].rotation, 20)
  })

  it('keeps the turn of a locked element', () => {
    const elements = [element('a', { rotation: 0, locked: true })]
    const drag = startTurnDrag(elements, CENTRE, GRABBED_AT, 1, PIVOT)

    assert.equal(turn(drag, elements, { x: 0, y: 100 }), null)
    assert.equal(elements[0].rotation, 0)
  })

  it('reports nothing to turn once the element has been deleted mid drag', () => {
    const elements = [element('a'), element('b')]
    const drag = startTurnDrag([elements[0]], CENTRE, GRABBED_AT, 1, PIVOT)

    assert.equal(turn(drag, reseed([elements[1]]), { x: 0, y: 100 }), null)
  })
})

describe('snapsWith', () => {
  it('follows the switch, and Alt flips it for the gesture it is held on', () => {
    assert.equal(snapsWith(true, false), true)
    assert.equal(snapsWith(true, true), false)
    assert.equal(snapsWith(false, false), false)
    assert.equal(snapsWith(false, true), true)
  })

  it('reads a missing modifier as not held', () => {
    assert.equal(snapsWith(true, undefined), true)
  })
})

describe('snapPoint', () => {
  it('steps 10 cm on both axes, so the cells are square whatever the stage', () => {
    // On 8 m by 5 m a step is 0.0125 of the width and 0.02 of the depth: 10 cm either way.
    assert.deepEqual(snapPoint({ x: 0.513, y: 0.487 }, STAGE), { x: 0.5125, y: 0.48 })
  })

  it('counts across from the centre line, so centre stage is on the grid on every width', () => {
    for (const width of [8, 7.5, 12, 8.4, 2.3]) {
      const stage = { width, aspect_ratio: 1.4 }

      assert.equal(snapPoint({ x: 0.5, y: 0.5 }, stage).x, 0.5, `${width} m`)
    }
  })

  it('puts the lines on a 7.5 m stage 5 cm off each 10 cm from the left edge, as from the centre', () => {
    const stage = { width: 7.5, aspect_ratio: 1.5 }

    // 0.62 m right of the centre line lands 0.6 m right of it, 4.35 m from the left edge.
    assert.equal(snapPoint({ x: 0.5 + 0.62 / 7.5, y: 0.5 }, stage).x, toFraction(4.35 / 7.5))
  })

  it('lands on whole metres from the left edge of a 12 m stage, whose centre is at 6 m', () => {
    const stage = { width: 12, aspect_ratio: 1.5 }

    assert.equal(snapPoint({ x: 2.03 / 12, y: 0.5 }, stage).x, toFraction(2 / 12))
  })

  it('counts in depth from the front edge, so 1 m from the front is a grid line', () => {
    // 8 m wide at the default ratio: 5.714 m deep, a depth no whole number of steps divides.
    const stage = { width: 8, aspect_ratio: 1.4 }
    const oneMetreFromTheFront = 1 - 1 / (8 / 1.4)

    assert.equal(snapPoint({ x: 0.5, y: oneMetreFromTheFront + 0.004 }, stage).y, 0.825)
    assert.equal(toFraction(oneMetreFromTheFront), 0.825)
  })

  it('lands on the grid of every stage, on each axis', () => {
    for (const stage of [
      { width: 8, aspect_ratio: 1.4 },
      { width: 7.5, aspect_ratio: 1.3 },
      { width: 12, aspect_ratio: 1.5 }
    ]) {
      for (const [x, y] of [
        [0.137, 0.911],
        [0.49, 0.33],
        [0.8123, 0.0571]
      ]) {
        const { across, fromFront } = fromReferences(snapPoint({ x, y }, stage), stage)

        assert.ok(onGrid(across, stage.width), `${across} m across on ${stage.width} m`)
        assert.ok(
          onGrid(fromFront, stageDepthOf(stage)),
          `${fromFront} m from the front on ${stage.width} m`
        )
      }
    }
  })

  it('keeps the last line inside a stage whose edge falls between two lines', () => {
    // 3.75 m either side of the centre: the last lines are 3.7 m out, 5 cm inside each edge.
    const stage = { width: 7.5, aspect_ratio: 1.5 }

    assert.deepEqual(snapPoint({ x: 1.2, y: 0.5 }, stage).x, toFraction(0.5 + 3.7 / 7.5))
    assert.deepEqual(snapPoint({ x: -0.2, y: 0.5 }, stage).x, toFraction(0.5 - 3.7 / 7.5))
  })

  it('has every line the Plan and the 3D deck draw on a snap point', () => {
    for (const stage of [
      { width: 8, aspect_ratio: 1.4 },
      { width: 7.5, aspect_ratio: 1.3 }
    ]) {
      const width = stage.width
      const depth = stageDepthOf(stage)
      const { centre, across, depth: inDepth } = gridLines({ width, depth })

      for (const line of [centre, ...across]) {
        assert.equal(snapPoint({ x: line / width, y: 0.5 }, stage).x, toFraction(line / width))
      }
      for (const line of inDepth) {
        assert.equal(snapPoint({ x: 0.5, y: line / depth }, stage).y, toFraction(line / depth))
      }
    }
  })

  it('keeps the front edge and the back line inside the stage', () => {
    // 5.714 m deep: the back line is 5.7 m from the front, 1.4 cm in front of the back wall.
    const stage = { width: 8, aspect_ratio: 1.4 }

    assert.equal(snapPoint({ x: 0.5, y: 1.3 }, stage).y, 1)
    assert.equal(snapPoint({ x: 0.5, y: -0.3 }, stage).y, toFraction(1 - 5.7 / (8 / 1.4)))
  })
})

describe('placePoint', () => {
  it('lands on the grid when it snaps', () => {
    assert.deepEqual(placePoint({ x: 0.613, y: 0.613 }, STAGE, true), { x: 0.6125, y: 0.62 })
  })

  it('places freely to the stored precision when it does not', () => {
    assert.deepEqual(placePoint({ x: 0.61234, y: 0.61236 }, STAGE, false), {
      x: 0.6123,
      y: 0.6124
    })
  })

  it('keeps a placement inside the stage either way', () => {
    assert.deepEqual(placePoint({ x: 1.4, y: -0.3 }, STAGE, false), { x: 1, y: 0 })
    assert.deepEqual(placePoint({ x: 1.4, y: 1.3 }, STAGE, true), { x: 1, y: 1 })
  })
})

describe('alignmentTolerance', () => {
  it('is 5 cm on each axis, as a fraction of the stage', () => {
    assert.deepEqual(alignmentTolerance(STAGE), { x: 0.05 / 8, y: 0.05 / 5 })
  })
})

describe('dropPlacement', () => {
  it('places a dropped icon on the grid when it snaps, freely when it does not', () => {
    assert.deepEqual(dropPlacement('ampli', { x: 0.613, y: 0.643 }, STAGE, true), {
      slug: 'ampli',
      x: 0.6125,
      y: 0.64
    })
    assert.deepEqual(dropPlacement('ampli', { x: 0.613, y: 1.2 }, STAGE, false), {
      slug: 'ampli',
      x: 0.613,
      y: 1
    })
  })
})

/** Where the copy of one element goes. */
function duplicatePlacement(source, stage, snap) {
  const [{ x, y }] = duplicatePlacements([{ id: 'a', ...source }], stage, snap)

  return { x, y }
}

describe('duplicatePlacements of one element', () => {
  it('puts the copy 50 cm right and 50 cm toward the audience, on the grid when it snaps', () => {
    assert.deepEqual(duplicatePlacement({ x: 0.5, y: 0.5 }, STAGE, true), { x: 0.5625, y: 0.6 })
    assert.deepEqual(duplicatePlacement({ x: 0.503, y: 0.5 }, STAGE, true), {
      x: 0.5625,
      y: 0.6
    })
    assert.deepEqual(duplicatePlacement({ x: 0.503, y: 0.5 }, STAGE, false), {
      x: 0.5655,
      y: 0.6
    })
  })

  it('goes the other way on an axis where the copy would leave the stage', () => {
    // At the right edge, it goes left; at the front, it goes back; in the corner, both.
    assert.deepEqual(duplicatePlacement({ x: 0.98, y: 0.5 }, STAGE, false), { x: 0.9175, y: 0.6 })
    assert.deepEqual(duplicatePlacement({ x: 0.5, y: 0.95 }, STAGE, false), { x: 0.5625, y: 0.85 })
    assert.deepEqual(duplicatePlacement({ x: 1, y: 1 }, STAGE, true), { x: 0.9375, y: 0.9 })
  })

  it('never puts a copy on its source, at any edge of any stage', () => {
    for (const stage of [
      STAGE,
      { width: 4, aspect_ratio: 4 / 3 },
      { width: 12, aspect_ratio: 1.5 }
    ]) {
      const depth = stageDepthOf(stage)
      for (const x of [0, 0.02, 0.5, 0.97, 1]) {
        for (const y of [0, 0.03, 0.5, 0.98, 1]) {
          for (const snap of [true, false]) {
            const copy = duplicatePlacement({ x, y }, stage, snap)
            const where = `(${x}, ${y}) on ${stage.width} m, ${snap ? 'snapped' : 'free'}`

            // The offset is 50 cm, snapping moves it 5 cm at most.
            assert.ok(Math.abs(copy.x - x) * stage.width >= 0.44, `across from ${where}`)
            assert.ok(Math.abs(copy.y - y) * depth >= 0.44, `in depth from ${where}`)
            assert.ok(copy.x >= 0 && copy.x <= 1 && copy.y >= 0 && copy.y <= 1, where)
          }
        }
      }
    }
  })
})

describe('elementKeyAction', () => {
  function press(key, modifiers = {}) {
    return { key, altKey: false, shiftKey: false, ctrlKey: false, metaKey: false, ...modifiers }
  }

  it('moves 10 cm per arrow, back toward the top and the audience toward the bottom', () => {
    const plotted = element('amp', { x: 0.5, y: 0.5 })

    assert.deepEqual(elementKeyAction(press('ArrowRight'), plotted, STAGE, true), {
      type: 'moved',
      position: { x: 0.5125, y: 0.5 }
    })
    assert.deepEqual(elementKeyAction(press('ArrowUp'), plotted, STAGE, true), {
      type: 'moved',
      position: { x: 0.5, y: 0.48 }
    })
  })

  it('moves 50 cm with Shift', () => {
    const plotted = element('amp', { x: 0.5, y: 0.5 })

    assert.deepEqual(
      elementKeyAction(press('ArrowLeft', { shiftKey: true }), plotted, STAGE, true),
      {
        type: 'moved',
        position: { x: 0.4375, y: 0.5 }
      }
    )
    assert.deepEqual(
      elementKeyAction(press('ArrowDown', { shiftKey: true }), plotted, STAGE, false),
      { type: 'moved', position: { x: 0.5, y: 0.6 } }
    )
  })

  it('lands on the grid while the switch is on, from an element placed off it', () => {
    // 2.4 cm right of the centre line and 2.5 cm in front of a line.
    const plotted = element('amp', { x: 0.503, y: 0.505 })

    assert.deepEqual(elementKeyAction(press('ArrowRight'), plotted, STAGE, true).position, {
      x: 0.5125,
      y: 0.5
    })
  })

  it('moves from where the element is while the switch is off', () => {
    const plotted = element('amp', { x: 0.503, y: 0.505 })

    assert.deepEqual(elementKeyAction(press('ArrowRight'), plotted, STAGE, false).position, {
      x: 0.5155,
      y: 0.505
    })
  })

  it('moves 1 cm with Alt, never snapped, whatever the switch', () => {
    const plotted = element('amp', { x: 0.5, y: 0.5 })

    for (const magnetism of [true, false]) {
      assert.deepEqual(
        elementKeyAction(press('ArrowDown', { altKey: true }), plotted, STAGE, magnetism).position,
        { x: 0.5, y: 0.502 }
      )
    }
  })

  it('moves 1 cm on the largest stage, with positions kept to 4 decimals', () => {
    const plotted = element('amp', { x: 0.5, y: 0.5 })
    const festival = { width: 40, aspect_ratio: 0.5 }

    const across = elementKeyAction(press('ArrowRight', { altKey: true }), plotted, festival, true)
    const inDepth = elementKeyAction(press('ArrowDown', { altKey: true }), plotted, festival, true)

    assert.notEqual(across.position.x, 0.5)
    assert.notEqual(inDepth.position.y, 0.5)
  })

  it('leaves the element itself to the caller', () => {
    const plotted = element('amp', { x: 0.5, y: 0.5 })

    elementKeyAction(press('ArrowRight'), plotted, STAGE, true)

    assert.deepEqual([plotted.x, plotted.y], [0.5, 0.5])
  })

  it('keeps a locked element where it is, taking the arrow so the page does not scroll', () => {
    const plotted = element('amp', { x: 0.5, y: 0.5, locked: true })

    for (const key of ['ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown']) {
      for (const modifiers of [{}, { shiftKey: true }, { altKey: true }]) {
        assert.deepEqual(elementKeyAction(press(key, modifiers), plotted, STAGE, true), {
          type: 'moved',
          position: { x: 0.5, y: 0.5 }
        })
      }
    }
    assert.deepEqual(elementKeyAction(press('Delete'), plotted, STAGE, true), { type: 'delete' })
    assert.deepEqual(elementKeyAction(press('Enter'), plotted, STAGE, true), {
      type: 'edit-label'
    })
  })

  it('deletes on Delete and on Backspace, and edits the label on Enter', () => {
    const plotted = element('amp')

    assert.deepEqual(elementKeyAction(press('Delete'), plotted, STAGE, true), { type: 'delete' })
    assert.deepEqual(elementKeyAction(press('Backspace'), plotted, STAGE, true), {
      type: 'delete'
    })
    assert.deepEqual(elementKeyAction(press('Enter'), plotted, STAGE, true), {
      type: 'edit-label'
    })
  })

  it('leaves Ctrl and Meta to the browser, whatever the key', () => {
    const plotted = element('amp')

    for (const key of ['ArrowLeft', 'Delete', 'Backspace', 'Enter']) {
      assert.equal(elementKeyAction(press(key, { ctrlKey: true }), plotted, STAGE, true), null)
      assert.equal(elementKeyAction(press(key, { metaKey: true }), plotted, STAGE, true), null)
    }
  })

  it('does nothing on any other key', () => {
    assert.equal(elementKeyAction(press('a'), element('amp'), STAGE, true), null)
    assert.equal(elementKeyAction(press('Escape'), element('amp'), STAGE, true), null)
  })
})

/** Each element's place, by id, as the assertions read it. */
function placesOf(elements, fields = ['x', 'y']) {
  return Object.fromEntries(
    elements.map((entry) => [
      entry.id,
      Object.fromEntries(fields.map((field) => [field, entry[field]]))
    ])
  )
}

describe('a selection moved together (#1536)', () => {
  it('carries the rest of the selection, each keeping its place in the shape', () => {
    const elements = [element('a', { x: 0.4, y: 0.4 }), element('b', { x: 0.5, y: 0.45 })]
    const drag = startMoveDrag(elements[0], { x: 0.4, y: 0.4 }, 1, [elements[1]])

    moveDraggedElement(drag, elements, { x: 0.45, y: 0.5 }, STAGE, false)

    assert.deepEqual(placesOf(elements), { a: { x: 0.45, y: 0.5 }, b: { x: 0.55, y: 0.55 } })
  })

  it('stops where the first centre reaches an edge, instead of clamping each and breaking the shape', () => {
    const elements = [element('a', { x: 0.4, y: 0.4 }), element('b', { x: 0.5, y: 0.45 })]
    const drag = startMoveDrag(elements[0], { x: 0.4, y: 0.4 }, 1, [elements[1]])

    // b reaches the right edge first, a reaches the front edge first.
    moveDraggedElement(drag, elements, { x: 0.95, y: 0.98 }, STAGE, false)

    assert.deepEqual(placesOf(elements), { a: { x: 0.9, y: 0.95 }, b: { x: 1, y: 1 } })
  })

  it('lands the grabbed element on the grid and keeps the others where they stand around it', () => {
    const elements = [element('a', { x: 0.4, y: 0.4 }), element('b', { x: 0.503, y: 0.411 })]
    const drag = startMoveDrag(elements[0], { x: 0.4, y: 0.4 }, 1, [elements[1]])

    moveDraggedElement(drag, elements, { x: 0.61, y: 0.613 }, STAGE, true)

    assert.deepEqual(placesOf(elements), { a: { x: 0.6125, y: 0.62 }, b: { x: 0.7155, y: 0.631 } })
  })

  it('moves nothing and ends the drag once one of the selection is locked or gone', () => {
    const elements = [element('a', { x: 0.4, y: 0.4 }), element('b', { x: 0.5, y: 0.45 })]
    const drag = startMoveDrag(elements[0], { x: 0.4, y: 0.4 }, 1, [elements[1]])

    const locked = reseed([elements[0], { ...elements[1], locked: true }])
    assert.equal(moveDraggedElement(drag, locked, { x: 0.6, y: 0.6 }, STAGE, false), null)
    assert.deepEqual(placesOf(locked), { a: { x: 0.4, y: 0.4 }, b: { x: 0.5, y: 0.45 } })

    assert.equal(
      moveDraggedElement(drag, reseed([elements[0]]), { x: 0.6, y: 0.6 }, STAGE, false),
      null
    )
  })
})

describe('shiftedTogether', () => {
  it('shifts every element as the anchor goes to its target', () => {
    const moving = [
      { id: 'a', x: 0.2, y: 0.3 },
      { id: 'b', x: 0.3, y: 0.5 }
    ]

    assert.deepEqual(shiftedTogether(moving[0], { x: 0.25, y: 0.2 }, moving), [
      { id: 'a', x: 0.25, y: 0.2 },
      { id: 'b', x: 0.35, y: 0.4 }
    ])
  })

  it('cuts the shift short on each axis at the first centre to reach an edge', () => {
    const moving = [
      { id: 'a', x: 0.2, y: 0.3 },
      { id: 'b', x: 0.05, y: 0.9 }
    ]

    assert.deepEqual(shiftedTogether(moving[0], { x: 0, y: 0.6 }, moving), [
      { id: 'a', x: 0.15, y: 0.4 },
      { id: 'b', x: 0, y: 1 }
    ])
  })
})

describe('applyPlacements', () => {
  it('writes each placement onto the element of its id, and skips an id no longer there', () => {
    const elements = [element('a'), element('b')]

    applyPlacements(elements, [
      { id: 'b', x: 0.1, rotation: 90 },
      { id: 'gone', x: 0.9 }
    ])

    assert.deepEqual(placesOf(elements, ['x', 'rotation']), {
      a: { x: 0.5, rotation: 0 },
      b: { x: 0.1, rotation: 90 }
    })
  })
})

describe('turnedTogether', () => {
  // 8 m by 5 m: a is 1 m left of the pivot at (4, 2.5), b 1 m right of it.
  const pair = [
    { id: 'a', x: 0.375, y: 0.5, rotation: 0 },
    { id: 'b', x: 0.625, y: 0.5, rotation: 350 }
  ]
  const PIVOT = { x: 4, y: 2.5 }

  it('turns the centres about the pivot clockwise, and each rotation by as much', () => {
    assert.deepEqual(turnedTogether(pair, PIVOT, 90, STAGE), [
      { id: 'a', x: 0.5, y: 0.3, rotation: 90 },
      { id: 'b', x: 0.5, y: 0.7, rotation: 80 }
    ])
  })

  it('is null when a centre would leave the stage', () => {
    const wide = [
      { id: 'a', x: 0.05, y: 0.5 },
      { id: 'b', x: 0.95, y: 0.5 }
    ]

    assert.equal(turnedTogether(wide, PIVOT, 90, STAGE), null)
    assert.deepEqual(turnedTogether(wide, PIVOT, 180, STAGE), [
      { id: 'a', x: 0.95, y: 0.5, rotation: 180 },
      { id: 'b', x: 0.05, y: 0.5, rotation: 180 }
    ])
  })
})

describe('a selection turned by the grip (#1536)', () => {
  // The pivot drawn at (100, 100) on screen, the grip grabbed to its right.
  const CENTRE = { x: 100, y: 100 }

  it('turns the selection about the box centre in the steps of one element', () => {
    const elements = [element('a', { x: 0.375 }), element('b', { x: 0.625, rotation: 10 })]
    const drag = startTurnDrag(elements, CENTRE, { x: 200, y: 100 }, 1, { x: 4, y: 2.5 })

    turnDraggedSelection(drag, elements, { x: 100, y: 200 }, true, STAGE)
    assert.deepEqual(placesOf(elements, ['x', 'y', 'rotation']), {
      a: { x: 0.5, y: 0.3, rotation: 90 },
      b: { x: 0.5, y: 0.7, rotation: 100 }
    })

    // 31 degrees down from the grab: 30 on the steps, 31 off them.
    const point = {
      x: 100 + 100 * Math.cos((31 * Math.PI) / 180),
      y: 100 + 100 * Math.sin((31 * Math.PI) / 180)
    }
    turnDraggedSelection(drag, elements, point, true, STAGE)
    assert.equal(elements[0].rotation, 30)
    turnDraggedSelection(drag, elements, point, false, STAGE)
    assert.equal(elements[0].rotation, 31)
  })

  it('keeps the last angle that fit once the next one would take a centre off the stage', () => {
    const elements = [element('a', { x: 0.05 }), element('b', { x: 0.95 })]
    const drag = startTurnDrag(elements, CENTRE, { x: 200, y: 100 }, 1, { x: 4, y: 2.5 })

    turnDraggedSelection(drag, elements, { x: 200, y: 105 }, true, STAGE)
    assert.equal(elements[0].rotation, 0)
    const turned = turnDraggedSelection(drag, elements, { x: 100, y: 200 }, true, STAGE)

    assert.equal(turned, elements[0])
    assert.deepEqual(placesOf(elements, ['x', 'y', 'rotation']), {
      a: { x: 0.05, y: 0.5, rotation: 0 },
      b: { x: 0.95, y: 0.5, rotation: 0 }
    })
  })

  it('ends once one of the selection is locked or gone', () => {
    const elements = [element('a', { x: 0.375 }), element('b', { x: 0.625 })]
    const drag = startTurnDrag(elements, CENTRE, { x: 200, y: 100 }, 1, { x: 4, y: 2.5 })

    const locked = reseed([elements[0], { ...elements[1], locked: true }])
    assert.equal(turnDraggedSelection(drag, locked, { x: 100, y: 200 }, true, STAGE), null)
    assert.equal(locked[0].rotation, 0)
  })
})

describe('duplicatePlacements of several elements', () => {
  it('puts the copies 50 cm right and toward the audience, keeping their shape', () => {
    const sources = [
      { id: 'a', x: 0.5, y: 0.5 },
      { id: 'b', x: 0.9, y: 0.4 }
    ]

    assert.deepEqual(duplicatePlacements(sources, STAGE, false), [
      { id: 'a', x: 0.5625, y: 0.6 },
      { id: 'b', x: 0.9625, y: 0.5 }
    ])
  })

  it('goes the other way on an axis where one copy would leave the stage', () => {
    const sources = [
      { id: 'a', x: 0.5, y: 0.5 },
      { id: 'b', x: 0.96, y: 0.95 }
    ]

    assert.deepEqual(duplicatePlacements(sources, STAGE, false), [
      { id: 'a', x: 0.4375, y: 0.4 },
      { id: 'b', x: 0.8975, y: 0.85 }
    ])
  })

  it('lands the first copy on the grid when it snaps, the others around it', () => {
    const sources = [
      { id: 'a', x: 0.503, y: 0.5 },
      { id: 'b', x: 0.603, y: 0.5 }
    ]

    assert.deepEqual(duplicatePlacements(sources, STAGE, true), [
      { id: 'a', x: 0.5625, y: 0.6 },
      { id: 'b', x: 0.6625, y: 0.6 }
    ])
  })
})

describe('anyLocked', () => {
  it('holds a selection still as soon as one element is locked', () => {
    assert.equal(anyLocked([element('a'), element('b')]), false)
    assert.equal(anyLocked([element('a'), element('b', { locked: true })]), true)
  })
})

describe('selectionKeyAction', () => {
  const press = (key, values = {}) => ({
    key,
    altKey: false,
    shiftKey: false,
    ctrlKey: false,
    metaKey: false,
    ...values
  })
  const pair = () => [element('a', { x: 0.4, y: 0.4 }), element('b', { x: 0.503, y: 0.411 })]

  it('moves the selection as one, the first element on the grid and the others around it', () => {
    assert.deepEqual(selectionKeyAction(press('ArrowRight'), pair(), STAGE, true), {
      type: 'moved',
      placements: [
        { id: 'a', x: 0.4125, y: 0.4 },
        { id: 'b', x: 0.5155, y: 0.411 }
      ]
    })
  })

  it('moves nothing while one of them is locked, the key still taken', () => {
    const [a, b] = pair()

    assert.deepEqual(
      selectionKeyAction(press('ArrowLeft'), [a, { ...b, locked: true }], STAGE, true),
      {
        type: 'moved',
        placements: []
      }
    )
  })

  it('removes them all, and edits the label of the first', () => {
    assert.deepEqual(selectionKeyAction(press('Delete'), pair(), STAGE, true), {
      type: 'delete',
      ids: ['a', 'b']
    })
    assert.deepEqual(selectionKeyAction(press('Enter'), pair(), STAGE, true), {
      type: 'edit-label',
      id: 'a'
    })
  })

  it('does nothing without a selection or on any other key', () => {
    assert.equal(selectionKeyAction(press('ArrowLeft'), [], STAGE, true), null)
    assert.equal(selectionKeyAction(press('a'), pair(), STAGE, true), null)
  })
})
