import { modelOf } from '../stagePlot/variants.js'
import { anyLocked } from './stagePlotDrag.js'
import { groupMembers, isWholeGroup } from './stagePlotElementGroups.js'
import { footprintCorners, onFloor } from './stagePlotMeasurements.js'
import { stageDepthOf, stageWidthOf } from './stagePlotScale.js'

/**
 * The selection, the same in the Plan and in 3D (#1536): ids in plot order, a group whole or one
 * member alone inside it.
 */

/** `ids` in plot order, each once, without those no longer on the plot. */
export function inPlotOrder(ids, elements) {
  const wanted = new Set(ids)

  return elements.filter((element) => wanted.has(element.id)).map((element) => element.id)
}

/** The elements handled as one with `id`: the members of its group, else itself alone. */
export function unitOf(id, elements) {
  const element = elements.find((candidate) => candidate.id === id)
  if (!element) return []

  const members = groupMembers(elements, element.group)

  return members.length > 0 ? members.map((member) => member.id) : [id]
}

/**
 * The selection after a press on element `id`, or its focus. A plain press keeps a selection holding
 * it, so dragging moves them all, and otherwise selects it, its whole group with it. With Shift, Ctrl
 * or Cmd (`toggle`) it is added to the selection, or taken out when it was in it.
 */
export function selectionAfterPress(selectedIds, id, elements, toggle = false) {
  const unit = unitOf(id, elements)
  if (!toggle) return selectedIds.includes(id) ? selectedIds : unit

  const isIn = unit.every((unitId) => selectedIds.includes(unitId))

  return isIn
    ? selectedIds.filter((selected) => !unit.includes(selected))
    : inPlotOrder([...selectedIds, ...unit], elements)
}

/**
 * A press on element `id`: the selection it makes, and what a drag from it moves, nothing for a
 * toggle. `locked` when one of them holds the others still.
 *
 * @returns {{ selectedIds: string[], moving: object[], locked: boolean }}
 */
export function pressedSelection(selectedIds, id, elements, toggle) {
  const ids = selectionAfterPress(selectedIds, id, elements, toggle)
  const moving = toggle ? [] : elements.filter((element) => ids.includes(element.id))

  return { selectedIds: ids, moving, locked: anyLocked(moving) }
}

/**
 * What a double click on element `id` does: a member of a group not yet alone is selected alone,
 * inside its group; anything else is selected alone and its label edited, as before groups.
 *
 * @returns {{ selectedIds: string[], editLabel: boolean }}
 */
export function selectionAfterDoubleClick(selectedIds, id, elements) {
  const isMember = unitOf(id, elements).length > 1
  const isAlone = selectedIds.length === 1 && selectedIds[0] === id

  return { selectedIds: [id], editLabel: !isMember || isAlone }
}

/**
 * The elements whose turned footprint lies wholly inside `rectangle`, in stage fractions, a group
 * counting only once all its members do.
 *
 * @param {{ left: number, top: number, right: number, bottom: number }} rectangle
 */
export function elementsInRectangle(rectangle, elements, iconsBySlug, stage) {
  const width = stageWidthOf(stage)
  const depth = stageDepthOf(stage)
  const bounds = {
    left: rectangle.left * width,
    right: rectangle.right * width,
    top: rectangle.top * depth,
    bottom: rectangle.bottom * depth
  }
  const isInside = (element) =>
    footprintCorners(onFloor(element, modelOf(element, iconsBySlug), stage)).every(
      ({ x, y }) => x >= bounds.left && x <= bounds.right && y >= bounds.top && y <= bounds.bottom
    )
  const count = (counts, group) => counts.set(group, (counts.get(group) ?? 0) + 1)
  const inside = []
  const membersOf = new Map()
  const insideOf = new Map()
  for (const element of elements) {
    if (element.group) count(membersOf, element.group)
    if (!isInside(element)) continue
    inside.push(element)
    if (element.group) count(insideOf, element.group)
  }

  return inside
    .filter(({ group }) => !group || insideOf.get(group) === membersOf.get(group))
    .map(({ id }) => id)
}

/** The rectangle two pointer positions span, in stage fractions. */
export function rectangleBetween(from, to) {
  return {
    left: Math.min(from.x, to.x),
    right: Math.max(from.x, to.x),
    top: Math.min(from.y, to.y),
    bottom: Math.max(from.y, to.y)
  }
}

/** The selection a rectangle leaves: what it caught, added to `selectedIds` with Shift. */
export function selectionAfterRectangle(selectedIds, caught, additive, elements) {
  return additive ? inPlotOrder([...selectedIds, ...caught], elements) : caught
}

/** The group the selection is, all its members and nothing else, or null. */
export function selectedGroupId(selectedIds, elements) {
  const groupId = elements.find((element) => element.id === selectedIds[0])?.group

  return groupMembers(elements, groupId).length === selectedIds.length &&
    isWholeGroup(elements, groupId, new Set(selectedIds))
    ? groupId
    : null
}

/** Whether the selection is one member of a group, selected alone inside it. */
export function isMemberAlone(selectedIds, elements) {
  return selectedIds.length === 1 && unitOf(selectedIds[0], elements).length > 1
}

/**
 * Where Tab, and Space in 3D, stop: once on each group, at its first member, and on every element
 * outside one, in plot order.
 */
export function selectionStops(elements) {
  const seen = new Set()

  return elements
    .filter((element) => {
      if (!element.group || groupMembers(elements, element.group).length < 2) return true
      if (seen.has(element.group)) return false
      seen.add(element.group)

      return true
    })
    .map((element) => element.id)
}

/** Shift, Ctrl or Cmd held on a click: it adds to the selection, or takes out of it. */
export function isToggleKey({ shiftKey, ctrlKey, metaKey }) {
  return shiftKey || ctrlKey || metaKey
}

/** Ctrl or Cmd + A: every element, with the focus on the stage. */
export function isSelectAllKey({ key, ctrlKey, metaKey, altKey, shiftKey }) {
  return (ctrlKey || metaKey) && !altKey && !shiftKey && key.toLowerCase() === 'a'
}
