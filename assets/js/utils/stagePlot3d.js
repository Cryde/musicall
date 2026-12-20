import { DECK_HEIGHT } from '../stagePlot/constants.js'
import { hasProps, modelColour, modelValues } from '../stagePlot/properties.js'
import { modelName } from '../stagePlot/variants.js'
import { boxesOverlap } from './stagePlotLabels.js'
import { carriersOf, covers, largestFirst } from './stagePlotStacking.js'

/**
 * The pure maths of the stage plot's « 3D » and « Public » views (#1465). The scene is in metres, y up,
 * its origin the middle of the deck, x toward the stage's right as the audience sees it and z toward
 * the audience: a point (x, z) of the floor is a point (x, y) of the Plan, moved to the middle.
 */

/** Where the audience's eyes are, standing on the floor in front of the deck. */
const EYE_LEVEL = 1.75
const PUBLIC_MIN_DISTANCE = 7

/** « 3D » starts above the audience, a little to its left. */
const ORBIT_POLAR_DEGREES = 57
const ORBIT_AZIMUTH_DEGREES = -28

/** A viewport narrower than this is framed as this, so a portrait phone does not back off forever. */
const MIN_FRAMED_ASPECT = 0.3

function radians(degrees) {
  return (degrees * Math.PI) / 180
}

/**
 * Where a view's camera stands and what it looks at: « 3D » above the audience, « Public » at eye
 * level in it. Each backs off until the stage fits across the viewport, the narrow side on a phone.
 *
 * @param {'3d'|'front'} view
 * @param {{width: number, depth: number}} stage In metres.
 * @param {{fov: number, aspect: number}} lens The vertical field of view in degrees, and width over height.
 */
export function cameraPose(view, stage, { fov, aspect }) {
  const { width, depth } = stage
  const across = Math.tan(radians(fov / 2)) * Math.max(MIN_FRAMED_ASPECT, aspect)

  if (view === 'front') {
    return {
      position: {
        x: 0,
        y: EYE_LEVEL,
        z: depth / 2 + Math.max(PUBLIC_MIN_DISTANCE, (width / 2 + 1) / across)
      },
      target: { x: 0, y: DECK_HEIGHT + 0.8, z: 0 }
    }
  }

  const target = { x: 0, y: DECK_HEIGHT, z: 0.3 }
  const radius = Math.max(
    Math.max(width, depth) * 1.12 + 3.5,
    (Math.hypot(width, depth) / 2 + 0.8) / across
  )
  const polar = radians(ORBIT_POLAR_DEGREES)
  const azimuth = radians(ORBIT_AZIMUTH_DEGREES)

  return {
    position: {
      x: target.x + radius * Math.sin(polar) * Math.sin(azimuth),
      y: target.y + radius * Math.cos(polar),
      z: target.z + radius * Math.sin(polar) * Math.cos(azimuth)
    },
    target
  }
}

/** Where a ray meets the level floor at `height`, or null when it runs along it or away from it. */
export function floorHit({ origin, direction }, height) {
  if (Math.abs(direction.y) < 1e-9) return null

  const distance = (height - origin.y) / direction.y
  if (distance < 0) return null

  return { x: origin.x + direction.x * distance, z: origin.z + direction.z * distance }
}

/** An element's centre on the deck. */
export function scenePoint(element, stage) {
  return { x: (element.x - 0.5) * stage.width, z: (element.y - 0.5) * stage.depth }
}

/** A point on the deck as fractions of the stage, unclamped: placePoint() clamps and snaps them. */
export function stageFractions(point, stage) {
  return { x: point.x / stage.width + 0.5, y: point.z / stage.depth + 0.5 }
}

/** A point of the Plan's maths, in metres from the stage's back left corner, on the deck. */
export function fromPlanMetres(point, stage) {
  return { x: point.x - stage.width / 2, z: point.y - stage.depth / 2 }
}

/** A point on the deck in the Plan's axes, where y grows toward the audience as z does. */
export function toPlanAxes(point) {
  return { x: point.x, y: point.z }
}

/**
 * A stored rotation as three.js turns an object about y. The Plan turns clockwise seen from above,
 * as CSS does, which three.js counts as negative.
 */
export function yaw(rotation) {
  return -radians(rotation ?? 0)
}

/**
 * What a built model is shared by: its slug and variant, its colour as modelColour() resolves it when
 * the model takes one (a light, the musician), the sides the plot sizes (a riser's two, a backdrop's
 * width), and its properties (#1537), sorted as they are written. An element without any keeps the
 * key it had before.
 *
 * @param {{slug: string, variant?: string|null, colour: string|null, size: {width?: number, depth?: number}|null, props?: object}} item
 * @param {boolean} takesColour
 */
export function modelKey({ slug, variant = null, colour, size, props }, takesColour) {
  const sides = size ? `${size.width ?? ''}x${size.depth ?? ''}` : ''
  const drawnColour = takesColour
    ? (modelColour(colour, modelValues(slug, variant, props)) ?? '')
    : ''
  const key = [modelName(slug, variant), drawnColour, sides].join('|')
  if (!hasProps(props)) return key

  return `${key}|${Object.entries(props)
    .map(([name, value]) => `${name}=${value}`)
    .join(',')}`
}

/**
 * How high each element stands above the deck: on the highest floor element under its centre or top
 * that carries it (carriersOf), so a laptop stands on a rack on a riser. A floor element only climbs
 * onto a taller one; `height` is its own. In the Plan's axes.
 *
 * @param {Array<import('./stagePlotStacking.js').StackedItem & {height: number}>} items
 * @returns {Record<string, number>}
 */
