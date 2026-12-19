import { i18n } from '../i18n/index.js'

/**
 * Shared vocabulary and limits for the stage plot editor.
 *
 * The numbers mirror `App\Validator\BandSpace\TechRider\TechRiderStagePlot`, so the editor can
 * refuse an out-of-range value at the control rather than at a rejected save. They are pinned
 * against the PHP constants by tests/Unit/Validator/BandSpace/TechRider/TechRiderStagePlotLimitsTest.php.
 */
export const STAGE_PLOT_SCHEMA_VERSION = 1

export const MAX_ELEMENTS = 120
export const MAX_LEGEND_ENTRIES = 20
export const MAX_LABEL_LENGTH = 60

/** Element groups (#1536), two members or more each: MAX_ELEMENTS never fills more. */
export const MAX_GROUPS = 60

export const MIN_ASPECT_RATIO = 0.5
export const MAX_ASPECT_RATIO = 3.0

export const DEFAULT_ASPECT_RATIO = 1.4

/**
 * The stage's real width, in metres (#1463). Its depth follows from the aspect ratio, and a plot saved
 * before the width existed reads as DEFAULT_STAGE_WIDTH wide.
 */
export const MIN_STAGE_WIDTH = 2
export const MAX_STAGE_WIDTH = 40
export const DEFAULT_STAGE_WIDTH = 8

/**
 * A new riser's width and depth: a drum riser's common 2 m square. What each resizable element may
 * measure comes with the catalogue, as `size_ranges`.
 */
export const DEFAULT_RISER_SIZE = 2

/** What every size the editor offers steps by, in metres. */
export const SIZE_STEP = 0.1

/**
 * A riser saved with only `scale` reads as a square of this share of the stage width per unit of
 * scale, which is how wide the editor drew it before #1463, and takes a width and a depth at its next
 * save.
 */
export const LEGACY_RISER_PERCENT = 6

/**
 * A resizable element is drawn from its picture's nine slices so its shadow keeps its size, which
 * leaves its outline to a border this wide: the line every other picture is inked with.
 */
export const RESIZABLE_OUTLINE_METRES = 0.006

/** The stage size's shortcuts, as width and depth in metres. */
export const STAGE_PRESETS = Object.freeze([
  { labelKey: 'band_space_tech_rider.stage_size.preset_bar', width: 4, depth: 3 },
  { labelKey: 'band_space_tech_rider.stage_size.preset_club', width: 6, depth: 4 },
  { labelKey: 'band_space_tech_rider.stage_size.preset_hall', width: 8.4, depth: 6 },
  { labelKey: 'band_space_tech_rider.stage_size.preset_festival', width: 12, depth: 8 }
])

/** Where a label may sit, in the order a crowded one tries them. `below` is the default. */
export const LABEL_SIDES = Object.freeze(['below', 'above', 'right', 'left'])

/** The side across from each label side, where an element's channels go first: TechRiderStagePlotLabelSide::opposite(). */
export const OPPOSITE_SIDES = Object.freeze({
  below: 'above',
  above: 'below',
  right: 'left',
  left: 'right'
})

/**
 * How a label is measured, on the Plan and on the PDF: a character's average advance in ems, a little
 * wide for Inter so the estimate errs roomy, and the line height. The PDF measures its channel boxes
 * with the same two.
 */
export const LABEL_CHARACTER_EM = 0.6
export const LABEL_LINE_HEIGHT = 1.25

/**
 * The printed plot, from TechRiderStagePlotPrintLayout. The editor runs the label rule at this size
 * before saving, so the sides it stores hold on paper whatever screen the plot was drawn on.
 */
export const PDF_MAX_WIDTH_MM = 182
export const PDF_MAX_HEIGHT_MM = 200
export const PDF_LABEL_FONT_SIZE_MM = 2.1
export const PDF_LABEL_GAP_MM = 0.8
export const PDF_FRONT_BAR_MM = 5

/** The Plan's ink in each theme, for an element with no colour of its own. The PDF prints the light one. */
export const PLAN_INK_LIGHT = '#23272e'
export const PLAN_INK_DARK = '#d3dbe5'

/**
 * Any whole degree from 0 to 359 is stored, so these four are shortcuts rather than the domain.
 * They stay because a quarter turn is the common case, one click beats aiming a slider at it, and
 * they are the only sane keyboard path: arrows on a 360 stop slider would need ninety presses.
 */
