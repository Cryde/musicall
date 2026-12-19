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

/** A riser is the one element the plot sizes, in metres. Every other one has its model's size. */
export const MIN_RISER_SIZE = 0.5
export const MAX_RISER_SIZE = 12

/** A new riser's width and depth: a drum riser's common 2 m square. */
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
 * The riser is drawn from its picture's nine slices so its shadow keeps its size, which leaves its
 * outline to a border this wide: the line every other picture is inked with.
 */
export const RISER_OUTLINE_METRES = 0.006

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
 * What the on-canvas rotation grip snaps to, with Alt giving whole degrees, mirroring how Alt frees
 * a move drag from the position grid. Fifteen divides 90, so snapped dragging can always land on a
 * quarter turn, which is what TechRiderStagePlotLimitsTest pins.
 */
export const ROTATION_SNAP_STEP = 15
export const FINE_ROTATION_STEP = 1

/**
 * The snap grid, as a fraction of the stage. A plot where nothing lines up looks careless on a
 * printed page, so snapping is the default and holding Alt places freely.
 */
export const SNAP_STEP = 0.025

/**
 * How far one arrow key press moves a selected element.
 *
 * Deliberately one grid step, not something smaller: a snapping editor whose keyboard path drifts
 * off the grid produces exactly the misaligned page snapping exists to prevent. Holding Alt gives
 * the fine step, mirroring how Alt frees a pointer drag from the grid, so the keyboard has the
 * same three modes the pointer does.
 */
export const NUDGE_STEP = SNAP_STEP
export const FINE_NUDGE_STEP = 0.005
export const COARSE_NUDGE_STEP = 0.1

/**
 * How near two centres have to be before a guide is drawn between them.
 *
 * Half a grid step, so it can never fight the grid: two positions that are both on the grid are
 * either identical or a whole step apart, which is further than this, so a guide between two snapped
 * elements always means exactly aligned.
 *
 * That is as far as the guarantee goes, and it is worth being precise about. It does not extend to
 * the whole document, because an element can legitimately sit off the grid: Alt frees a drag from it,
 * and FINE_NUDGE_STEP is 0.005, which is not a multiple of SNAP_STEP. So a snapped element dragged
 * next to a neighbour nudged one fine step off 0.5 is 0.005 away, inside this tolerance and not
 * aligned. The guide then slightly overstates the precision, which is tolerable only because guides
 * inform and never move anything.
 */
export const ALIGNMENT_TOLERANCE = SNAP_STEP / 2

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
  return Math.round(Math.min(1, Math.max(0, value)) * 1000) / 1000
}

export function snapFraction(value) {
  return toFraction(Math.round(value / SNAP_STEP) * SNAP_STEP)
}

/**
 * The centres the dragged element lines up with, as `{ x, y }`, either being null for no alignment.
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
export function findAlignmentGuides(dragged, others, tolerance = ALIGNMENT_TOLERANCE) {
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
    if (dx <= tolerance && dx < nearestX) {
      nearestX = dx
      x = other.x
    }

    const dy = Math.abs(other.y - dragged.y)
    if (dy <= tolerance && dy < nearestY) {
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

/** Where a rotation drag lands. Snapping is the default; Alt asks for whole degrees. */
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
