import {
  ALIGNMENT_TOLERANCE_METRES,
  COARSE_NUDGE_METRES,
  DUPLICATE_OFFSET_METRES,
  FINE_NUDGE_METRES,
  GRID_STEP_METRES,
  gridOrigin,
  NUDGE_METRES,
  rotationFromPointer,
  rotationGrabOffset,
  toFraction
} from '../constants/stagePlot.js'
import {
  clamp,
  cosSin,
  fromMetres,
  sizeWithin,
  stageDepthOf,
  stageWidthOf,
  toMetres
} from './stagePlotScale.js'

/**
 * The three stage plot pointer gestures, held as plain data keyed by element id.
 *
 * The canvas used to keep the element object itself for the length of a drag. That object is only
 * the current one until the editor reseeds: seeding rebuilds the list from the stored document and
 * replaces every entry, so a reseed landing mid gesture left the handlers writing to an orphan
 * while the keyed v-for had already bound the DOM node to the fresh object. The element visibly
 * stopped following the pointer, and everything the rest of the gesture did went nowhere. The
 * alignment guides went with it: the scan skips the dragged element by identity, and an orphan
 * matches none of the entries, so it lined itself up against its own replacement.
 *
 * Resolving the element by id on every event costs one scan of at most MAX_ELEMENTS entries, the
 * order the guide scan already runs at, and what it finds is always the object on screen. Ids are
 * unique and non empty across a plot, which TechRiderStagePlotValidator enforces on the way in, so
 * the scan resolves to exactly one element, or to nothing at all when it has been removed under the
 * gesture. That is the caller's cue to end the gesture, not a reason to throw.
 *
 * The arithmetic lives here rather than in the component because a pointer gesture needs a browser
 * and the numbers behind it do not. See stagePlotDrag.test.js.
 *
 * Every helper that places takes the stage as the document stores it, `{ width, aspect_ratio }`: the
 * grid is in metres while positions are fractions of the stage.
 */

/** Float noise, so an edge that falls on a grid line keeps it: 2.3 / 0.1 is 22.999999999999996. */
const GRID_EPSILON = 1e-9

/**
 * Whether a drag, a drop or a turn lands on the grid: the « Magnétisme » switch, flipped for as long
 * as Alt is held. On a tablet, which has no Alt, the switch is how to place freely.
 */
export function snapsWith(magnetism, altKey) {
  return magnetism !== Boolean(altKey)
}

/** The whole steps from 0 nearest `metres`, never past `maxSteps` either way. */
function stepsWithin(metres, minSteps, maxSteps) {
  return clamp(Math.round(metres / GRID_STEP_METRES), minSteps, maxSteps)
}

/**
 * The grid point nearest `point`: across from the centre line, in depth from the front edge, and
 * never off the stage, so a stage whose edge falls between two lines keeps the last line inside it.
 *
 * @param {{x: number, y: number}} point In fractions of the stage, unclamped.
 * @param {{width?: number, aspect_ratio?: number}} stage
 */
export function snapPoint(point, stage) {
  const origin = gridOrigin({ width: stageWidthOf(stage), depth: stageDepthOf(stage) })
  const metres = toMetres(point, stage)
  const stepsAcross = Math.floor(origin.x / GRID_STEP_METRES + GRID_EPSILON)
  const stepsInDepth = Math.floor(origin.y / GRID_STEP_METRES + GRID_EPSILON)
  const across = stepsWithin(metres.x - origin.x, -stepsAcross, stepsAcross)
  const fromFront = stepsWithin(origin.y - metres.y, 0, stepsInDepth)
  const snapped = fromMetres(
    { x: origin.x + across * GRID_STEP_METRES, y: origin.y - fromFront * GRID_STEP_METRES },
    stage
  )

  return { x: toFraction(snapped.x), y: toFraction(snapped.y) }
}

/**
 * Where a drag or a drop puts an element: on the grid when it snaps, otherwise where it was let go,
 * to the stored precision. Inside the stage either way.
 */
export function placePoint(point, stage, snap) {
  return snap ? snapPoint(point, stage) : { x: toFraction(point.x), y: toFraction(point.y) }
}

