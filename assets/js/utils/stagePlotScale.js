import {
  DEFAULT_ASPECT_RATIO,
  DEFAULT_RISER_SIZE,
  DEFAULT_STAGE_WIDTH,
  LEGACY_RISER_PERCENT,
  MAX_ASPECT_RATIO,
  MAX_STAGE_WIDTH,
  MIN_ASPECT_RATIO,
  MIN_STAGE_WIDTH,
  PDF_MAX_HEIGHT_MM,
  PDF_MAX_WIDTH_MM,
  SIZE_STEP
} from '../constants/stagePlot.js'

/**
 * The stage plot at real scale (#1463): a document stores positions as fractions of the stage, the
 * stage's width in metres and each model's footprint comes from the catalogue, so everything drawn is
 * metres turned into a share of the stage. TechRiderStagePlotPrintLayout does the same sums in PHP.
 */

/** Every plot saved before #1463 has no width, and reads as DEFAULT_STAGE_WIDTH wide. */
export function stageWidthOf(stage) {
  return stage?.width ?? DEFAULT_STAGE_WIDTH
}

export function stageDepthOf(stage) {
  return stageWidthOf(stage) / (stage?.aspect_ratio ?? DEFAULT_ASPECT_RATIO)
}

/** An element's centre in metres from the stage's back left corner, y growing towards the audience. */
export function toMetres(element, stage) {
  return { x: element.x * stageWidthOf(stage), y: element.y * stageDepthOf(stage) }
}

/** toMetres() undone: a point in metres from the back left corner as fractions of the stage, unclamped. */
export function fromMetres(point, stage) {
  return { x: point.x / stageWidthOf(stage), y: point.y / stageDepthOf(stage) }
}

/** A rectangle in fractions of the stage, as the CSS that draws it over the stage. */
export function percentStyle({ left, top, right, bottom }) {
  return {
    left: `${left * 100}%`,
    top: `${top * 100}%`,
    width: `${(right - left) * 100}%`,
    height: `${(bottom - top) * 100}%`
  }
}

/** A length in metres as a share of the stage width, which is what CSS sizes an element in. */
export function percentOfStageWidth(metres, stageWidth) {
  return (metres / stageWidth) * 100
}

export function clamp(value, min, max) {
  return Math.min(max, Math.max(min, value))
}

/** A size the server accepts: on its step, then within the range, and free of float noise. */
export function steppedSize(value, min, max, step = SIZE_STEP) {
  return Number(clamp(Math.round(value / step) * step, min, max).toFixed(3))
}

/** « 2,5 » in French, 2.5 in English: a size as the rider prints it, one decimal at most. */
export function sizeFormat(language) {
  return new Intl.NumberFormat(language, { maximumFractionDigits: 1 })
}

/** What follows a property's size, by its unit: inches for a drum (#1537), centimetres for a riser (#1540). */
const UNIT_SUFFIXES = Object.freeze({ inch: '"', cm: ' cm' })

export function unitSuffix(unit) {
  return UNIT_SUFFIXES[unit] ?? ''
}

/** « 5,5" », « 60 cm »: a property's size in its unit, in `locale`'s decimals. */
export function measureIn(locale) {
  const number = sizeFormat(locale)

  return (value, unit) => `${number.format(value)}${unitSuffix(unit)}`
}

/** A side of a resizable element as the server accepts it, within the range the catalogue gives it. */
export function sizeWithin(value, { min, max }) {
  return steppedSize(value, min, max)
}

/** An angle in degrees as CSS rotate() turns it: clockwise, y growing down. */
export function cosSin(degrees) {
  const radians = ((degrees ?? 0) * Math.PI) / 180

  return { cos: Math.cos(radians), sin: Math.sin(radians) }
}

/** `vector` turned clockwise by `degrees`, as an element turns on the Plan. */
export function rotated({ x, y }, degrees) {
  const { cos, sin } = cosSin(degrees)

  return { x: x * cos - y * sin, y: x * sin + y * cos }
}

const RISER = 'riser'

/** The side of the square a riser saved with only `scale` was drawn as: `scale` times a share of the stage width. */
function legacyRiserSide(scale, stageWidth) {
  return (LEGACY_RISER_PERCENT / 100) * (scale ?? 1) * stageWidth
}

/**
 * The sides an element stores, as its catalogue entry's `size_ranges` names them: its own, or what it
 * reads as before anyone sized it, within its range so its next save is accepted. That is its model's
 * size, but for a riser saved with only `scale`, which reads as the square that drew. Nothing for an
 * element its model sizes. TechRiderStagePlotPrintLayout reads them the same way.
 */
export function storedSize(element, icon, stageWidth) {
  if (!icon?.size_ranges) return {}

  const unsized = (side) =>
    icon.slug === RISER
      ? legacyRiserSide(element.scale, stageWidth)
      : icon[side === 'width' ? 'footprint_width' : 'footprint_depth']

  return Object.fromEntries(
    Object.entries(icon.size_ranges).map(([side, range]) => [
      side,
      element[side] ?? sizeWithin(unsized(side), range)
    ])
  )
}

/** The sides a new element stores: a riser starts as a drum riser's square, anything else at its model's size. */
export function newElementSize(icon, stageWidth) {
  const size = icon?.slug === RISER ? { width: DEFAULT_RISER_SIZE, depth: DEFAULT_RISER_SIZE } : {}

  return storedSize(size, icon, stageWidth)
}

/**
 * What an element covers on the floor, in metres: its model's size, but on the sides the plot sizes.
 * An icon the catalogue does not know (yet) covers nothing.
 */
export function footprintOf(element, icon, stageWidth) {
  return {
    width: icon?.footprint_width ?? 0,
    depth: icon?.footprint_depth ?? 0,
    ...storedSize(element, icon, stageWidth)
  }
}

/**
 * Half the width and half the depth of the box a rotated footprint fills, which is what a label has
 * to clear on each side.
 */
export function rotatedHalfExtent({ width, depth }, rotation) {
  const turn = cosSin(rotation)
  const cos = Math.abs(turn.cos)
  const sin = Math.abs(turn.sin)

  return { x: (width * cos + depth * sin) / 2, y: (width * sin + depth * cos) / 2 }
}

/**
 * A stage of the size asked for, as the document stores it: the width on the step and in range, and
 * the depth as an aspect ratio, kept within the ratios the server accepts.
 */
export function stageSizeFrom(width, depth) {
  const stageWidth = steppedSize(width, MIN_STAGE_WIDTH, MAX_STAGE_WIDTH)
  const ratio = clamp(stageWidth / Math.max(SIZE_STEP, depth), MIN_ASPECT_RATIO, MAX_ASPECT_RATIO)

  return { width: stageWidth, aspect_ratio: Math.round(ratio * 1000) / 1000 }
}

/**
 * The stage at a new width, its stored aspect ratio kept: the depth field shows a rounded depth, which
 * fed back would rewrite the ratio and move every element.
 */
export function withStageWidth(stage, width) {
  return {
    width: steppedSize(width, MIN_STAGE_WIDTH, MAX_STAGE_WIDTH),
    aspect_ratio: stage?.aspect_ratio ?? DEFAULT_ASPECT_RATIO
  }
}

/** The printed plot's width in millimetres: the page's, unless the stage is so deep it is narrowed. */
export function pdfPlotWidth(aspectRatio) {
  return Math.min(PDF_MAX_WIDTH_MM, PDF_MAX_HEIGHT_MM * aspectRatio)
}
