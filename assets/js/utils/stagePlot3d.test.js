import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { DECK_HEIGHT } from '../stagePlot/constants.js'
import {
  CAMERA_KEYS,
  cameraPose,
  floorHit,
  fromPlanMetres,
  keySelection,
  modelKey,
  POINTER_PULSE_MS,
  pointerPulse,
  radiusAround,
  scenePoint,
  selectionRingRadius,
  stageFractions,
  standingHeights,
  toPlanAxes,
  visibleLabels,
  withoutShortcutKeys,
  yaw
} from './stagePlot3d.js'
import {
  elementKeyAction,
  moveDraggedElement,
  startMoveDrag,
  startTurnDrag,
  turnDraggedSelection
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

  it('drags on the floor with the Plan’s rules: on the 10 cm grid when it snaps, free when not', () => {
    const plot = [{ id: 'amp', x: 0.5, y: 0.5, rotation: 0 }]
    const documentStage = { width: 8, aspect_ratio: 1.6 }
    const grabbed = { x: 0.1, z: 0 }
    const drag = startMoveDrag(plot[0], stageFractions(grabbed, stage), 1)
    const pointer = stageFractions({ x: 1.313, z: 0.71 }, stage)

    // 1.213 m right of the centre line and 1.79 m from the front: 1.2 m and 1.8 m.
    moveDraggedElement(drag, plot, pointer, documentStage, true)
    assert.deepEqual([plot[0].x, plot[0].y], [0.65, 0.64])

    // Kept to 4 decimals.
    moveDraggedElement(drag, plot, pointer, documentStage, false)
    assert.deepEqual([plot[0].x, plot[0].y], [0.6516, 0.642])
  })

  // The amp's own centre, in the Plan's metres: one element turns about it.
  const plotStage = { width: 8, aspect_ratio: 1.6 }
  const ampCentre = { x: 4, y: 2.5 }

  it('turns an element clockwise seen from above, as the Plan does', () => {
    const plot = [{ id: 'amp', x: 0.5, y: 0.5, rotation: 0 }]
    const centre = toPlanAxes({ x: 0, z: 0 })
    const drag = startTurnDrag(plot, centre, toPlanAxes({ x: 1, z: 0 }), 1, ampCentre)

    // A quarter turn of the pointer toward the audience.
    turnDraggedSelection(drag, plot, toPlanAxes({ x: 0, z: 1 }), true, plotStage)

    assert.deepEqual(plot[0], { id: 'amp', x: 0.5, y: 0.5, rotation: 90 })
    // Turned by three.js, the element's right now points toward the audience: +z.
    assert.ok(Math.abs(Math.cos(yaw(90))) < 1e-12)
    assert.ok(Math.abs(-Math.sin(yaw(90)) - 1) < 1e-12)
  })

  it('snaps a rotation to 15 degrees, and frees it with Alt', () => {
    const plot = [{ id: 'amp', x: 0.5, y: 0.5, rotation: 0 }]
    const drag = startTurnDrag(plot, { x: 0, y: 0 }, { x: 1, y: 0 }, 1, ampCentre)
    const pointer = { x: Math.cos(0.33), y: Math.sin(0.33) }

    turnDraggedSelection(drag, plot, pointer, true, plotStage)
    assert.equal(plot[0].rotation, 15)

    turnDraggedSelection(drag, plot, pointer, false, plotStage)
    assert.equal(plot[0].rotation, 19)
  })
})

