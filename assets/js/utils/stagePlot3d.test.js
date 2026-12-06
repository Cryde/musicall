import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { DECK_HEIGHT } from '../stagePlot/constants.js'
import {
  cameraPose,
  floorHit,
  fromPlanMetres,
  modelKey,
  scenePoint,
  stageFractions,
  standingHeights,
  toPlanAxes,
  visibleLabels,
  yaw
} from './stagePlot3d.js'
import {
  moveDraggedElement,
  rotateDraggedElement,
  startMoveDrag,
  startRotateDrag
} from './stagePlotDrag.js'

const FOV = 40
const PHONE = 390 / 420
const DESKTOP = 900 / 512

function subtract(a, b) {
  return { x: a.x - b.x, y: a.y - b.y, z: a.z - b.z }
}

function dot(a, b) {
  return a.x * b.x + a.y * b.y + a.z * b.z
}

function cross(a, b) {
  return { x: a.y * b.z - a.z * b.y, y: a.z * b.x - a.x * b.z, z: a.x * b.y - a.y * b.x }
}

function normalise(v) {
  const length = Math.hypot(v.x, v.y, v.z)
  return { x: v.x / length, y: v.y / length, z: v.z / length }
}

/** Whether a point is in front of a camera looking from the pose at its target, within its lens. */
function inView(pose, aspect, point) {
  const forward = normalise(subtract(pose.target, pose.position))
  const right = normalise(cross(forward, { x: 0, y: 1, z: 0 }))
  const up = cross(right, forward)
  const seen = subtract(point, pose.position)
  const ahead = dot(seen, forward)
  const halfHeight = Math.tan((FOV / 2) * (Math.PI / 180))

  return (
    ahead > 0 &&
    Math.abs(dot(seen, right) / ahead) <= halfHeight * aspect &&
    Math.abs(dot(seen, up) / ahead) <= halfHeight
  )
}

function deckCorners({ width, depth }) {
  return [-1, 1].flatMap((sx) =>
    [-1, 1].map((sz) => ({ x: (sx * width) / 2, y: DECK_HEIGHT, z: (sz * depth) / 2 }))
  )
}

describe('cameraPose', () => {
  for (const stage of [
    { width: 4, depth: 3 },
    { width: 8, depth: 5.7 },
    { width: 20, depth: 8 }
  ]) {
    for (const [device, aspect] of [
      ['a phone', PHONE],
      ['a desktop', DESKTOP]
    ]) {
      it(`frames the whole deck of a ${stage.width} m stage in 3D on ${device}`, () => {
        const pose = cameraPose('3d', stage, { fov: FOV, aspect })

        for (const corner of deckCorners(stage)) assert.ok(inView(pose, aspect, corner))
      })

      it(`frames the whole deck of a ${stage.width} m stage from the audience on ${device}`, () => {
        const pose = cameraPose('front', stage, { fov: FOV, aspect })

        for (const corner of deckCorners(stage)) assert.ok(inView(pose, aspect, corner))
      })
    }
  }

  it('looks down on the stage from above the audience in 3D', () => {
    const pose = cameraPose('3d', { width: 8, depth: 5.7 }, { fov: FOV, aspect: DESKTOP })

    assert.ok(pose.position.y > 5)
    assert.ok(pose.position.z > 5.7 / 2)
  })

  it('stands at eye level in the audience, facing the middle of the stage, in Public', () => {
    const pose = cameraPose('front', { width: 8, depth: 5.7 }, { fov: FOV, aspect: DESKTOP })

    assert.equal(pose.position.y, 1.75)
    assert.equal(pose.position.x, 0)
    assert.ok(pose.position.z > 5.7 / 2)
    assert.equal(pose.target.x, 0)
    assert.equal(pose.target.z, 0)
  })

  it('backs further off on a narrow screen', () => {
    const stage = { width: 12, depth: 8 }
    const narrow = cameraPose('front', stage, { fov: FOV, aspect: 0.5 })
    const wide = cameraPose('front', stage, { fov: FOV, aspect: 2 })

    assert.ok(narrow.position.z > wide.position.z)
  })
})

