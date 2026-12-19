import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import {
  draggedElement,
  dropPlacement,
  elementKeyAction,
  moveDraggedElement,
  placeFraction,
  resizeDraggedElement,
  rotateDraggedElement,
  startMoveDrag,
  startResizeDrag,
  startRotateDrag
} from './stagePlotDrag.js'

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

/** What seed() does to the list: the same document, rebuilt as brand new objects. */
function reseed(elements) {
  return elements.map((entry) => ({ ...entry }))
}

describe('draggedElement', () => {
  it('resolves the element a gesture was started on', () => {
    const elements = [element('a'), element('b')]
    const drag = startMoveDrag(elements[1], { x: 0.5, y: 0.5 }, 1)

    assert.equal(draggedElement(drag, elements), elements[1])
  })

  it('resolves the fresh object after a reseed, never the one the gesture started on', () => {
    const elements = [element('a'), element('b')]
    const grabbed = elements[0]
    const drag = startMoveDrag(grabbed, { x: 0.5, y: 0.5 }, 1)

    const reseeded = reseed(elements)

    assert.equal(draggedElement(drag, reseeded), reseeded[0])
    assert.notEqual(draggedElement(drag, reseeded), grabbed)
  })

  it('returns null when the element left the list, rather than throwing', () => {
    const drag = startMoveDrag(element('a'), { x: 0.5, y: 0.5 }, 1)

    assert.equal(draggedElement(drag, [element('b')]), null)
    assert.equal(draggedElement(drag, []), null)
  })
})

describe('startMoveDrag', () => {
  it('holds the id and not the element, so a reseed has nothing to orphan', () => {
    const drag = startMoveDrag(element('a', { x: 0.5, y: 0.75 }), { x: 0.25, y: 0.75 }, 7)

    assert.deepEqual(drag, { elementId: 'a', pointerId: 7, offsetX: 0.25, offsetY: 0 })
  })
})

