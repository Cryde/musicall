import {
  ALIGNMENT_TOLERANCE_METRES,
  COARSE_NUDGE_METRES,
  DUPLICATE_OFFSET_METRES,
  FINE_NUDGE_METRES,
  GRID_STEP_METRES,
  gridOrigin,
  NUDGE_METRES,
  nextQuarterTurn,
  normaliseRotation,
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
 *
 * A move or a turn carries the whole selection, one element being a selection of one (#1536): the
 * shape holds, and the gesture stops where a centre would leave the stage rather than clamping each.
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
export function offsetBy(point, metres, stage) {
  const shift = fromMetres(metres, stage)

  return { x: point.x + shift.x, y: point.y + shift.y }
}

/** ALIGNMENT_TOLERANCE_METRES as a fraction of the stage on each axis, for findAlignmentGuides(). */
export function alignmentTolerance(stage) {
  return fromMetres({ x: ALIGNMENT_TOLERANCE_METRES, y: ALIGNMENT_TOLERANCE_METRES }, stage)
}

/**
 * Where each element of `moving` goes when `anchor`, one of them, goes to `target`: the same shift
 * for all, cut short where the first centre would leave the stage, so the shape holds.
 *
 * @param {{x: number, y: number}} anchor
 * @param {{x: number, y: number}} target
 * @param {Array<{id: string, x: number, y: number}>} moving
 * @returns {Array<{id: string, x: number, y: number}>}
 */
export function shiftedTogether(anchor, target, moving) {
  let dx = target.x - anchor.x
  let dy = target.y - anchor.y
  // Each element allows a range around 0, so clamping in turn lands in all of them at once.
  for (const { x, y } of moving) {
    dx = clamp(dx, -x, 1 - x)
    dy = clamp(dy, -y, 1 - y)
  }

  return moving.map(({ id, x, y }) => ({ id, x: toFraction(x + dx), y: toFraction(y + dy) }))
}

/** Writes each placement `{ id, ...fields }` onto the element of that id. */
export function applyPlacements(elements, placements) {
  for (const { id, ...placement } of placements) {
    const element = elements.find((candidate) => candidate.id === id)
    if (element) Object.assign(element, placement)
  }
}

/** Float noise, so a centre turned onto an edge still counts as on the stage. */
const EDGE_EPSILON = 1e-9

function isOnStage({ x, y }) {
  return [x, y].every((value) => value >= -EDGE_EPSILON && value <= 1 + EDGE_EPSILON)
}

/**
 * `starts` turned by `degrees` about `pivot`, clockwise on screen as CSS turns, each element's own
 * rotation turning by as much. Null when a centre would leave the stage: the turn stops there.
 *
 * @param {Array<{id: string, x: number, y: number, rotation?: number}>} starts
 * @param {{x: number, y: number}} pivot In metres from the stage's back left corner.
 * @param {number} degrees
 * @param {{width?: number, aspect_ratio?: number}} stage
 * @returns {Array<{id: string, x: number, y: number, rotation: number}>|null}
 */
export function turnedTogether(starts, pivot, degrees, stage) {
  const { cos, sin } = cosSin(degrees)
  const placements = []
  for (const start of starts) {
    const at = toMetres(start, stage)
    const dx = at.x - pivot.x
    const dy = at.y - pivot.y
    const turned = fromMetres(
      { x: pivot.x + dx * cos - dy * sin, y: pivot.y + dx * sin + dy * cos },
      stage
    )
    if (!isOnStage(turned)) return null

    placements.push({
      id: start.id,
      x: toFraction(turned.x),
      y: toFraction(turned.y),
      rotation: normaliseRotation((start.rotation ?? 0) + degrees)
    })
  }

  return placements
}

/** Where each element of a selection stands, the record a turn starts from. */
export function turnStarts(selection) {
  return selection.map(({ id, x, y, rotation }) => ({ id, x, y, rotation: rotation ?? 0 }))
}

/**
 * The one turn rule: the first element of `starts` turned to `rotation`, every other by as much, all
 * about `pivot`. Null when a centre would leave the stage.
 */
export function turnedToAngle(starts, pivot, rotation, stage) {
  return turnedTogether(starts, pivot, normaliseRotation(rotation - starts[0].rotation), stage)
}

/** The quarter turn button: the first element on to its next quarter turn, the others by as much. */
export function quarterTurned(selection, pivot, stage) {
  const starts = turnStarts(selection)

  return turnedToAngle(starts, pivot, nextQuarterTurn(starts[0].rotation), stage)
}

/**
 * Where « Dupliquer » puts a copy of each of `sources`: DUPLICATE_OFFSET_METRES to the right and
 * toward the audience, and the other way on an axis where that would take one off the stage, so a
 * copy never covers its source. The first lands on the grid when it snaps, the others keep their
 * place around it; the offset is five steps, so snapping cannot undo it.
 *
 * @param {Array<{id: string, x: number, y: number}>} sources
 * @returns {Array<{id: string, x: number, y: number}>} The copies' places, by their source's id.
 */
export function duplicatePlacements(sources, stage, snap) {
  const offset = fromMetres({ x: DUPLICATE_OFFSET_METRES, y: DUPLICATE_OFFSET_METRES }, stage)
  const direction = (axis) =>
    Math.max(...sources.map((source) => source[axis])) + offset[axis] <= 1 ? 1 : -1
  const [anchor] = sources
  const target = placePoint(
    { x: anchor.x + direction('x') * offset.x, y: anchor.y + direction('y') * offset.y },
    stage,
    snap
  )

  return shiftedTogether(anchor, target, sources)
}

/** Whether an element stays where it is: a locked one is moved, turned or resized by nothing. */
export function isLocked(element) {
  return element?.locked === true
}

/** A selection, or a group, holding a locked element neither moves nor turns. */
export function anyLocked(elements) {
  return elements.some(isLocked)
}

/**
 * @param {{id: string, x: number, y: number}} element The element grabbed.
 * @param {{x: number, y: number}} start Where the pointer went down, in stage fractions.
 * @param {number} pointerId
 * @param {Array<{id: string, x: number, y: number}>} [others] The rest of the selection, carried along.
 */
export function startMoveDrag(element, start, pointerId, others = []) {
  return {
    elementId: element.id,
    pointerId,
    // Taken once, so grabbing an icon by its edge does not centre it under the pointer.
    offsetX: element.x - start.x,
    offsetY: element.y - start.y,
    // Where each element stood when grabbed, the grabbed one first: every move shifts these.
    starts: [element, ...others].map(({ id, x, y }) => ({ id, x, y }))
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
 * The element a gesture is acting on as the list stands now, or null once it is gone or locked, a
 * reseed included: either way the gesture is over.
 */
function draggedElement(drag, elements) {
  return elements.find((element) => element.id === drag.elementId && !isLocked(element)) ?? null
}

/** Every element a gesture carries as the list stands now, or null once one is gone or locked. */
export function carriedElements(drag, elements) {
  const carried = drag.starts.map(
    ({ id }) => elements.find((element) => element.id === id && !isLocked(element)) ?? null
  )

  return carried.includes(null) ? null : carried
}

/**
 * Moves the grabbed element to where the pointer is, offset included, on the grid when `snap` says so,
 * and the rest of the selection with it.
 *
 * @returns The element moved, so the caller can line the guides up against it, or null when the
 *   gesture has nothing left to act on.
 */
export function moveDraggedElement(drag, elements, position, stage, snap) {
  const carried = carriedElements(drag, elements)
  if (!carried) return null

  const target = placePoint(
    { x: position.x + drag.offsetX, y: position.y + drag.offsetY },
    stage,
    snap
  )
  applyPlacements(carried, shiftedTogether(drag.starts[0], target, drag.starts))

  return carried[0]
}

/**
 * A turn by the grip about `pivot`, in metres, the selection's centre. `centre` is the same point
 * where the pointer is read: client pixels on the Plan, the deck in 3D.
 */
export function startTurnDrag(selection, centre, point, pointerId, pivot) {
  return {
    elementId: selection[0].id,
    pointerId,
    centre,
    pivot,
    // Recorded once, so grabbing the grip anywhere leaves the first element where it was.
    grabOffset: rotationGrabOffset(centre, point, selection[0].rotation ?? 0),
    starts: turnStarts(selection)
  }
}

/**
 * The pointer's bearing gives the first element its angle, on the 15° steps when it snaps. An angle
 * that would take a centre off the stage is not taken: the selection stays at the last one that fit.
 *
 * @returns The first element, or null when the gesture has nothing left to act on.
 */
export function turnDraggedSelection(drag, elements, point, snap, stage) {
  const carried = carriedElements(drag, elements)
  if (!carried) return null

  const rotation = rotationFromPointer(drag.centre, point, drag.grabOffset, snap)
  const placements = turnedToAngle(drag.starts, drag.pivot, rotation, stage)
  if (placements) applyPlacements(carried, placements)

  return carried[0]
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

/**
 * What a key does to a selection, the same in both views: the first element leads as
 * elementKeyAction() moves it and the others keep their place around it.
 *
 * @returns {{type: 'moved', placements: object[]}|{type: 'delete', ids: string[]}|{type: 'edit-label', id: string}|null}
 */
export function selectionKeyAction(event, selection, stage, magnetism) {
  const [first] = selection
  const action = first ? elementKeyAction(event, first, stage, magnetism) : null
  if (!action) return null
  if (action.type === 'delete') return { type: 'delete', ids: selection.map(({ id }) => id) }
  if (action.type === 'edit-label') return { type: 'edit-label', id: first.id }

  // Taken all the same while one is locked, so the page does not scroll under it.
  return {
    type: 'moved',
    placements: anyLocked(selection) ? [] : shiftedTogether(first, action.position, selection)
  }
}
