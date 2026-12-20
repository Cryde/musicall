import { normaliseRotation, toFraction } from '../constants/stagePlot.js'
import { offsetBy } from '../utils/stagePlotDrag.js'
import { selectionBox } from '../utils/stagePlotMeasurements.js'
import { catalogueName } from '../utils/stagePlotNames.js'
import { clamp, rotated, stageDepthOf, stageWidthOf } from '../utils/stagePlotScale.js'
import { hasProps, propsUnder } from './properties.js'
import { modelOf } from './variants.js'

// The kit tiles place pieces where they placed one model (#1538). A piece stands `at` its drum's or its
// stand's place, in metres from the kit's centre: x toward the audience's right, y toward the audience.

/** `ticked`: the inputs it starts with, when the kit ticks fewer than the piece alone would. */
const piece = (
  icon,
  x,
  y,
  { variant = null, props = {}, rotation = 0, size = null, ticked = null } = {}
) => ({ icon, at: { x, y }, variant, props, rotation, size, ticked })

const cymbal = (type, diameter) => ({ type, diameter })

/** Behind the kit, one on each side, each boom over it. */
const overheads = (x, y, rotation) => [
  piece('overhead_mic', x, y, { rotation }),
  piece('overhead_mic', -x, y, { rotation: 360 - rotation })
]

/**
 * Each kit's pieces by its slug, the drummer upstage facing the audience, right handed, the hi-hat on
 * their left. In the order placed, so the backline lines come as a backliner reads a kit.
 */
export const KITS = {
  drum_kit: [
    // The model draws 12" and 13" rack toms where the kit's own line said 10" and 12": the line wins.
    piece('kick_drum', 0, 0.23, {
      variant: 'two_toms',
      props: {
        diameter: 22,
        depth: 18,
        tom_1_diameter: 10,
        tom_1_depth: 7,
        tom_2_diameter: 12,
        tom_2_depth: 8
      }
    }),
    piece('snare_drum', 0.3, -0.11, { props: { diameter: 14, depth: 5.5 } }),
    piece('hi_hat', 0.64, -0.03, { props: { diameter: 14 } }),
    piece('floor_tom', -0.5, -0.11, { props: { diameter: 16, depth: 16 } }),
    piece('cymbal_boom', 0.62, 0.35, { rotation: 300, props: cymbal('crash', 18) }),
    piece('cymbal_boom', -0.72, 0.27, { rotation: 40, props: cymbal('ride', 20) }),
    piece('drum_stool', 0, -0.55),
    piece('drum_rug', 0, 0, { size: { width: 2, depth: 1.8 } }),
    ...overheads(0.72, -0.62, 27)
  ],
  // Its list ticks one kick mic, outside, and no hi-hat or tom mic.
  drum_kit_jazz: [
    piece('kick_drum', 0, 0.25, {
      variant: 'one_tom',
      props: {
        diameter: 18,
        depth: 14,
        tom_1_diameter: 12,
        tom_1_depth: 8,
        finish: 'natural_wood'
      },
      ticked: ['kick-out']
    }),
    piece('snare_drum', 0.2, -0.13, {
      props: { diameter: 14, depth: 5.5, finish: 'natural_wood' }
    }),
    piece('hi_hat', 0.52, -0.2, { props: { diameter: 14 }, ticked: [] }),
    piece('floor_tom', -0.42, -0.08, {
      props: { diameter: 14, depth: 14, finish: 'natural_wood' },
      ticked: []
    }),
    piece('cymbal_boom', -0.62, 0.25, { rotation: 50, props: cymbal('ride', 20) }),
    piece('cymbal_boom', 0.62, 0.3, { rotation: 300, props: cymbal('crash', 16) }),
    piece('drum_stool', 0, -0.52),
    piece('drum_rug', 0, 0, { size: { width: 1.8, depth: 1.6 } }),
    ...overheads(0.64, -0.6, 27)
  ],
  // Each kick carries its tom where the « 1 tom » version puts it, the left one a little wider than
  // the model drew it. Its list ticks one mic in each kick, none outside.
  drum_kit_double: [
    piece('kick_drum', 0.29, 0.3, {
      variant: 'one_tom',
      props: {
        diameter: 22,
        depth: 18,
        tom_1_diameter: 12,
        tom_1_depth: 8,
        finish: 'black'
      },
      ticked: ['kick-in', 'tom-1']
    }),
    piece('kick_drum', -0.29, 0.3, {
      variant: 'one_tom',
      props: {
        diameter: 22,
        depth: 18,
        tom_1_diameter: 13,
        tom_1_depth: 9,
        finish: 'black'
      },
      ticked: ['kick-in', 'tom-1']
    }),
    piece('snare_drum', 0, -0.24, { props: { diameter: 14, depth: 6.5, finish: 'black' } }),
    piece('hi_hat', 0.62, -0.18, { props: { diameter: 14 } }),
    piece('floor_tom', -0.58, -0.22, { props: { diameter: 16, depth: 16, finish: 'black' } }),
    piece('floor_tom', -0.95, -0.52, { props: { diameter: 18, depth: 16, finish: 'black' } }),
    piece('cymbal_boom', 0.88, 0.5, { rotation: 295, props: cymbal('crash', 18) }),
    piece('cymbal_boom', -0.62, 0.68, { rotation: 30, props: cymbal('crash', 18) }),
    piece('cymbal_boom', 0.92, -0.08, { rotation: 325, props: cymbal('china', 18) }),
    piece('cymbal_boom', -0.94, 0.16, { rotation: 50, props: cymbal('ride', 22) }),
    piece('drum_stool', 0, -0.66),
    piece('drum_rug', 0, 0, { size: { width: 2.4, depth: 2.1 } }),
    ...overheads(0.78, -0.86, 30)
  ]
}

