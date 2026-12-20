import { METRE_FRACTION_DIGITS, toFraction } from '../constants/stagePlot.js'
import { modelOf } from '../stagePlot/variants.js'
import {
  footprintOf,
  fromMetres,
  rotated,
  rotatedHalfExtent,
  stageDepthOf,
  stageWidthOf,
  toMetres
} from './stagePlotScale.js'

/**
 * The selected element's dimension lines, for the Plan and the 3D views alike. Points are in metres
 * from the stage's back left corner; an element is `{ centre, size: {width, depth}, rotation }`.
 */

/** How long the tick across each end of a dimension line is, in metres. */
const MEASUREMENT_TICK_METRES = 0.09

/** A document element where it stands: its centre in metres, its footprint and its turn. */
export function onFloor(element, icon, stage) {
  return {
    centre: toMetres(element, stage),
    size: footprintOf(element, icon, stageWidthOf(stage)),
    rotation: element.rotation ?? 0
  }
}

/** Shorter than this, a dimension line would be a tick over its own label. */
const MIN_MEASURED_GAP = 0.05

/** Further than this, the nearest neighbour is not what anyone is spacing the element from. */
const MAX_NEIGHBOUR_GAP = 4

/** The four corners of a rotated footprint, turning clockwise as CSS rotate() does on screen. */
export function footprintCorners({ centre, size, rotation }) {
  const halfWidth = size.width / 2
  const halfDepth = size.depth / 2

  return [
    [-halfWidth, -halfDepth],
    [halfWidth, -halfDepth],
    [halfWidth, halfDepth],
    [-halfWidth, halfDepth]
  ].map(([x, y]) => {
    const corner = rotated({ x, y }, rotation)

    return { x: centre.x + corner.x, y: centre.y + corner.y }
  })
}

/** Separating axis test on two footprints. Touching counts as overlapping. */
export function footprintsOverlap(a, b) {
  for (const shape of [a, b]) {
    for (let i = 0; i < 2; i++) {
      const axis = { x: shape[i].y - shape[i + 1].y, y: shape[i + 1].x - shape[i].x }
      const project = (corners) => corners.map((corner) => corner.x * axis.x + corner.y * axis.y)
      const along = project(a)
      const other = project(b)
      if (Math.max(...along) < Math.min(...other) || Math.max(...other) < Math.min(...along)) {
        return false
      }
    }
  }

  return true
}

function closestOnSegment(point, a, b) {
  const dx = b.x - a.x
  const dy = b.y - a.y
  const length = dx * dx + dy * dy || 1
  const t = Math.min(1, Math.max(0, ((point.x - a.x) * dx + (point.y - a.y) * dy) / length))

  return { x: a.x + dx * t, y: a.y + dy * t }
}

/** The shortest gap between two footprints that do not overlap, as the two points it joins. */
export function gapBetween(a, b) {
  let best = null
  const consider = (from, to) => {
    const length = Math.hypot(to.x - from.x, to.y - from.y)
    if (!best || length < best.length) best = { from, to, length }
  }

  for (let i = 0; i < 4; i++) {
    for (const corner of b) consider(closestOnSegment(corner, a[i], a[(i + 1) % 4]), corner)
    for (const corner of a) consider(corner, closestOnSegment(corner, b[i], b[(i + 1) % 4]))
  }

  return best
}

function nearestNeighbour(corners, others) {
  let nearest = null
  for (const other of others) {
    const theirs = footprintCorners(other)
    // Standing on a riser, or sharing a spot with a stool, is not a gap worth measuring.
    if (footprintsOverlap(corners, theirs)) continue

    const gap = gapBetween(corners, theirs)
    if (!nearest || gap.length < nearest.length) nearest = gap
  }

  return nearest && nearest.length <= MAX_NEIGHBOUR_GAP ? nearest : null
}

/** The box a turned footprint fills, in metres from the stage's back left corner. */
function footprintBox({ centre, size, rotation }) {
  const half = rotatedHalfExtent(size, rotation)

  return {
    left: centre.x - half.x,
    right: centre.x + half.x,
    back: centre.y - half.y,
    front: centre.y + half.y
  }
}

/**
 * From the element's box to each edge of the stage and to its nearest neighbour.
 *
 * @returns {Array<{side: string, from: {x: number, y: number}, to: {x: number, y: number}, length: number}>}
 */
export function measurements(element, others, stage) {
  const { centre } = element
  const box = footprintBox(element)

  const lines = [
    { side: 'left', from: { x: 0, y: centre.y }, to: { x: box.left, y: centre.y } },
    { side: 'right', from: { x: box.right, y: centre.y }, to: { x: stage.width, y: centre.y } },
    { side: 'back', from: { x: centre.x, y: 0 }, to: { x: centre.x, y: box.back } },
    { side: 'front', from: { x: centre.x, y: box.front }, to: { x: centre.x, y: stage.depth } }
  ].map((line) => ({
    ...line,
    length: Math.hypot(line.to.x - line.from.x, line.to.y - line.from.y)
  }))

  const nearest = nearestNeighbour(footprintCorners(element), others)
  if (nearest) lines.push({ side: 'neighbour', ...nearest })

  return lines.filter((line) => line.length >= MIN_MEASURED_GAP)
}

