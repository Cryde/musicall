import {
  DEFAULT_ASPECT_RATIO,
  LABEL_CHARACTER_EM,
  LABEL_LINE_HEIGHT,
  LABEL_SIDES,
  OPPOSITE_SIDES,
  PDF_FRONT_BAR_MM,
  PDF_LABEL_FONT_SIZE_MM,
  PDF_LABEL_GAP_MM
} from '../constants/stagePlot.js'
import { modelOf } from '../stagePlot/variants.js'
import { idsLabelledByGroup, labelledGroups } from './stagePlotElementGroups.js'
import {
  footprintOf,
  pdfPlotWidth,
  rotatedHalfExtent,
  stageDepthOf,
  stageWidthOf
} from './stagePlotScale.js'

/**
 * Where each label of a stage plot goes, so that no two cover each other, by the rule of the proof
 * of concept's declutterLabels(), and each element's channels around them, by the PDF's. Pure, and
 * measured on an estimate rather than the DOM, so the editor can run it at the PDF's size as easily
 * as at the Plan's.
 */

const DEFAULT_LABEL_SIDE = LABEL_SIDES[0]

/**
 * A label's box from its characters and its font size, both in the unit the plot is laid out in, with
 * its padding left and right and, for a channel box, its border all round.
 */
export function estimateLabelSize(text, fontSize, padding = 0, border = 0) {
  return {
    width: [...text].length * fontSize * LABEL_CHARACTER_EM + (padding + border) * 2,
    height: fontSize * LABEL_LINE_HEIGHT + border * 2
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

/** The box `{ left, top, right, bottom }` an element's turned footprint fills, around its centre. */
function footprintBox(centre, halfExtent) {
  return {
    left: centre.x - halfExtent.x,
    top: centre.y - halfExtent.y,
    right: centre.x + halfExtent.x,
    bottom: centre.y + halfExtent.y
  }
}

/** Whether two boxes `{ left, top, right, bottom }` cover each other. */
export function boxesOverlap(a, b) {
  return a.left < b.right && a.right > b.left && a.top < b.bottom && a.bottom > b.top
}

function inside(box, bounds) {
  return box.left >= 0 && box.top >= 0 && box.right <= bounds.width && box.bottom <= bounds.height
}

/**
 * Hangs each text, in the order given, on the first side of its element that stays on the stage and
 * covers nothing taken: its preferred side, then the others in LABEL_SIDES order. With none free, its
 * preferred side. Each text placed is taken for the ones after it.
 */
function placeInOrder(texts, bounds, gap, alreadyTaken) {
  const taken = [...alreadyTaken]
  const sides = {}
  for (const text of texts) {
    const boxOn = (side) => labelBox(side, text.centre, text.halfExtent, text.size, gap)
    const candidates = [text.preferred, ...LABEL_SIDES.filter((side) => side !== text.preferred)]
    const side =
      candidates.find((candidate) => {
        const box = boxOn(candidate)

        return inside(box, bounds) && !taken.some((other) => boxesOverlap(box, other))
      }) ?? text.preferred

    sides[text.id] = side
    taken.push(boxOn(side))
  }

  return sides
}

/**
 * The side each label takes. The selected element places its label first, then the bigger elements:
 * a label tries below, then the other sides of its element, and takes the first one that stays on the
 * stage and covers no footprint and no label already placed. When no side is free it stays below.
 * An element's own footprint never takes a side from its label, which hangs past it by the gap.
 *
 * @param {Array<{id: string, centre: {x: number, y: number}, halfExtent: {x: number, y: number}, area: number, size: {width: number, height: number}}>} labels
 * @param {{width: number, height: number}} bounds The stage, in the labels' unit.
 * @param {{gap: number, selectedId?: string|null, taken?: Array<{left: number, top: number, right: number, bottom: number}>}} options Boxes no label may cover.
 * @returns {Object<string, string>} The side per element id.
 */
export function declutterLabels(labels, bounds, { gap, selectedId = null, taken = [] }) {
  const ordered = labels
    .map((label, index) => ({ label, index }))
    .sort((a, b) => {
      const selected = Number(b.label.id === selectedId) - Number(a.label.id === selectedId)

      return selected || b.label.area - a.label.area || a.index - b.index
    })
    .map(({ label }) => ({ ...label, preferred: DEFAULT_LABEL_SIDE }))

  return placeInOrder(ordered, bounds, gap, taken)
}

/**
 * The side each element's channels take, as TechRiderStagePlotPrintLayout::placeChannels() places
 * them on the PDF: across from the label first, then the other sides in LABEL_SIDES order, the first
 * that stays on the stage and covers no box taken nor channels placed before. When no side is free
 * they stay across from the label. Placed in the plot's order, as the PDF places them.
 *
 * @param {Array<{id: string, centre: {x: number, y: number}, halfExtent: {x: number, y: number}, size: {width: number, height: number}, labelSide: string}>} channels
 * @param {{width: number, height: number}} bounds The stage, in the boxes' unit.
 * @param {{gap: number, taken?: Array<{left: number, top: number, right: number, bottom: number}>}} options Boxes no channels may cover: footprints and labels.
 * @returns {Object<string, string>} The side per element id.
 */
export function placeChannels(channels, bounds, { gap, taken = [] }) {
  const preferring = channels.map((channel) => ({
    ...channel,
    preferred: OPPOSITE_SIDES[channel.labelSide]
  }))

  return placeInOrder(preferring, bounds, gap, taken)
}

/**
 * Each element where it stands at one size, the footprints no text may cover, and the stage a text
 * has to stay on, all in that unit.
 */
function layOut(elements, iconsBySlug, stage, width, frontBar) {
  const stageWidth = stageWidthOf(stage)
  const unitsPerMetre = width / stageWidth
  const height = stageDepthOf(stage) * unitsPerMetre

  const placements = elements.map((element) => {
    const footprint = footprintOf(element, modelOf(element, iconsBySlug), stageWidth)
    const halfExtent = rotatedHalfExtent(footprint, element.rotation)

    return {
      element,
      centre: { x: element.x * width, y: element.y * height },
      halfExtent: { x: halfExtent.x * unitsPerMetre, y: halfExtent.y * unitsPerMetre },
      area: footprint.width * footprint.depth
    }
  })

  // A text may sit on a riser or a drum rug, which lie under everything, but on no other picture.
  const footprints = placements
    .filter(({ element }) => !iconsBySlug[element.icon]?.is_floor)
    .map(({ centre, halfExtent }) => footprintBox(centre, halfExtent))

  // The « Face public » bar covers the front of the stage, and would hide a text placed under it.
  return { placements, footprints, bounds: { width, height: height - frontBar } }
}

/** The labelled elements, each with its label's box size, but for those a group's label stands for. */
function labelled(placements, byGroup, fontSize, padding) {
  return placements
    .filter(({ element }) => element.label?.trim() && !byGroup.has(element.id))
    .map(({ element, ...placement }) => ({
      id: element.id,
      ...placement,
      size: estimateLabelSize(element.label.trim(), fontSize, padding)
    }))
}

/** Keys a group's label apart from an element's in the rule, whatever ids the document holds. */
const GROUP_KEY = 'group:'

/** A group's label as textSides() names it, for its `selectedId`. */
export function groupLabelKey(groupId) {
  return `${GROUP_KEY}${groupId}`
}

/**
 * Each labelled group (#1536) as a label of its own, around the box its members' footprints fill,
 * as big as they are together.
 */
function labelledGroupPlacements(placements, groups, fontSize, padding) {
  const placementById = new Map(placements.map((placement) => [placement.element.id, placement]))

  return groups.map(({ id, label, members }) => {
    const around = members.map((member) => placementById.get(member.id))
    const left = Math.min(...around.map(({ centre, halfExtent }) => centre.x - halfExtent.x))
    const right = Math.max(...around.map(({ centre, halfExtent }) => centre.x + halfExtent.x))
    const top = Math.min(...around.map(({ centre, halfExtent }) => centre.y - halfExtent.y))
    const bottom = Math.max(...around.map(({ centre, halfExtent }) => centre.y + halfExtent.y))

    return {
      id: groupLabelKey(id),
      centre: { x: (left + right) / 2, y: (top + bottom) / 2 },
      halfExtent: { x: (right - left) / 2, y: (bottom - top) / 2 },
      area: around.reduce((sum, { area }) => sum + area, 0),
      size: estimateLabelSize(label, fontSize, padding)
    }
  })
}

/** The sides by key split back into the elements' and the groups'. */
function splitSides(sides) {
  const labels = {}
  const groupLabels = {}
  for (const [key, side] of Object.entries(sides)) {
    if (key.startsWith(GROUP_KEY)) groupLabels[key.slice(GROUP_KEY.length)] = side
    else labels[key] = side
  }

  return { labels, groupLabels }
}

/**
 * The plot's labels, then its channels around them, laid out at one size: the Plan's own in pixels,
 * or the printed page's in millimetres. Every length is that unit, `width` being the stage's.
 * `channelsById` is each element's channels as they read, « 1-9 », boxed with `channelPadding` and
 * `channelBorder`. An element with no label counts its label as below. A labelled group's label stands
 * for its members' (#1536); `selectedId` is an element's id or a groupLabelKey().
 *
 * @returns {{labels: Object<string, string>, groupLabels: Object<string, string>, channels: Object<string, string>}}
 *   The sides per element id, and per group id.
 */
export function textSides(
  elements,
  iconsBySlug,
  stage,
  {
    width,
    fontSize,
    gap,
    padding = 0,
    frontBar = 0,
    selectedId = null,
    channelsById = {},
    channelPadding = padding,
    channelBorder = 0,
    groups = []
  }
) {
  const { placements, footprints, bounds } = layOut(elements, iconsBySlug, stage, width, frontBar)
  const withLabel = labelledGroups(elements, groups)
  const labels = [
    ...labelled(placements, idsLabelledByGroup(withLabel), fontSize, padding),
    ...labelledGroupPlacements(placements, withLabel, fontSize, padding)
  ]
  const sides = declutterLabels(labels, bounds, { gap, selectedId, taken: footprints })
  const labelSideOf = (id) => sides[id] ?? DEFAULT_LABEL_SIDE

  const labelBoxes = labels.map((label) =>
    labelBox(labelSideOf(label.id), label.centre, label.halfExtent, label.size, gap)
  )

  const channels = placements
    .filter(({ element }) => channelsById[element.id])
    .map(({ element, centre, halfExtent }) => ({
      id: element.id,
      centre,
      halfExtent,
      labelSide: labelSideOf(element.id),
      size: estimateLabelSize(channelsById[element.id], fontSize, channelPadding, channelBorder)
    }))

  return {
    ...splitSides(sides),
    channels: placeChannels(channels, bounds, { gap, taken: [...footprints, ...labelBoxes] })
  }
}

/** The plot's labels alone, the elements' and the groups', as textSides() lays them out. */
export function labelSides(elements, iconsBySlug, stage, options) {
  const { labels, groupLabels } = textSides(elements, iconsBySlug, stage, options)

  return { labels, groupLabels }
}

/**
 * A plot as it is stored, each label's side decided at the PDF's size so it holds on paper. Added on
 * the way out, not kept in the editor: it follows from the rest of the plot, so it never needs a save
 * of its own.
 */
export function withLabelSides(plot, iconsBySlug) {
  const { labels, groupLabels } = labelSides(plot.elements, iconsBySlug, plot.stage, {
    width: pdfPlotWidth(plot.stage?.aspect_ratio ?? DEFAULT_ASPECT_RATIO),
    fontSize: PDF_LABEL_FONT_SIZE_MM,
    gap: PDF_LABEL_GAP_MM,
    frontBar: PDF_FRONT_BAR_MM,
    groups: plot.groups ?? []
  })
  const withSide = (entry, side) => (side ? { ...entry, label_side: side } : entry)

  return {
    ...plot,
    elements: plot.elements.map((element) => withSide(element, labels[element.id])),
    ...(plot.groups
      ? { groups: plot.groups.map((group) => withSide(group, groupLabels[group.id])) }
      : {})
  }
}