/**
 * Where a piece's drum or stand is from the centre of its footprint, its element's x and y, in metres
 * at rotation 0: as its default model is drawn, which kits.test.js measures. The rug is its centre.
 */
const ANCHORS = {
  kick_drum: { x: 0, y: 0.163 },
  snare_drum: { x: 0, y: -0.027 },
  hi_hat: { x: 0, y: 0.054 },
  floor_tom: { x: 0, y: -0.039 },
  cymbal_boom: { x: -0.011, y: 0.151 },
  overhead_mic: { x: 0, y: -0.204 },
  drum_stool: { x: 0, y: -0.048 }
}

/** Whether a tile places a kit of pieces rather than one model. */
export function isKitTile(slug) {
  return Object.hasOwn(KITS, slug)
}

/** The shift along one side of the stage that keeps `[low, high]` on it, or centres it when it cannot. */
function shiftInside(low, high, length) {
  if (high - low > length) return length / 2 - (low + high) / 2

  return clamp(0, -low, length - high)
}

/**
 * A kit's pieces around `point`, the whole kit turned by `turn`, and moved inside the stage if it
 * would leave it.
 */
function kitElements(pieces, point, turn, { stage, iconsBySlug }) {
  const placed = pieces.map(({ icon, at, variant, props, rotation, size, ticked }) => {
    const turnedTo = normaliseRotation(rotation + turn)
    const spot = rotated(at, turn)
    const anchor = rotated(ANCHORS[icon] ?? { x: 0, y: 0 }, turnedTo)
    const element = {
      icon,
      ...offsetBy(point, { x: spot.x - anchor.x, y: spot.y - anchor.y }, stage),
      rotation: turnedTo,
      ...(variant ? { variant } : {}),
      ...size
    }
    // As « Propriétés » stores them: no default.
    const stored = propsUnder(modelOf(element, iconsBySlug)?.properties, props)

    return {
      ...element,
      ...(hasProps(stored) ? { props: stored } : {}),
      ...(ticked ? { ticked } : {})
    }
  })
  const box = selectionBox(placed, iconsBySlug, stage)
  const shift = {
    x: shiftInside(box.left, box.right, stageWidthOf(stage)),
    y: shiftInside(box.back, box.front, stageDepthOf(stage))
  }

  return placed.map((element) => {
    const at = offsetBy(element, shift, stage)

    return { ...element, x: toFraction(at.x), y: toFraction(at.y) }
  })
}

/**
 * What a tile places at `point`, in fractions of the stage: its model, or a kit's pieces under a
 * `group` label, the line-up's or the tile's name in the rider's language. A line-up's `rotation` turns
 * the whole kit.
 *
 * @returns {{ group: string|null, elements: object[] }}
 */
export function tilePlacement(slug, point, { rotation = 0, label = null }, context) {
  if (!isKitTile(slug)) {
    const named = label === null ? {} : { label }

    return { group: null, elements: [{ icon: slug, x: point.x, y: point.y, rotation, ...named }] }
  }

  return {
    group: label ?? catalogueName(context.iconsBySlug[slug], context.language),
    elements: kitElements(KITS[slug], point, rotation, context)
  }
}