/**
 * One element of the plot measured against the stage and the rest of the plot, with the outline of its
 * footprint.
 *
 * @param {{width?: number, aspect_ratio?: number}} stage The stage as the document stores it.
 */
export function measurementsFor(element, elements, iconsBySlug, stage) {
  const floorShape = (entry) => onFloor(entry, modelOf(entry, iconsBySlug), stage)
  const shape = floorShape(element)
  const others = elements.filter((entry) => entry !== element).map(floorShape)
  const size = { width: stageWidthOf(stage), depth: stageDepthOf(stage) }

  return { lines: measurements(shape, others, size), outline: footprintCorners(shape) }
}

/**
 * The box `{ left, right, back, front }` around every turned footprint of `selected`, in metres from
 * the stage's back left corner (#1536): what a selection is measured, aligned and turned by.
 */
export function selectionBox(selected, iconsBySlug, stage) {
  const boxes = selected.map((element) =>
    footprintBox(onFloor(element, modelOf(element, iconsBySlug), stage))
  )

  return {
    left: Math.min(...boxes.map((box) => box.left)),
    right: Math.max(...boxes.map((box) => box.right)),
    back: Math.min(...boxes.map((box) => box.back)),
    front: Math.max(...boxes.map((box) => box.front))
  }
}

/** A box's middle, in metres. */
export function boxCentre({ left, right, back, front }) {
  return { x: (left + right) / 2, y: (back + front) / 2 }
}

/** The middle of the box around `selected`, in metres: what it turns about and is lined up by. */
export function selectionCentre(selected, iconsBySlug, stage) {
  return boxCentre(selectionBox(selected, iconsBySlug, stage))
}

/**
 * The selection measured against the stage and the rest of the plot: one element as
 * measurementsFor() measures it, several by the box around them, the neighbour line going to the
 * nearest element outside it.
 */
export function selectionMeasurements(selected, elements, iconsBySlug, stage) {
  if (selected.length === 1) return measurementsFor(selected[0], elements, iconsBySlug, stage)

  const box = selectionBox(selected, iconsBySlug, stage)
  const shape = {
    centre: boxCentre(box),
    size: { width: box.right - box.left, depth: box.front - box.back },
    rotation: 0
  }
  const others = elements
    .filter((entry) => !selected.includes(entry))
    .map((entry) => onFloor(entry, modelOf(entry, iconsBySlug), stage))
  const size = { width: stageWidthOf(stage), depth: stageDepthOf(stage) }

  return { lines: measurements(shape, others, size), outline: footprintCorners(shape) }
}

/** The gaps from the left edge and from the front edge to a box, in metres, as edgeGaps() reads them. */
export function boxGaps(box, stage) {
  return { left: box.left, front: stageDepthOf(stage) - box.front }
}

/**
 * The position fields of « Propriétés », in metres: the gaps the left and front dimension lines show,
 * from the left edge and from the front edge to the element's turned footprint, so the fields and the
 * lines always agree. Negative when the footprint runs past the edge.
 */
export function edgeGaps(element, icon, stage) {
  return boxGaps(footprintBox(onFloor(element, icon, stage)), stage)
}

/**
 * Whether a value sent by a position field moves the element. Leaving the field sends back the gap
 * as shown, rounded to the centimetre, which must not nudge an element off the grid.
 */
export function isNewGap(value, gap) {
  const scale = 10 ** METRE_FRACTION_DIGITS

  return Math.round(value * scale) !== Math.round(gap * scale)
}

/**
 * Where a gap typed in a position field puts the element: its centre at the gap plus half its turned
 * footprint on that axis, within the stage and not snapped, as `{ x }` for 'left' or `{ y }` for
 * 'front'.
 *
 * @param {'left'|'front'} edge
 * @param {number} gap In metres.
 */
export function positionAtGap(edge, gap, element, icon, stage) {
  const { size, rotation } = onFloor(element, icon, stage)
  const half = rotatedHalfExtent(size, rotation)
  const centre = fromMetres({ x: gap + half.x, y: stageDepthOf(stage) - gap - half.y }, stage)

  return edge === 'left' ? { x: toFraction(centre.x) } : { y: toFraction(centre.y) }
}

/** The tick across each end of a dimension line, as two segments. */
export function endTicks({ from, to, length }) {
  const half = MEASUREMENT_TICK_METRES / 2
  const across = { x: (-(to.y - from.y) / length) * half, y: ((to.x - from.x) / length) * half }

  return [from, to].map((end) => ({
    from: { x: end.x - across.x, y: end.y - across.y },
    to: { x: end.x + across.x, y: end.y + across.y }
  }))
}