export function standingHeights(items) {
  const floors = items.filter((item) => item.isFloor)
  const heights = {}
  for (const floor of floors) {
    heights[floor.id] = Math.max(
      0,
      ...floors
        .filter((under) => under.height > floor.height && covers(under, floor.centre))
        .map((under) => under.height)
    )
  }
  for (const item of largestFirst(items)) {
    if (item.isFloor) continue

    heights[item.id] = Math.max(
      0,
      ...floors
        .filter((floor) => covers(floor, item.centre))
        .map((floor) => heights[floor.id] + floor.height),
      ...carriersOf(item, items).map((carrier) => heights[carrier.id] + carrier.top)
    )
  }

  return heights
}

/**
 * Which labels show, so that none covers another: the highest ranked place theirs first, and one
 * that would overlap a placed label is hidden until the camera comes closer. A pinned label shows
 * anyway. Boxes are in screen pixels, centred on (x, y), kept `gap` apart.
 *
 * @param {Array<{id: string, x: number, y: number, width: number, height: number, rank: number, pinned?: boolean}>} labels
 * @returns {Set<string>}
 */
export function visibleLabels(labels, gap) {
  const placed = []
  const shown = new Set()

  for (const label of [...labels].sort((a, b) => b.rank - a.rank)) {
    const box = {
      left: label.x - label.width / 2 - gap,
      right: label.x + label.width / 2 + gap,
      top: label.y - label.height / 2 - gap,
      bottom: label.y + label.height / 2 + gap
    }
    if (!label.pinned && placed.some((other) => boxesOverlap(box, other))) continue

    placed.push(box)
    shown.add(label.id)
  }

  return shown
}

/**
 * The keys OrbitControls moves the camera with, by `event.code`: I, J, K and L pan the view, Shift
 * with them orbits it. The arrows move the selected element and Tab leaves the view, and these four
 * sit in the same place on a QWERTY, an AZERTY and a QWERTZ keyboard.
 */
export const CAMERA_KEYS = { LEFT: 'KeyJ', UP: 'KeyI', RIGHT: 'KeyL', BOTTOM: 'KeyK' }

/**
 * `target` as OrbitControls.listenToKeyEvents() is handed it, never passing on a key held with Ctrl or
 * Meta: OrbitControls orbits on those and cancels them, which would take Ctrl+L or Cmd+K from the
 * browser while the view has focus. The keys still reach every other listener on `target`.
 *
 * @param {{addEventListener: Function, removeEventListener: Function}} target
 */
export function withoutShortcutKeys(target) {
  const filtered = new Map()

  return {
    addEventListener(type, listener) {
      const passOn = (event) => {
        if (!event.ctrlKey && !event.metaKey) listener(event)
      }
      filtered.set(listener, passOn)
      target.addEventListener(type, passOn)
    },
    removeEventListener(type, listener) {
      target.removeEventListener(type, filtered.get(listener))
      filtered.delete(listener)
    }
  }
}

/**
 * The element Space selects in the 3D views, the pointer's click from the keyboard: the one after
 * the selected element, Shift the one before, round the list. Null when the key selects nothing.
 *
 * @param {{key: string, shiftKey: boolean, altKey: boolean, ctrlKey: boolean, metaKey: boolean}} event
 * @param {string[]} ids The elements the view draws, in the plot's order.
 * @param {string|null} selectedId
 * @returns {string|null}
 */
export function keySelection({ key, shiftKey, altKey, ctrlKey, metaKey }, ids, selectedId) {
  if (key !== ' ' || altKey || ctrlKey || metaKey || ids.length === 0) return null

  const step = shiftKey ? -1 : 1
  const current = ids.indexOf(selectedId)
  // Nothing selected yet: Space starts at the first element, Shift + Space at the last.
  const from = current === -1 ? (shiftKey ? 0 : -1) : current

  return ids[(from + step + ids.length) % ids.length]
}

/**
 * How far from `centre` a ring reaches to circle every item `{ x, z, radius }`, on the deck in metres
 * (#1536): centred on the selection's centre, it circles the point the selection turns about.
 */
export function radiusAround(centre, items) {
  return Math.max(
    ...items.map((item) => Math.hypot(item.x - centre.x, item.z - centre.z) + item.radius)
  )
}

/** The selection ring round an element of `elementRadius` metres, kept clear of a small one. */
export function selectionRingRadius(elementRadius) {
  return Math.max(elementRadius + 0.2, 0.42)
}

/** One beat of the ring round an element a row points at, in milliseconds. */
export const POINTER_PULSE_MS = 1100

/** Between the selection ring and the pointer's, so both show on a selected element. */
const POINTER_RING_GAP = 0.05

/**
 * The ring round the element a row points at (#1485), `now` milliseconds into its pulse: it leaves
 * just outside the selection ring, grows outward and fades, then starts again.
 *
 * @param {number} now
 * @param {number} elementRadius the element's own, in metres
 * @returns {{ radius: number, opacity: number }}
 */
export function pointerPulse(now, elementRadius) {
  const beat = (now % POINTER_PULSE_MS) / POINTER_PULSE_MS

  return {
    radius: (selectionRingRadius(elementRadius) + POINTER_RING_GAP) * (1 + 0.18 * beat),
    opacity: 0.95 * (1 - beat) ** 1.5
  }
}