describe('floorHit', () => {
  it('finds where a ray going down meets the floor at a height', () => {
    const hit = floorHit(
      { origin: { x: 1, y: 10, z: 2 }, direction: { x: 0.5, y: -1, z: -0.25 } },
      DECK_HEIGHT
    )

    assert.ok(Math.abs(hit.x - (1 + 0.5 * 9.4)) < 1e-9)
    assert.ok(Math.abs(hit.z - (2 - 0.25 * 9.4)) < 1e-9)
  })

  it('finds nothing along a ray level with the floor, or pointing away from it', () => {
    assert.equal(
      floorHit({ origin: { x: 0, y: 2, z: 0 }, direction: { x: 1, y: 0, z: 0 } }, DECK_HEIGHT),
      null
    )
    assert.equal(
      floorHit({ origin: { x: 0, y: 2, z: 0 }, direction: { x: 0, y: 1, z: 0 } }, DECK_HEIGHT),
      null
    )
  })
})

describe('the deck and the document', () => {
  const stage = { width: 8, depth: 5 }

  it('puts the middle of the stage at the origin, the back left corner at minus half its size', () => {
    assert.deepEqual(scenePoint({ x: 0.5, y: 0.5 }, stage), { x: 0, z: 0 })
    assert.deepEqual(scenePoint({ x: 0, y: 0 }, stage), { x: -4, z: -2.5 })
    assert.deepEqual(scenePoint({ x: 1, y: 1 }, stage), { x: 4, z: 2.5 })
  })

  it('reads a point on the deck back as the fractions it was placed at', () => {
    const element = { x: 0.325, y: 0.8 }

    const back = stageFractions(scenePoint(element, stage), stage)

    assert.ok(Math.abs(back.x - element.x) < 1e-12)
    assert.ok(Math.abs(back.y - element.y) < 1e-12)
  })

  it('moves the Plan metres to the middle of the deck', () => {
    assert.deepEqual(fromPlanMetres({ x: 0, y: 5 }, stage), { x: -4, z: 2.5 })
    assert.deepEqual(toPlanAxes({ x: 1.5, z: -2 }), { x: 1.5, y: -2 })
  })

  it('drags on the floor with the Plan’s rules: snapped to the grid, free with Alt', () => {
    const plot = [{ id: 'amp', x: 0.5, y: 0.5, rotation: 0 }]
    const grabbed = { x: 0.1, z: 0 }
    const drag = startMoveDrag(plot[0], stageFractions(grabbed, stage), 1)

    moveDraggedElement(drag, plot, stageFractions({ x: 1.313, z: 0.71 }, stage), false)
    assert.deepEqual([plot[0].x, plot[0].y], [0.65, 0.65])

    moveDraggedElement(drag, plot, stageFractions({ x: 1.313, z: 0.71 }, stage), true)
    assert.deepEqual([plot[0].x, plot[0].y], [0.652, 0.642])
  })

  it('turns an element clockwise seen from above, as the Plan does', () => {
    const plot = [{ id: 'amp', x: 0.5, y: 0.5, rotation: 0 }]
    const centre = toPlanAxes({ x: 0, z: 0 })
    const drag = startRotateDrag(plot[0], centre, toPlanAxes({ x: 1, z: 0 }), 1)

    // A quarter turn of the pointer toward the audience.
    rotateDraggedElement(drag, plot, toPlanAxes({ x: 0, z: 1 }), true)

    assert.equal(plot[0].rotation, 90)
    // Turned by three.js, the element's right now points toward the audience: +z.
    assert.ok(Math.abs(Math.cos(yaw(90))) < 1e-12)
    assert.ok(Math.abs(-Math.sin(yaw(90)) - 1) < 1e-12)
  })

  it('snaps a rotation to 15 degrees, and frees it with Alt', () => {
    const plot = [{ id: 'amp', x: 0.5, y: 0.5, rotation: 0 }]
    const drag = startRotateDrag(plot[0], { x: 0, y: 0 }, { x: 1, y: 0 }, 1)
    const pointer = { x: Math.cos(0.33), y: Math.sin(0.33) }

    rotateDraggedElement(drag, plot, pointer, true)
    assert.equal(plot[0].rotation, 15)

    rotateDraggedElement(drag, plot, pointer, false)
    assert.equal(plot[0].rotation, 19)
  })
})

