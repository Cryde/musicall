import { LABEL_SIDES } from '../constants/stagePlot.js'
import { footprintOf, rotatedHalfExtent, stageDepthOf, stageWidthOf } from './stagePlotScale.js'

/**
 * Where each label of a stage plot goes, so that no two cover each other, by the rule of the proof
 * of concept's declutterLabels(). Pure, and measured on an estimate rather than the DOM, so the
 * editor can run it at the PDF's size as easily as at the Plan's.
 */

/** A character's average advance, in ems: a little wide for Inter, so the estimate errs roomy. */
const LABEL_CHARACTER_EM = 0.6
const LABEL_LINE_HEIGHT = 1.25

const DEFAULT_LABEL_SIDE = LABEL_SIDES[0]

/** A label's box from its characters and its font size, both in the unit the plot is laid out in. */
export function estimateLabelSize(text, fontSize, padding = 0) {
  return {
    width: [...text].length * fontSize * LABEL_CHARACTER_EM + padding * 2,
    height: fontSize * LABEL_LINE_HEIGHT
  }
}

/**
 * The point a label hangs from on one side of its element: just past the element's box, centred on
 * it. TechRiderStagePlotPrintLayout places the printed label from the same point.
 */
export function labelAnchor(side, centre, halfExtent, gap) {
  switch (side) {
    case 'above':
      return { x: centre.x, y: centre.y - halfExtent.y - gap }
    case 'right':
      return { x: centre.x + halfExtent.x + gap, y: centre.y }
    case 'left':
      return { x: centre.x - halfExtent.x - gap, y: centre.y }
    default:
      return { x: centre.x, y: centre.y + halfExtent.y + gap }
  }
}

/** The box a label covers on one side, hanging from its anchor the way the page's CSS hangs it. */
export function labelBox(side, centre, halfExtent, size, gap) {
  const anchor = labelAnchor(side, centre, halfExtent, gap)
  const left = {
    below: anchor.x - size.width / 2,
    above: anchor.x - size.width / 2,
    right: anchor.x,
    left: anchor.x - size.width
  }[side]
  const top = {
    below: anchor.y,
    above: anchor.y - size.height,
    right: anchor.y - size.height / 2,
    left: anchor.y - size.height / 2
  }[side]

  return { left, top, right: left + size.width, bottom: top + size.height }
}

/** Whether two boxes `{ left, top, right, bottom }` cover each other. */
export function boxesOverlap(a, b) {
  return a.left < b.right && a.right > b.left && a.top < b.bottom && a.bottom > b.top
}

function inside(box, bounds) {
  return box.left >= 0 && box.top >= 0 && box.right <= bounds.width && box.bottom <= bounds.height
}

/**
 * The side each label takes. The selected element places its label first, then the bigger elements:
 * a label tries below, then the other sides of its element, and takes the first one that stays on the
 * stage and covers no label already placed. When no side is free it stays below.
 *
 * @param {Array<{id: string, centre: {x: number, y: number}, halfExtent: {x: number, y: number}, area: number, size: {width: number, height: number}}>} labels
 * @param {{width: number, height: number}} bounds The stage, in the labels' unit.
 * @returns {Object<string, string>} The side per element id.
 */
export function declutterLabels(labels, bounds, { gap, selectedId = null }) {
  const ordered = labels
    .map((label, index) => ({ label, index }))
    .sort((a, b) => {
      const selected = Number(b.label.id === selectedId) - Number(a.label.id === selectedId)

      return selected || b.label.area - a.label.area || a.index - b.index
    })

  const placed = []
  const sides = {}
  for (const { label } of ordered) {
    const free = LABEL_SIDES.find((side) => {
      const box = labelBox(side, label.centre, label.halfExtent, label.size, gap)

      return inside(box, bounds) && !placed.some((other) => boxesOverlap(box, other))
    })
    const side = free ?? DEFAULT_LABEL_SIDE

    sides[label.id] = side
    placed.push(labelBox(side, label.centre, label.halfExtent, label.size, gap))
  }

  return sides
}

/**
 * The plot's labels laid out at one size: the Plan's own in pixels, or the printed page's in
 * millimetres. Every length is that unit, `width` being the stage's.
 */
export function labelSides(
  elements,
  iconsBySlug,
  stage,
  { width, fontSize, gap, padding = 0, frontBar = 0, selectedId = null }
) {
  const stageWidth = stageWidthOf(stage)
  const unitsPerMetre = width / stageWidth
  const height = stageDepthOf(stage) * unitsPerMetre

  const labels = elements
    .filter((element) => element.label?.trim())
    .map((element) => {
      const footprint = footprintOf(element, iconsBySlug[element.icon], stageWidth)
      const halfExtent = rotatedHalfExtent(footprint, element.rotation)

      return {
        id: element.id,
        centre: { x: element.x * width, y: element.y * height },
        halfExtent: { x: halfExtent.x * unitsPerMetre, y: halfExtent.y * unitsPerMetre },
        area: footprint.width * footprint.depth,
        size: estimateLabelSize(element.label.trim(), fontSize, padding)
      }
    })

  // The « Face public » bar covers the front of the stage, and would hide a label placed under it.
  return declutterLabels(labels, { width, height: height - frontBar }, { gap, selectedId })
}
