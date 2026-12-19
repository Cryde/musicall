import {
  COARSE_NUDGE_STEP,
  FINE_NUDGE_STEP,
  NUDGE_STEP,
  rotationFromPointer,
  rotationGrabOffset,
  snapFraction,
  toFraction
} from '../constants/stagePlot.js'
import { cosSin, sizeWithin } from './stagePlotScale.js'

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
 */

/**
 * Alt places freely; without it everything lands on the grid, because a plot where nothing lines up
 * looks careless on a printed page. Shared by the move drag and by the picker's drop, so the two
 * cannot drift apart on what Alt means.
 */
export function placeFraction(value, freePlacement) {
  return freePlacement ? toFraction(value) : snapFraction(value)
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
 * @returns The element resized, or null when it is no longer in the list.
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

/** The element a gesture is acting on as the list stands now, or null once it is gone. */
export function draggedElement(drag, elements) {
  return elements.find((element) => element.id === drag.elementId) ?? null
}

/**
 * Moves the grabbed element to where the pointer is, offset included.
 *
 * @returns The element moved, so the caller can line the guides up against it, or null when it is
 *   no longer in the list and the gesture has nothing left to act on.
 */
export function moveDraggedElement(drag, elements, position, freePlacement) {
  const element = draggedElement(drag, elements)
  if (!element) return null

  element.x = placeFraction(position.x + drag.offsetX, freePlacement)
  element.y = placeFraction(position.y + drag.offsetY, freePlacement)

  return element
}

/**
 * Turns the grabbed element to the pointer's bearing around its own centre.
 *
 * @returns The element turned, or null when it is no longer in the list.
 */
export function rotateDraggedElement(drag, elements, point, snapRotation) {
  const element = draggedElement(drag, elements)
  if (!element) return null

  element.rotation = rotationFromPointer(drag.centre, point, drag.grabOffset, snapRotation)

  return element
}

/** The picker's drop, placed by the same rule as a move. */
export function dropPlacement(slug, position, freePlacement) {
  return {
    slug,
    x: placeFraction(position.x, freePlacement),
    y: placeFraction(position.y, freePlacement)
  }
}

const NUDGES = {
  ArrowLeft: [-1, 0],
  ArrowRight: [1, 0],
  ArrowUp: [0, -1],
  ArrowDown: [0, 1]
}

/**
 * What a key does to the selected element, the same in the Plan and the 3D views: Delete or Backspace
 * removes it, Enter edits its label, an arrow moves it one grid step, Alt a fine one, Shift a coarse
 * one, as the pointer does. Ctrl and Meta are left to the browser, whose shortcuts they start.
 *
 * @param {{key: string, altKey: boolean, shiftKey: boolean, ctrlKey: boolean, metaKey: boolean}} event
 * @param {{x: number, y: number}} element
 * @returns {{type: 'delete'}|{type: 'edit-label'}|{type: 'moved', position: {x: number, y: number}}|null}
 */
export function elementKeyAction({ key, altKey, shiftKey, ctrlKey, metaKey }, element) {
  if (ctrlKey || metaKey) return null
  if (key === 'Delete' || key === 'Backspace') return { type: 'delete' }
  if (key === 'Enter') return { type: 'edit-label' }

  const direction = NUDGES[key]
  if (!direction) return null

  const step = altKey ? FINE_NUDGE_STEP : shiftKey ? COARSE_NUDGE_STEP : NUDGE_STEP
  // Re-snapped on the grid steps, so repeated presses cannot accumulate a fractional offset that
  // leaves the element permanently a hair off the line.
  const place = altKey ? toFraction : snapFraction

  return {
    type: 'moved',
    position: {
      x: place(element.x + direction[0] * step),
      y: place(element.y + direction[1] * step)
    }
  }
}