export const MIN_ROTATION = 0
export const MAX_ROTATION = 359
export const ROTATIONS = Object.freeze([0, 90, 180, 270])

/**
 * What the on-canvas rotation grip snaps to while « Magnétisme » is on, whole degrees while it is
 * off, as for a move. Fifteen divides 90, so snapped dragging can always land on a quarter turn,
 * which is what TechRiderStagePlotLimitsTest pins.
 */
export const ROTATION_SNAP_STEP = 15
export const FINE_ROTATION_STEP = 1

/**
 * The snap grid (#1535): a square of 10 cm whatever the stage measures, counted from the stage's
 * centre line across and from its front edge in depth, so centre stage and « 1 m from the front »
 * are on it on every stage. Positions stay fractions of the stage, only the steps are metric.
 */
export const GRID_STEP_METRES = 0.1

/** The Plan and the 3D deck draw a line every metre, from the same two references. */
const GRID_LINE_METRES = 1

/** Lengths are written to the centimetre: the dimension lines, the stage size and the position fields. */
export const METRE_FRACTION_DIGITS = 2

/**
 * How far one arrow press moves the selected element, in metres: Shift a coarse step and Alt a fine
 * one. The fine step is never snapped, so it is the keyboard's way off the grid.
 */
export const NUDGE_METRES = GRID_STEP_METRES
export const COARSE_NUDGE_METRES = 0.5
export const FINE_NUDGE_METRES = 0.01

/**
 * How near two centres have to be, on each axis, before a guide is drawn between them: half a grid
 * step, so two snapped centres are either the same or a whole step apart and a guide between them
 * always means exactly aligned. Guides inform and never move anything.
 */
export const ALIGNMENT_TOLERANCE_METRES = GRID_STEP_METRES / 2

/** How far « Dupliquer » puts the copy to the right and toward the audience, in metres. */
export const DUPLICATE_OFFSET_METRES = 0.5

/** The stored precision: 4 mm on a 40 m stage, so a fine nudge moves on every stage size. */
const FRACTION_PRECISION = 10000

const BAND_LIMITS = [1 / 3, 2 / 3, Number.POSITIVE_INFINITY]

// Rows from back to front, columns from left to right. y grows downstage-to-upstage on screen: 0 is
// the back wall, 1 is the audience edge, which is why "avant" is the high end rather than the low one.
const POSITION_KEYS = [
  [
    'band_space_tech_rider.stage_position.back_left',
    'band_space_tech_rider.stage_position.back_centre',
    'band_space_tech_rider.stage_position.back_right'
  ],
  [
    'band_space_tech_rider.stage_position.middle_left',
    'band_space_tech_rider.stage_position.middle_centre',
    'band_space_tech_rider.stage_position.middle_right'
  ],
  [
    'band_space_tech_rider.stage_position.front_left',
    'band_space_tech_rider.stage_position.front_centre',
    'band_space_tech_rider.stage_position.front_right'
  ]
]

// Mirrors `TechRiderStagePlotIconCategory`.
const ICON_CATEGORY_LABEL_KEYS = {
  audio: 'band_space_tech_rider.icon_picker.category.audio',
  instrument: 'band_space_tech_rider.icon_picker.category.instrument',
  lighting: 'band_space_tech_rider.icon_picker.category.lighting',
  other: 'band_space_tech_rider.icon_picker.category.other'
}

/** A category added on the server and not here yet shows its value rather than nothing. */
export function iconCategoryLabel(category) {
  const key = ICON_CATEGORY_LABEL_KEYS[category]

  return key ? i18n.global.t(key) : category
}

function bandIndex(value) {
  return BAND_LIMITS.findIndex((limit) => value < limit)
}

/**
 * Describes a position in words, for example "au fond au centre".
 *
 * One function, used by both an element's `aria-label` and the plot's text summary, so a screen
 * reader is never told two different things about the same element. Coordinates are meaningless
 * read aloud, and this is the only description a non-sighted user gets of a drawing.
 */
export function describePosition(x, y) {
  return i18n.global.t(POSITION_KEYS[bandIndex(y)][bandIndex(x)])
}

/** Rounded to the stored precision so a drag does not write fifteen decimal places. */
export function toFraction(value) {
  return Math.round(Math.min(1, Math.max(0, value)) * FRACTION_PRECISION) / FRACTION_PRECISION
}