describe('modelKey', () => {
  it('builds a riser per height, one at 40 cm keeping the key it had (#1540)', () => {
    const riser = (props) =>
      modelKey({ slug: 'riser', colour: null, size: { width: 2, depth: 2 }, props }, false)

    assert.equal(riser(undefined), 'riser||2x2')
    assert.equal(riser({ height: 60 }), 'riser||2x2|height=60')
    assert.notEqual(riser({ height: 60 }), riser({ height: 80 }))
  })

  it('builds a guitar per finish, its « Couleur sur le plan » no part of it (#1540)', () => {
    const guitar = (colour, props) =>
      modelKey({ slug: 'electric_guitar', colour, size: null, props }, false)

    assert.equal(guitar('#dc2626', { finish: 'white' }), guitar(null, { finish: 'white' }))
    assert.notEqual(guitar(null, { finish: 'white' }), guitar(null, { finish: 'black' }))
  })

  it('builds a light by its beam colour, whatever its « Couleur sur le plan » (#1540)', () => {
    const light = (colour, props) => modelKey({ slug: 'par_can', colour, size: null, props }, true)

    assert.equal(
      light('#16a34a', { beam_colour: 'blue' }),
      light('#dc2626', { beam_colour: 'blue' })
    )
    assert.notEqual(light('#16a34a', { beam_colour: 'blue' }), light('#16a34a', {}))
    // Without one, it is still built per colour on the plan, as before.
    assert.equal(light('#16a34a', undefined), 'par_can|#16a34a|')
  })

  it('builds a sofa by its finish, whatever its « Couleur sur le plan » (#1540)', () => {
    const sofa = (colour, props) => modelKey({ slug: 'sofa', colour, size: null, props }, true)

    assert.equal(sofa('#16a34a', { finish: 'grey' }), sofa('#dc2626', { finish: 'grey' }))
    assert.notEqual(sofa('#16a34a', {}), sofa('#dc2626', {}))
  })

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

  it('builds a model per variant', () => {
    assert.equal(
      modelKey({ slug: 'kick_drum', variant: 'double_pedal', colour: null, size: null }, false),
      'kick_drum.double_pedal||'
    )
    assert.equal(modelKey({ slug: 'kick_drum', colour: null, size: null }, false), 'kick_drum||')
  })

  it('builds a backdrop per width, the only side the plot sizes', () => {
    assert.equal(
      modelKey({ slug: 'backdrop', colour: '#dc2626', size: { width: 6 } }, true),
      'backdrop|#dc2626|6x'
    )
  })

  it('builds a model per set of properties (#1537)', () => {
    const snare = (props) =>
      modelKey({ slug: 'snare_drum', colour: null, size: null, props }, false)

    assert.equal(snare({ depth: 6.5, finish: 'black' }), 'snare_drum|||depth=6.5,finish=black')
    assert.notEqual(snare({ depth: 6.5 }), snare({ depth: 7 }))
    assert.notEqual(snare({ finish: 'black' }), snare({ finish: 'white' }))
  })

  it('keeps the key of an element without properties, read back as a list or not', () => {
    for (const props of [undefined, null, {}, []]) {
      assert.equal(
        modelKey({ slug: 'kick_drum', colour: null, size: null, props }, false),
        'kick_drum||'
      )
    }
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
    return {
      id,
      centre,
      size: { width: 2, depth: 1.8 },
      rotation: 0,
      isFloor: false,
      height: 1.2,
      top: null
    }
  }

  /** A folding table, 1.2 by 0.6 m, whose top carries at 0.75 m. */
  function table(id, values = {}) {
    return {
      id,
      centre: { x: 4, y: 1.5 },
      size: { width: 1.2, depth: 0.6 },
      rotation: 0,
      isFloor: false,
      height: 0.75,
      top: 0.75,
      ...values
    }
  }

  function laptop(id, centre) {
    return {
      id,
      centre,
      size: { width: 0.32, depth: 0.28 },
      rotation: 0,
      isFloor: false,
      height: 0.25,
      top: null
    }
  }

  const near = (actual, expected) => Math.abs(actual - expected) < 1e-12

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

  it('stands a laptop on a rack on a riser, whatever order they were placed in', () => {
    const rack = table('rack', { size: { width: 0.56, depth: 0.52 }, top: 0.71 })

    const heights = standingHeights([laptop('laptop', { x: 4.05, y: 1.45 }), rack, riser('riser')])

    assert.equal(heights.riser, 0)
    assert.equal(heights.rack, 0.4)
    assert.ok(near(heights.laptop, 1.11), `${heights.laptop}`)
  })

  it('stands a laptop on a table, at its top', () => {
    const heights = standingHeights([table('table'), laptop('laptop', { x: 4.5, y: 1.6 })])

    assert.equal(heights.laptop, 0.75)
    assert.equal(heights.table, 0)
  })

  it('leaves an element bigger than the table under it on the floor', () => {
    const heights = standingHeights([table('table'), kit('kit', { x: 4, y: 1.5 })])

    assert.equal(heights.kit, 0)
  })

  it('leaves an element whose centre is off the table on the floor, however much of it overhangs', () => {
    const heights = standingHeights([table('table'), laptop('laptop', { x: 4.7, y: 1.5 })])

    assert.equal(heights.laptop, 0)
  })

  it('reads a table at the turn it is drawn with', () => {
    const turned = table('table', { rotation: 90 })

    assert.equal(standingHeights([turned, laptop('laptop', { x: 4, y: 2.05 })]).laptop, 0.75)
    assert.equal(standingHeights([turned, laptop('laptop', { x: 4.5, y: 1.5 })]).laptop, 0)
  })

  it('never stands two alike on each other', () => {
    const heights = standingHeights([table('a'), table('b', { centre: { x: 4.3, y: 1.5 } })])

    assert.deepEqual(heights, { a: 0, b: 0 })
  })

  it('still lifts onto a riser an element bigger than the riser, and a table with what it carries', () => {
    const heights = standingHeights([
      riser('riser', { size: { width: 1.5, depth: 1.5 } }),
      kit('kit', { x: 4, y: 1.5 }),
      table('table', { centre: { x: 4.2, y: 1.2 } }),
      laptop('laptop', { x: 4.2, y: 1.2 })
    ])

    assert.equal(heights.kit, 0.4)
    assert.equal(heights.table, 0.4)
    assert.ok(near(heights.laptop, 1.15), `${heights.laptop}`)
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

/**
 * The 3D view's label said to select an element and move it with the arrows, yet only a pointer could
 * select one, and the camera took no key at all (#1495).
 */
describe('keySelection', () => {
  const ids = ['kit', 'bass', 'mic']

  function press(key, modifiers = {}) {
    return { key, shiftKey: false, altKey: false, ctrlKey: false, metaKey: false, ...modifiers }
  }

  it('selects the first element when none is selected, then the next one, round the list', () => {
    assert.equal(keySelection(press(' '), ids, null), 'kit')
    assert.equal(keySelection(press(' '), ids, 'kit'), 'bass')
    assert.equal(keySelection(press(' '), ids, 'mic'), 'kit')
  })

  it('goes back with Shift, from the last element when none is selected', () => {
    assert.equal(keySelection(press(' ', { shiftKey: true }), ids, null), 'mic')
    assert.equal(keySelection(press(' ', { shiftKey: true }), ids, 'bass'), 'kit')
    assert.equal(keySelection(press(' ', { shiftKey: true }), ids, 'kit'), 'mic')
  })

  it('starts over when the selected element is not drawn', () => {
    assert.equal(keySelection(press(' '), ids, 'gone'), 'kit')
  })

  it('selects nothing on an empty plot, or on another key', () => {
    assert.equal(keySelection(press(' '), [], null), null)
    assert.equal(keySelection(press('Tab'), ids, 'kit'), null)
    assert.equal(keySelection(press('ArrowRight'), ids, 'kit'), null)
  })

  it('leaves Space with Ctrl, Meta or Alt to the browser', () => {
    for (const modifier of ['ctrlKey', 'metaKey', 'altKey'])
      assert.equal(keySelection(press(' ', { [modifier]: true }), ids, 'kit'), null, modifier)
  })
})

describe('CAMERA_KEYS', () => {
  const codes = Object.values(CAMERA_KEYS)

  it('names the four directions OrbitControls reads', () => {
    assert.deepEqual(Object.keys(CAMERA_KEYS).sort(), ['BOTTOM', 'LEFT', 'RIGHT', 'UP'])
    assert.equal(new Set(codes).size, 4)
  })

  it('takes neither an arrow nor Tab', () => {
    for (const code of codes) assert.ok(!code.startsWith('Arrow') && code !== 'Tab', code)
  })

  it('neither moves the selected element nor selects one, with or without Shift', () => {
    for (const code of codes) {
      for (const shiftKey of [false, true]) {
        const letter = code.replace('Key', '')
        const event = {
          key: shiftKey ? letter : letter.toLowerCase(),
          code,
          shiftKey,
          altKey: false,
          ctrlKey: false,
          metaKey: false
        }

        assert.equal(elementKeyAction(event, { x: 0.5, y: 0.5 }, { width: 8 }, true), null, code)
        assert.equal(keySelection(event, ['kit'], null), null, code)
      }
    }
  })
})

describe('withoutShortcutKeys', () => {
  function keydown(code, modifiers = {}) {
    return Object.assign(new Event('keydown'), {
      code,
      ctrlKey: false,
      metaKey: false,
      ...modifiers
    })
  }

  it('passes on the camera keys, Shift included', () => {
    const container = new EventTarget()
    const heard = []
    withoutShortcutKeys(container).addEventListener('keydown', (event) => heard.push(event.code))

    container.dispatchEvent(keydown('KeyL'))
    container.dispatchEvent(keydown('KeyJ', { shiftKey: true }))

    assert.deepEqual(heard, ['KeyL', 'KeyJ'])
  })

  it('leaves Ctrl and Meta to the browser, and to every other listener', () => {
    const container = new EventTarget()
    const camera = []
    const others = []
    withoutShortcutKeys(container).addEventListener('keydown', (event) => camera.push(event.code))
    container.addEventListener('keydown', (event) => others.push(event.code))

    container.dispatchEvent(keydown('KeyL', { ctrlKey: true }))
    container.dispatchEvent(keydown('KeyK', { metaKey: true }))

    assert.deepEqual(camera, [])
    assert.deepEqual(others, ['KeyL', 'KeyK'])
  })

  it('stops passing keys on once the listener is removed', () => {
    const container = new EventTarget()
    const keys = withoutShortcutKeys(container)
    const heard = []
    const listener = (event) => heard.push(event.code)
    keys.addEventListener('keydown', listener)

    keys.removeEventListener('keydown', listener)
    container.dispatchEvent(keydown('KeyL'))

    assert.deepEqual(heard, [])
  })
})

describe('selectionRingRadius', () => {
  it('rings an element just outside its own radius', () => {
    assert.equal(selectionRingRadius(0.6), 0.8)
  })

  it('keeps clear of a small element', () => {
    assert.equal(selectionRingRadius(0.1), 0.42)
  })
})

describe('pointerPulse', () => {
  it('leaves just outside the selection ring, at full strength', () => {
    for (const elementRadius of [0.1, 0.6, 2]) {
      const { radius, opacity } = pointerPulse(0, elementRadius)
      assert.ok(radius > selectionRingRadius(elementRadius) + 0.02, `radius ${elementRadius}`)
      assert.equal(opacity, 0.95)
    }
  })

  it('grows outward and fades through a beat', () => {
    const start = pointerPulse(0, 0.6)
    const middle = pointerPulse(POINTER_PULSE_MS / 2, 0.6)
    const end = pointerPulse(POINTER_PULSE_MS - 1, 0.6)

    assert.ok(start.radius < middle.radius && middle.radius < end.radius)
    assert.ok(start.opacity > middle.opacity && middle.opacity > end.opacity)
    assert.ok(end.opacity < 0.01)
  })

  it('starts again at every beat', () => {
    assert.deepEqual(pointerPulse(3 * POINTER_PULSE_MS + 200, 0.6), pointerPulse(200, 0.6))
  })
})

describe('radiusAround', () => {
  it('circles one element about its centre as its own ring would', () => {
    assert.equal(radiusAround({ x: 1, z: -2 }, [{ x: 1, z: -2, radius: 0.5 }]), 0.5)
  })

  it('reaches the furthest edge of several from the centre given (#1536)', () => {
    const items = [
      { x: -2, z: 0, radius: 1 },
      { x: 2, z: 0, radius: 0.5 },
      { x: 0, z: 1, radius: 0.5 }
    ]

    assert.equal(radiusAround({ x: 0, z: 0.5 }, items), Math.hypot(2, 0.5) + 1)
  })
})
