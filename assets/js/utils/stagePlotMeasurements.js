import { cosSin, rotatedHalfExtent } from './stagePlotScale.js'

/**
 * The selected element's dimension lines, pure so the 3D view can reuse them. Points are in metres
 * from the stage's back left corner; an element is `{ centre, size: {width, depth}, rotation }`.
 */

/** Shorter than this, a dimension line would be a tick over its own label. */
const MIN_MEASURED_GAP = 0.05

/** Further than this, the nearest neighbour is not what anyone is spacing the element from. */
const MAX_NEIGHBOUR_GAP = 4

/** The four corners of a rotated footprint, turning clockwise as CSS rotate() does on screen. */
export function footprintCorners({ centre, size, rotation }) {
  const { cos, sin } = cosSin(rotation)
  const halfWidth = size.width / 2
  const halfDepth = size.depth / 2

  return [
    [-halfWidth, -halfDepth],
    [halfWidth, -halfDepth],
    [halfWidth, halfDepth],
    [-halfWidth, halfDepth]
  ].map(([dx, dy]) => ({ x: centre.x + dx * cos - dy * sin, y: centre.y + dx * sin + dy * cos }))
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

/**
 * From the element's box to each edge of the stage and to its nearest neighbour.
 *
 * @returns {Array<{side: string, from: {x: number, y: number}, to: {x: number, y: number}, length: number}>}
 */
export function measurements(element, others, stage) {
  const { centre } = element
  const half = rotatedHalfExtent(element.size, element.rotation)
  const box = {
    left: centre.x - half.x,
    right: centre.x + half.x,
    back: centre.y - half.y,
    front: centre.y + half.y
  }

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