/** `point` moved by `metres` on each axis, in fractions of the stage and unclamped. */
function offsetBy(point, metres, stage) {
  const shift = fromMetres(metres, stage)

  return { x: point.x + shift.x, y: point.y + shift.y }
}

/** ALIGNMENT_TOLERANCE_METRES as a fraction of the stage on each axis, for findAlignmentGuides(). */
export function alignmentTolerance(stage) {
  return fromMetres({ x: ALIGNMENT_TOLERANCE_METRES, y: ALIGNMENT_TOLERANCE_METRES }, stage)
}

/**
 * Where « Dupliquer » puts a copy of `source`: DUPLICATE_OFFSET_METRES to the right and toward the
 * audience, and the other way on an axis where that would leave the stage, so a copy never covers
 * its source. On the grid when it snaps; the offset is five steps, so snapping cannot undo it.
 */
export function duplicatePlacement(source, stage, snap) {
  const moved = offsetBy(source, { x: DUPLICATE_OFFSET_METRES, y: DUPLICATE_OFFSET_METRES }, stage)
  const back = offsetBy(source, { x: -DUPLICATE_OFFSET_METRES, y: -DUPLICATE_OFFSET_METRES }, stage)

  return placePoint(
    { x: moved.x <= 1 ? moved.x : back.x, y: moved.y <= 1 ? moved.y : back.y },
    stage,
    snap
  )
}

/** Whether an element stays where it is: a locked one is moved, turned or resized by nothing. */
export function isLocked(element) {
  return element?.locked === true
}

/**
 * @param {{id: string, x: number, y: number}} element
 * @param {{x: number, y: number}} start Where the pointer went down, in stage fractions.
 * @param {number} pointerId
 */
export function startMoveDrag(element, start, pointerId) {
  return {
    elementId: element.id,
    pointerId,
    // Taken once, so grabbing an icon by its edge does not centre it under the pointer.
    offsetX: element.x - start.x,
    offsetY: element.y - start.y
  }
}

/**
 * The screen direction of an element's width or depth, turned with it: CSS rotate() turns clockwise with
 * y growing down, so the width runs along (cos, sin) and the depth along (-sin, cos).
 */
function resizeDirection(axis, rotation) {
  const { cos, sin } = cosSin(rotation)

  return axis === 'width' ? { x: cos, y: sin } : { x: -sin, y: cos }
}

function alongDirection(drag, point) {
  return (point.x - drag.centre.x) * drag.direction.x + (point.y - drag.centre.y) * drag.direction.y
}

/**
 * The pivot is measured once at pointerdown, as for rotate: a reseed that moves the element leaves the
 * rest of that one gesture around its old place. Cosmetic, and the next gesture measures again.
 *
 * @param {{id: string, rotation?: number, width?: number, depth?: number}} element A resizable element.
 * @param {'width'|'depth'} axis The side the grabbed grip sizes.
 * @param {{min: number, max: number}} range What that side may measure, in metres.
 * @param {{x: number, y: number}} centre The element's centre in client pixels.
 * @param {{x: number, y: number}} point Where the grip was grabbed, in client pixels.
 * @param {number} pixelsPerMetre How big the stage is drawn.
 * @param {number} pointerId
 */
export function startResizeDrag(element, axis, range, centre, point, pixelsPerMetre, pointerId) {
  const drag = {
    elementId: element.id,
    pointerId,
    axis,
    range,
    centre,
    pixelsPerMetre,
    direction: resizeDirection(axis, element.rotation)
  }

  // Recorded once, so grabbing the grip off its middle does not jump the edge to the pointer.
  return {
    ...drag,
    grabOffset: ((element[axis] ?? 0) * pixelsPerMetre) / 2 - alongDirection(drag, point)
  }
}

/**
 * Both edges move, so the element keeps its place. Stepped and clamped like the inspector's fields,
 * so a drag cannot produce a size the server would refuse.
 *
 * @returns The element resized, or null when the gesture has nothing left to act on.
 */
