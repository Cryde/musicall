import { offsetBy, shiftedTogether, turnedToAngle, turnStarts } from './stagePlotDrag.js'
import { isWholeGroup } from './stagePlotElementGroups.js'
import { selectionBox, selectionCentre } from './stagePlotMeasurements.js'
import { stageDepthOf } from './stagePlotScale.js'

/**
 * Arranging a selection from « Propriétés » (#1536): aligning, distributing, placing its box by the
 * position fields and turning it. Each returns placements `{ id, x, y, rotation? }` for
 * applyPlacements(), so the editor writes them in one step.
 */

/** Each edge « Aligner » offers: the axis it moves along and where it reads a box. */
const ALIGN_EDGES = {
  left: { axis: 'x', of: (box) => box.left },
  centre: { axis: 'x', of: (box) => (box.left + box.right) / 2 },
  right: { axis: 'x', of: (box) => box.right },
  back: { axis: 'y', of: (box) => box.back },
  middle: { axis: 'y', of: (box) => (box.back + box.front) / 2 },
  front: { axis: 'y', of: (box) => box.front }
}

/**
 * The items a selection is arranged by: a group whose every member is selected counts as one, every
 * other element as itself. Each is the list of its elements, in plot order.
 */
export function arrangedItems(selected, elements) {
  const items = []
  const byGroup = new Map()
  const selectedIds = new Set(selected.map(({ id }) => id))
  for (const element of selected) {
    if (!isWholeGroup(elements, element.group, selectedIds)) {
      items.push([element])
      continue
    }
    if (!byGroup.has(element.group)) {
      byGroup.set(element.group, [])
      items.push(byGroup.get(element.group))
    }
    byGroup.get(element.group).push(element)
  }

  return items
}

/** Every element of `item` shifted by `metres` along `axis`, the item's shape kept on the stage. */
function shifted(item, axis, metres, stage) {
  const [anchor] = item

  return shiftedTogether(anchor, offsetBy(anchor, { x: 0, y: 0, [axis]: metres }, stage), item)
}

/**
 * « Aligner »: each item's turned footprint, a group's box, brought to the same edge or middle of
 * the selection's box.
 *
 * @param {'left'|'centre'|'right'|'back'|'middle'|'front'} edge
 */
export function alignedPlacements(selected, elements, edge, iconsBySlug, stage) {
  const { axis, of } = ALIGN_EDGES[edge]
  const target = of(selectionBox(selected, iconsBySlug, stage))

  return arrangedItems(selected, elements).flatMap((item) =>
    shifted(item, axis, target - of(selectionBox(item, iconsBySlug, stage)), stage)
  )
}

/**
 * « Répartir »: across or in depth, the items at equal distances between their centres, the first
 * and the last staying where they are. Nothing for fewer than three items.
 *
 * @param {'x'|'y'} axis
 */
export function distributedPlacements(selected, elements, axis, iconsBySlug, stage) {
  const items = arrangedItems(selected, elements)
    .map((item) => ({ item, centre: selectionCentre(item, iconsBySlug, stage)[axis] }))
    .sort((a, b) => a.centre - b.centre)
  if (items.length < 3) return []

  const first = items[0].centre
  const step = (items[items.length - 1].centre - first) / (items.length - 1)

  return items.flatMap(({ item, centre }, index) =>
    shifted(item, axis, first + index * step - centre, stage)
  )
}

/**
 * The selection moved so its box stands `gap` metres from the left edge or from the front edge, as a
 * position field asks, the shape kept on the stage.
 *
 * @param {'left'|'front'} edge
 */
export function placementsAtGap(edge, gap, selected, iconsBySlug, stage) {
  const box = selectionBox(selected, iconsBySlug, stage)
  const metres =
    edge === 'left'
      ? { x: gap - box.left, y: 0 }
      : { x: 0, y: stageDepthOf(stage) - gap - box.front }
  const [anchor] = selected

  return shiftedTogether(anchor, offsetBy(anchor, metres, stage), selected)
}

function standsAt(element, place) {
  return (
    element.id === place.id &&
    element.x === place.x &&
    element.y === place.y &&
    (element.rotation ?? 0) === place.rotation
  )
}

/**
 * A turn of the selection from « Propriétés », by its slider or its quarter turns: kept while the
 * selection stands where the turn last put it, so going back along the slider brings every element
 * back. Anything else that moved it starts a new one, about the box's centre as it stands then.
 *
 * @param {{starts: object[], pivot: {x: number, y: number}, placed: object[]}|null} previous
 */
export function panelTurn(previous, selected, iconsBySlug, stage) {
  const isCurrent =
    previous?.placed.length === selected.length &&
    selected.every((element, index) => standsAt(element, previous.placed[index]))
  if (isCurrent) return previous

  const starts = turnStarts(selected)

  return { starts, pivot: selectionCentre(selected, iconsBySlug, stage), placed: starts }
}

/**
 * The turn that gives its first element `rotation`, by turnedToAngle(), or null when a centre would
 * leave the stage.
 *
 * @returns {{turn: object, placements: object[]}|null}
 */
export function turnedTo(turn, rotation, stage) {
  const placements = turnedToAngle(turn.starts, turn.pivot, rotation, stage)

  return placements ? { turn: { ...turn, placed: placements }, placements } : null
}
