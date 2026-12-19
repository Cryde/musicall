import { cosSin } from './stagePlotScale.js'

/**
 * What stands on a table, a rack or an amp on a stage plot (#1526), in the Plan's axes; `top` is the
 * height of the top that carries, in metres. TechRiderStagePlotStacking applies it to the PDF.
 *
 * @typedef {{id: string, centre: {x: number, y: number}, size: {width: number, depth: number}, rotation: number, isFloor: boolean, top: number|null}} StackedItem
 */

/** Whether a footprint, turned clockwise as CSS turns it, covers a point. */
export function covers({ centre, size, rotation }, point) {
  const { cos, sin } = cosSin(rotation)
  const dx = point.x - centre.x
  const dy = point.y - centre.y

  return (
    Math.abs(dx * cos + dy * sin) <= size.width / 2 &&
    Math.abs(-dx * sin + dy * cos) <= size.depth / 2
  )
}

function area({ size }) {
  return size.width * size.depth
}

/**
 * The elements whose top carries `item`: under its centre and strictly larger, so two alike never
 * stand on each other and no pile loops. A floor element lies on the floor, never on a table.
 *
 * @param {StackedItem} item
 * @param {StackedItem[]} items
 */
export function carriersOf(item, items) {
  if (item.isFloor) return []

  return items.filter(
    (other) => other.top != null && area(item) < area(other) && covers(other, item.centre)
  )
}

/**
 * The items largest first: whatever carries an item is larger than it, so it comes before.
 *
 * @param {StackedItem[]} items
 */
export function largestFirst(items) {
  return [...items].sort((a, b) => area(b) - area(a))
}

/**
 * The order the Plan draws in, as a level per element: 0 for a floor element, 1 for any other, and
 * one above the highest carrier it stands on. Elements on one level keep the order they were placed in.
 *
 * @param {StackedItem[]} items
 * @returns {Record<string, number>}
 */
export function drawingLevels(items) {
  const levels = {}
  for (const item of largestFirst(items)) {
    levels[item.id] = item.isFloor
      ? 0
      : 1 + Math.max(0, ...carriersOf(item, items).map((carrier) => levels[carrier.id]))
  }

  return levels
}