/**
 * Where both grids count from, in metres from the stage's back left corner: the centre line across
 * and the front edge in depth, so the drawn lines always fall on snap points.
 *
 * @param {{width: number, depth: number}} size The stage in metres.
 */
export function gridOrigin(size) {
  return { x: size.width / 2, y: size.depth }
}

/** The lines the Plan and the 3D deck draw, in metres: every metre from the origin, inside the stage. */
export function gridLines(size) {
  const origin = gridOrigin(size)
  const across = []
  for (let offset = GRID_LINE_METRES; offset < origin.x; offset += GRID_LINE_METRES) {
    across.push(origin.x - offset, origin.x + offset)
  }
  const depth = []
  for (let offset = GRID_LINE_METRES; offset < origin.y; offset += GRID_LINE_METRES) {
    depth.push(origin.y - offset)
  }

  return { centre: origin.x, across, depth }
}

/**
 * The centres the dragged element lines up with, as `{ x, y }`, either being null for no alignment,
 * within `tolerance`, a fraction of the stage on each axis: see alignmentTolerance().
 *
 * Returns the *other* element's coordinate rather than the dragged one's, because the line has to be
 * drawn where the reference sits: it says "the batterie is on this line", which is information. A
 * line drawn at the dragged element's own coordinate would follow the pointer and say nothing.
 *
 * Centres only, because centres are what a stage plot means by aligned: two wedges at the same depth,
 * a mic in front of an amp. The distances to the edges are the measurement lines' job.
 *
 * Nothing is moved here. Guides inform; the grid is what keeps a plot tidy.
 */
export function findAlignmentGuides(dragged, others, tolerance) {
  let x = null
  let y = null
  let nearestX = Number.POSITIVE_INFINITY
  let nearestY = Number.POSITIVE_INFINITY

  for (const other of others) {
    // An element always aligns with itself, which is never worth drawing. By identity rather than by
    // id: the caller is dragging one of the entries in this very list, so identity is exact, while
    // comparing ids silently drops a real alignment between two elements that share an id or, worse,
    // between two that both lack one, since undefined equals undefined.
    if (other === dragged) {
      continue
    }

    const dx = Math.abs(other.x - dragged.x)
    if (dx <= tolerance.x && dx < nearestX) {
      nearestX = dx
      x = other.x
    }

    const dy = Math.abs(other.y - dragged.y)
    if (dy <= tolerance.y && dy < nearestY) {
      nearestY = dy
      y = other.y
    }
  }

  return { x, y }
}

/**
 * Folds any angle into the 0 to 359 whole degrees the server stores, so a drag that crosses twelve
 * o'clock or turns backwards cannot produce 360 or a negative.
 */
export function normaliseRotation(degrees) {
  return ((Math.round(degrees) % 360) + 360) % 360
}

/**
 * The pointer's bearing from a centre, in degrees.
 *
 * Screen y grows downwards, which is the same direction CSS `rotate()` turns, so this maps onto a
 * rotation with no sign flip.
 */
export function pointerBearing(centre, point) {
  return (Math.atan2(point.y - centre.y, point.x - centre.x) * 180) / Math.PI
}

/**
 * How far the element's rotation runs ahead of the pointer at the moment it is grabbed.
 *
 * Recorded once on pointerdown and added back on every move, so grabbing the grip anywhere leaves
 * the icon where it was instead of snapping it round to meet the pointer.
 */
export function rotationGrabOffset(centre, point, currentRotation) {
  return (currentRotation ?? 0) - pointerBearing(centre, point)
}

/** Where a rotation drag lands: on the steps when it snaps, to the degree when it does not. */
export function rotationFromPointer(centre, point, grabOffset, snap = true) {
  const step = snap ? ROTATION_SNAP_STEP : FINE_ROTATION_STEP
  const bearing = pointerBearing(centre, point) + grabOffset

  // Snap first, then fold: rounding 355 to the nearest fifteen gives 360, which is not a value the
  // server accepts.
  return normaliseRotation(Math.round(bearing / step) * step)
}

/**
 * The next quarter turn clockwise from any angle, for the shortcut button.
 *
 * It used to look the current value up in ROTATIONS, which returned -1 for anything off the list and
 * so reset it to 0. Harmless while nothing could produce an off-list angle, and wrong the moment a
 * drag can.
 */
export function nextQuarterTurn(current) {
  return normaliseRotation((Math.floor(normaliseRotation(current) / 90) + 1) * 90)
}