describe('moveDraggedElement', () => {
  it('moves the element the user grabbed after a reseed has replaced it', () => {
    const elements = [element('a', { x: 0.4, y: 0.4 }), element('b', { x: 0.8, y: 0.8 })]
    const grabbed = elements[0]
    const drag = startMoveDrag(grabbed, { x: 0.4, y: 0.4 }, 1)

    // The save from a previous edit lands, the editor reseeds, and the drag is still running.
    const reseeded = reseed(elements)
    const moved = moveDraggedElement(drag, reseeded, { x: 0.6, y: 0.5 }, false)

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
    moveDraggedElement(drag, reseeded, { x: 0.55, y: 0.55 }, false)

    assert.equal(reseeded[0].x, 0.6)
    assert.equal(reseeded[0].y, 0.6)
  })

  it('leaves the moved element inside the list, so the guides can skip it by identity', () => {
    const elements = [element('a', { x: 0.4, y: 0.4 }), element('b')]
    const drag = startMoveDrag(elements[0], { x: 0.4, y: 0.4 }, 1)

    const reseeded = reseed(elements)
    const moved = moveDraggedElement(drag, reseeded, { x: 0.6, y: 0.5 }, false)

    assert.ok(reseeded.includes(moved))
  })

  it('snaps to the grid, and places freely when the pointer asks for it', () => {
    const elements = [element('a', { x: 0.4, y: 0.4 })]
    const drag = startMoveDrag(elements[0], { x: 0.4, y: 0.4 }, 1)

    moveDraggedElement(drag, elements, { x: 0.61, y: 0.61 }, false)
    assert.deepEqual({ x: elements[0].x, y: elements[0].y }, { x: 0.6, y: 0.6 })

    moveDraggedElement(drag, elements, { x: 0.61, y: 0.61 }, true)
    assert.deepEqual({ x: elements[0].x, y: elements[0].y }, { x: 0.61, y: 0.61 })
  })

  it('reports nothing to move once the element has been deleted mid drag', () => {
    const elements = [element('a', { x: 0.4, y: 0.4 }), element('b')]
    const drag = startMoveDrag(elements[0], { x: 0.4, y: 0.4 }, 1)

    // Deleted server side, so the reseed comes back without it.
    const reseeded = reseed([elements[1]])

    assert.equal(moveDraggedElement(drag, reseeded, { x: 0.6, y: 0.5 }, false), null)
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

  it('reports nothing to resize once the riser has been deleted mid drag', () => {
    const elements = [riser('a'), riser('b')]
    const drag = grab(elements[0], 'width', { x: 50, y: 0 })

    assert.equal(resizeDraggedElement(drag, reseed([elements[1]]), { x: 100, y: 0 }), null)
  })
})

describe('rotateDraggedElement', () => {
  const CENTRE = { x: 0, y: 0 }
  const GRABBED_AT = { x: 100, y: 0 }

  it('turns the element the user grabbed after a reseed has replaced it', () => {
    const elements = [element('a', { rotation: 0 }), element('b', { rotation: 0 })]
    const grabbed = elements[0]
    const drag = startRotateDrag(grabbed, CENTRE, GRABBED_AT, 1)

    const reseeded = reseed(elements)
    const turned = rotateDraggedElement(drag, reseeded, { x: 0, y: 100 }, true)

    assert.equal(turned, reseeded[0])
    assert.equal(reseeded[0].rotation, 90)
    assert.equal(grabbed.rotation, 0)
  })

  it('keeps the grab offset across a reseed, so the icon does not swing to meet the pointer', () => {
    const elements = [element('a', { rotation: 45 })]
    const drag = startRotateDrag(elements[0], CENTRE, GRABBED_AT, 1)

    const reseeded = reseed(elements)
    rotateDraggedElement(drag, reseeded, GRABBED_AT, true)

    assert.equal(reseeded[0].rotation, 45)
  })

  it('snaps to fifteen degrees, and takes whole degrees when the pointer asks for it', () => {
    const elements = [element('a', { rotation: 0 })]
    const drag = startRotateDrag(elements[0], CENTRE, GRABBED_AT, 1)
    const twentyDegrees = { x: Math.cos(Math.PI / 9), y: Math.sin(Math.PI / 9) }

    rotateDraggedElement(drag, elements, twentyDegrees, true)
    assert.equal(elements[0].rotation, 15)

    rotateDraggedElement(drag, elements, twentyDegrees, false)
    assert.equal(elements[0].rotation, 20)
  })

  it('reports nothing to turn once the element has been deleted mid drag', () => {
    const elements = [element('a'), element('b')]
    const drag = startRotateDrag(elements[0], CENTRE, GRABBED_AT, 1)

    assert.equal(rotateDraggedElement(drag, reseed([elements[1]]), { x: 0, y: 100 }, true), null)
  })
})

describe('placeFraction', () => {
  it('lands on the grid by default', () => {
    assert.equal(placeFraction(0.61, false), 0.6)
    assert.equal(placeFraction(0.64, false), 0.65)
  })

  it('places freely when Alt is held', () => {
    assert.equal(placeFraction(0.61, true), 0.61)
  })

  it('keeps a placement inside the stage either way', () => {
    assert.equal(placeFraction(1.4, false), 1)
    assert.equal(placeFraction(-0.3, true), 0)
  })
})

describe('dropPlacement', () => {
  it('places a dropped icon on the grid, or freely with Alt', () => {
    assert.deepEqual(dropPlacement('ampli', { x: 0.61, y: 0.64 }, false), {
      slug: 'ampli',
      x: 0.6,
      y: 0.65
    })
    assert.deepEqual(dropPlacement('ampli', { x: 0.61, y: 1.2 }, true), {
      slug: 'ampli',
      x: 0.61,
      y: 1
    })
  })
})

describe('elementKeyAction', () => {
  function press(key, modifiers = {}) {
    return { key, altKey: false, shiftKey: false, ctrlKey: false, metaKey: false, ...modifiers }
  }

  it('moves one grid step per arrow, back toward the top and the audience toward the bottom', () => {
    const plotted = element('amp', { x: 0.5, y: 0.5 })

    assert.deepEqual(elementKeyAction(press('ArrowRight'), plotted), {
      type: 'moved',
      position: { x: 0.525, y: 0.5 }
    })
    assert.deepEqual(elementKeyAction(press('ArrowUp'), plotted), {
      type: 'moved',
      position: { x: 0.5, y: 0.475 }
    })
  })

  it('steps coarse with Shift and fine, off the grid, with Alt', () => {
    const plotted = element('amp', { x: 0.5, y: 0.5 })

    assert.deepEqual(elementKeyAction(press('ArrowLeft', { shiftKey: true }), plotted).position, {
      x: 0.4,
      y: 0.5
    })
    assert.deepEqual(elementKeyAction(press('ArrowDown', { altKey: true }), plotted).position, {
      x: 0.5,
      y: 0.505
    })
  })

  it('snaps back onto the grid on a plain arrow after a fine step', () => {
    const plotted = element('amp', { x: 0.505, y: 0.5 })

    assert.equal(elementKeyAction(press('ArrowRight'), plotted).position.x, 0.525)
  })

  it('leaves the element itself to the caller', () => {
    const plotted = element('amp', { x: 0.5, y: 0.5 })

    elementKeyAction(press('ArrowRight'), plotted)

    assert.deepEqual([plotted.x, plotted.y], [0.5, 0.5])
  })

  it('deletes on Delete and on Backspace, and edits the label on Enter', () => {
    const plotted = element('amp')

    assert.deepEqual(elementKeyAction(press('Delete'), plotted), { type: 'delete' })
    assert.deepEqual(elementKeyAction(press('Backspace'), plotted), { type: 'delete' })
    assert.deepEqual(elementKeyAction(press('Enter'), plotted), { type: 'edit-label' })
  })

  it('leaves Ctrl and Meta to the browser, whatever the key', () => {
    const plotted = element('amp')

    for (const key of ['ArrowLeft', 'Delete', 'Backspace', 'Enter']) {
      assert.equal(elementKeyAction(press(key, { ctrlKey: true }), plotted), null)
      assert.equal(elementKeyAction(press(key, { metaKey: true }), plotted), null)
    }
  })

  it('does nothing on any other key', () => {
    assert.equal(elementKeyAction(press('a'), element('amp')), null)
    assert.equal(elementKeyAction(press('Escape'), element('amp')), null)
  })
})