export function resizeDraggedElement(drag, elements, point) {
  const element = draggedElement(drag, elements)
  if (!element) return null

  const halfSize = alongDirection(drag, point) + drag.grabOffset
  element[drag.axis] = sizeWithin((2 * halfSize) / drag.pixelsPerMetre, drag.range)

  return element
}

/**
 * @param {{id: string, rotation?: number}} element
 * @param {{x: number, y: number}} centre The element's centre in client pixels.
 * @param {{x: number, y: number}} point Where the grip was grabbed, in client pixels.
 * @param {number} pointerId
 */
export function startRotateDrag(element, centre, point, pointerId) {
  return {
    elementId: element.id,
    pointerId,
    centre,
    // Recorded once and added back on every move, so grabbing the grip anywhere leaves the icon
    // where it was instead of swinging it round to meet the pointer.
    grabOffset: rotationGrabOffset(centre, point, element.rotation ?? 0)
  }
}

/**
 * The element a gesture is acting on as the list stands now, or null once it is gone or locked, a
 * reseed included: either way the gesture is over.
 */
export function draggedElement(drag, elements) {
  return elements.find((element) => element.id === drag.elementId && !isLocked(element)) ?? null
}

/**
 * Moves the grabbed element to where the pointer is, offset included, on the grid when `snap` says so.
 *
 * @returns The element moved, so the caller can line the guides up against it, or null when the
 *   gesture has nothing left to act on.
 */
export function moveDraggedElement(drag, elements, position, stage, snap) {
  const element = draggedElement(drag, elements)
  if (!element) return null

  Object.assign(
    element,
    placePoint({ x: position.x + drag.offsetX, y: position.y + drag.offsetY }, stage, snap)
  )

  return element
}

/**
 * Turns the grabbed element to the pointer's bearing around its own centre.
 *
 * @returns The element turned, or null when the gesture has nothing left to act on.
 */
export function rotateDraggedElement(drag, elements, point, snapRotation) {
  const element = draggedElement(drag, elements)
  if (!element) return null

  element.rotation = rotationFromPointer(drag.centre, point, drag.grabOffset, snapRotation)

  return element
}

/** The picker's drop, placed by the same rule as a move. */
export function dropPlacement(slug, position, stage, snap) {
  return { slug, ...placePoint(position, stage, snap) }
}

const NUDGES = {
  ArrowLeft: [-1, 0],
  ArrowRight: [1, 0],
  ArrowUp: [0, -1],
  ArrowDown: [0, 1]
}

/**
 * What a key does to the selected element, the same in the Plan and the 3D views. Alt + arrow is a
 * fine step that never snaps, whatever « Magnétisme » says: on the keyboard Alt cannot flip the
 * switch, or there would be no way off the grid. Ctrl and Meta are left to the browser's shortcuts.
 *
 * @param {{key: string, altKey: boolean, shiftKey: boolean, ctrlKey: boolean, metaKey: boolean}} event
 * @param {{x: number, y: number, locked?: boolean}} element
 * @param {{width?: number, aspect_ratio?: number}} stage
 * @param {boolean} magnetism
 * @returns {{type: 'delete'}|{type: 'edit-label'}|{type: 'moved', position: {x: number, y: number}}|null}
 */
export function elementKeyAction(
  { key, altKey, shiftKey, ctrlKey, metaKey },
  element,
  stage,
  magnetism
) {
  if (ctrlKey || metaKey) return null
  if (key === 'Delete' || key === 'Backspace') return { type: 'delete' }
  if (key === 'Enter') return { type: 'edit-label' }

  const direction = NUDGES[key]
  if (!direction) return null
  // Taken all the same, so the page does not scroll under a locked element.
  if (isLocked(element)) return { type: 'moved', position: { x: element.x, y: element.y } }

  const metres = altKey ? FINE_NUDGE_METRES : shiftKey ? COARSE_NUDGE_METRES : NUDGE_METRES
  const target = offsetBy(element, { x: direction[0] * metres, y: direction[1] * metres }, stage)

  return { type: 'moved', position: placePoint(target, stage, magnetism && !altKey) }
}