describe('modelKey', () => {
  it('shares one model between every element of a slug, whatever its colour', () => {
    assert.equal(
      modelKey({ slug: 'guitar_amp', colour: '#dc2626', size: null }, false),
      modelKey({ slug: 'guitar_amp', colour: null, size: null }, false)
    )
  })

  it('builds a model per colour for a model that takes one', () => {
    assert.notEqual(
      modelKey({ slug: 'par_can', colour: '#dc2626', size: null }, true),
      modelKey({ slug: 'par_can', colour: '#16a34a', size: null }, true)
    )
  })

  it('builds a model per size for an element the plot sizes', () => {
    assert.notEqual(
      modelKey({ slug: 'riser', colour: null, size: { width: 2, depth: 2 } }, false),
      modelKey({ slug: 'riser', colour: null, size: { width: 3, depth: 2 } }, false)
    )
  })
})

describe('standingHeights', () => {
  function riser(id, values = {}) {
    return {
      id,
      centre: { x: 4, y: 1.5 },
      size: { width: 2, depth: 2 },
      rotation: 0,
      isFloor: true,
      height: 0.4,
      ...values
    }
  }

  function kit(id, centre) {
    return { id, centre, size: { width: 2, depth: 1.8 }, rotation: 0, isFloor: false, height: 1.2 }
  }

  it('stands an element whose centre is on a riser on top of it', () => {
    const heights = standingHeights([riser('riser'), kit('kit', { x: 4.5, y: 2 })])

    assert.equal(heights.kit, 0.4)
    assert.equal(heights.riser, 0)
  })

  it('leaves an element beside a riser on the deck, however much of it overhangs', () => {
    const heights = standingHeights([riser('riser'), kit('kit', { x: 5.2, y: 1.5 })])

    assert.equal(heights.kit, 0)
  })

  it('reads a riser at the size and the turn it is drawn with', () => {
    const turned = riser('riser', { size: { width: 4, depth: 1 }, rotation: 90 })

    assert.equal(standingHeights([turned, kit('kit', { x: 4, y: 3.2 })]).kit, 0.4)
    assert.equal(standingHeights([turned, kit('kit', { x: 5.8, y: 1.5 })]).kit, 0)
  })

  it('lays a rug on a riser, and what stands on the rug on both', () => {
    const rug = riser('rug', { height: 0.012, size: { width: 1.9, depth: 1.8 } })

    const heights = standingHeights([rug, riser('riser'), kit('kit', { x: 4, y: 1.5 })])

    assert.equal(heights.rug, 0.4)
    assert.equal(heights.riser, 0)
    assert.ok(Math.abs(heights.kit - 0.412) < 1e-12)
  })

  it('never stacks a riser on a riser it overlaps', () => {
    const heights = standingHeights([riser('a'), riser('b', { centre: { x: 4.5, y: 1.5 } })])

    assert.deepEqual(heights, { a: 0, b: 0 })
  })
})

describe('visibleLabels', () => {
  function label(id, x, rank, pinned = false) {
    return { id, x, y: 100, width: 60, height: 16, rank, pinned }
  }

  it('shows every label that covers no other', () => {
    assert.deepEqual(visibleLabels([label('a', 0, 1), label('b', 100, 1)], 3), new Set(['a', 'b']))
  })

  it('hides the lower ranked of two labels that would overlap', () => {
    assert.deepEqual(
      visibleLabels([label('small', 0, 0.2), label('kit', 40, 1.3)], 3),
      new Set(['kit'])
    )
  })

  it('keeps a pinned label, the selected element’s, whatever it covers', () => {
    const shown = visibleLabels([label('kit', 0, 1.3), label('selected', 40, 0.2, true)], 3)

    assert.deepEqual(shown, new Set(['kit', 'selected']))
  })
})
