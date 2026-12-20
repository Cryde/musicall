import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import * as THREE from 'three'
import { duplicatePlacements } from '../utils/stagePlotDrag.js'
import { selectionBox } from '../utils/stagePlotMeasurements.js'
import { placedEntries, ROW_LISTS, suggestedRows, suggestionsFor } from '../utils/stagePlotPatch.js'
import { rowMatcher } from '../utils/stagePlotRowSections.js'
import { rotated, stageDepthOf, toMetres } from '../utils/stagePlotScale.js'
import { isKitTile, KITS, tilePlacement } from './kits.js'
import { modelValues } from './properties.js'
import { BUILDERS } from './registry.js'
import { ICONS } from './testCatalogue.js'

// 10 m by 5 m.
const STAGE = { width: 10, aspect_ratio: 2 }
const MIDDLE = { x: 0.5, y: 0.5 }

const place = (slug, point = MIDDLE, stage = STAGE, language = 'fr', overrides = {}) =>
  tilePlacement(slug, point, overrides, { stage, iconsBySlug: ICONS, language })

/** What a piece is placed as: its model, its version, its properties, its turn, a rug's size. */
const shapeOf = ({ icon, variant, props, rotation, width, depth }) => [
  icon,
  variant ?? null,
  props ?? {},
  rotation,
  ...(width === undefined ? [] : [width, depth])
]

/** The box a piece covers on the stage, in metres. */
const boxOf = (piece, stage = STAGE) => selectionBox([piece], ICONS, stage)

/**
 * Where a model's drum or stand is from the centre of its footprint, as the 3D view and the pictures
 * centre it: its builder's origin, which moved with the group it centred if it has one. Without its
 * finish, which only dresses the shells and draws a canvas for wood.
 */
function anchorOf({ icon, variant, props }) {
  const { finish: _finish, ...sizes } = props ?? {}
  const root = new THREE.Group()
  BUILDERS[icon](root, { variant: variant ?? null, values: modelValues(icon, variant, sizes) })
  root.updateMatrixWorld(true)
  const [only] = root.children
  const origin = root.children.length === 1 && !only.isMesh ? only.position : new THREE.Vector3()
  const centre = new THREE.Box3().setFromObject(root).getCenter(new THREE.Vector3())

  return { x: origin.x - centre.x, y: origin.z - centre.z }
}

const plotOf = (elements, language = 'fr', rows = { inputs: [], outputs: [], backline: [] }) => ({
  elements,
  stage: STAGE,
  rows,
  iconsBySlug: ICONS,
  language
})

/** The kit placed on an empty plot as the editor does: its pieces grouped, the inputs it ticks. */
function placed(slug, language = 'fr') {
  const tickedInputs = new Map()
  const elements = place(slug, MIDDLE, STAGE, language).elements.map(
    ({ ticked, ...piece }, index) => {
      if (ticked) tickedInputs.set(`p${index}`, ticked)

      return { ...piece, id: `p${index}`, group: 'kit' }
    }
  )

  return { elements, tickedInputs }
}

/** The rows placing the kit proposes. */
function placing(slug, language = 'fr') {
  const { elements, tickedInputs } = placed(slug, language)
  const plot = plotOf(elements, language)

  return suggestedRows(placedEntries(elements, plot, ROW_LISTS, tickedInputs), plot)
}

/** The inputs a patch list created after the kit was placed proposes, from what the plot stores. */
function laterList(slug) {
  const { elements } = placed(slug)
  const plot = plotOf(elements)

  return suggestedRows(placedEntries(elements, plot, ['inputs']), plot).inputs
}

/** A row as `[channel, name, piece, suggestion]`, the piece by its place in the kit. */
const inputRow = (row) => [row.channel, row.name, row.element_id, row.suggestion]
const lineRow = (row) => [row.name, row.element_id]

describe('the kit tiles (#1538)', () => {
  it('place their pieces for the three acoustic kits only', () => {
    assert.deepEqual(
      ['drum_kit', 'drum_kit_jazz', 'drum_kit_double', 'drum_kit_electronic', 'kick_drum'].map(
        isKitTile
      ),
      [true, true, true, false, false]
    )
  })

  it('places any other tile as its model, with the overrides of a line-up', () => {
    const point = { x: 0.2, y: 0.6 }

    assert.deepEqual(place('vocal_mic', point, STAGE, 'fr', { rotation: 90, label: 'Chant' }), {
      group: null,
      elements: [{ icon: 'vocal_mic', x: 0.2, y: 0.6, rotation: 90, label: 'Chant' }]
    })
    assert.deepEqual(place('vocal_mic', point).elements, [
      { icon: 'vocal_mic', x: 0.2, y: 0.6, rotation: 0 }
    ])
  })

  it('names the group after the tile, in the language of the rider', () => {
    assert.equal(place('drum_kit').group, 'Batterie')
    assert.equal(place('drum_kit_jazz', MIDDLE, STAGE, 'en').group, '4-piece jazz kit')
  })

  it("turns a line-up's kit whole, its group named with the line-up's label", () => {
    const centre = toMetres(MIDDLE, STAGE)
    const straight = place('drum_kit').elements
    const turned = place('drum_kit', MIDDLE, STAGE, 'fr', { rotation: 90, label: 'Batterie Paul' })

    assert.equal(turned.group, 'Batterie Paul')
    turned.elements.forEach((piece, index) => {
      const before = toMetres(straight[index], STAGE)
      const arm = rotated({ x: before.x - centre.x, y: before.y - centre.y }, 90)
      const at = toMetres(piece, STAGE)
      const off = Math.hypot(at.x - centre.x - arm.x, at.y - centre.y - arm.y)

      assert.ok(off <= 0.002, `${piece.icon} #${index}: ${off.toFixed(3)} m off`)
      assert.equal(piece.rotation, (straight[index].rotation + 90) % 360)
    })
  })

  it('places « Batterie » with its versions and properties, its defaults left out', () => {
    assert.deepEqual(place('drum_kit').elements.map(shapeOf), [
      ['kick_drum', 'two_toms', {}, 0],
      ['snare_drum', null, {}, 0],
      ['hi_hat', null, {}, 0],
      ['floor_tom', null, {}, 0],
      ['cymbal_boom', null, { diameter: 18, type: 'crash' }, 300],
      ['cymbal_boom', null, {}, 40],
      ['drum_stool', null, {}, 0],
      ['drum_rug', null, {}, 0, 2, 1.8],
      ['overhead_mic', null, {}, 27],
      ['overhead_mic', null, {}, 333]
    ])
  })

  it('places « Batterie jazz 4 fûts » in natural wood, its 18" kick carrying one tom', () => {
    const wood = 'natural_wood'

    assert.deepEqual(place('drum_kit_jazz').elements.map(shapeOf), [
      ['kick_drum', 'one_tom', { depth: 14, diameter: 18, finish: wood }, 0],
      ['snare_drum', null, { finish: wood }, 0],
      ['hi_hat', null, {}, 0],
      ['floor_tom', null, { depth: 14, diameter: 14, finish: wood }, 0],
      ['cymbal_boom', null, {}, 50],
      ['cymbal_boom', null, { diameter: 16, type: 'crash' }, 300],
      ['drum_stool', null, {}, 0],
      ['drum_rug', null, {}, 0, 1.8, 1.6],
      ['overhead_mic', null, {}, 27],
      ['overhead_mic', null, {}, 333]
    ])
  })

  it('places « Batterie double grosse caisse » in black, a tom on each kick', () => {
    const black = { finish: 'black' }

    assert.deepEqual(place('drum_kit_double').elements.map(shapeOf), [
      ['kick_drum', 'one_tom', black, 0],
      ['kick_drum', 'one_tom', { ...black, tom_1_depth: 9, tom_1_diameter: 13 }, 0],
      ['snare_drum', null, { depth: 6.5, ...black }, 0],
      ['hi_hat', null, {}, 0],
      ['floor_tom', null, black, 0],
      ['floor_tom', null, { diameter: 18, ...black }, 0],
      ['cymbal_boom', null, { diameter: 18, type: 'crash' }, 295],
      ['cymbal_boom', null, { diameter: 18, type: 'crash' }, 30],
      ['cymbal_boom', null, { diameter: 18, type: 'china' }, 325],
      ['cymbal_boom', null, { diameter: 22 }, 50],
      ['drum_stool', null, {}, 0],
      ['drum_rug', null, {}, 0, 2.4, 2.1],
      ['overhead_mic', null, {}, 30],
      ['overhead_mic', null, {}, 330]
    ])
  })

  // Within 3 cm: a cymbal of another size than its stand's default is centred a little apart in 3D.
  it('stands each drum and each stand where its kit puts it, as its model draws it', () => {
    const centre = toMetres(MIDDLE, STAGE)

    for (const slug of Object.keys(KITS)) {
      place(slug).elements.forEach((piece, index) => {
        const { at } = KITS[slug][index]
        const anchor = rotated(
          piece.icon === 'drum_rug' ? { x: 0, y: 0 } : anchorOf(piece),
          piece.rotation
        )
        const element = toMetres(piece, STAGE)
        const off = Math.hypot(
          element.x + anchor.x - centre.x - at.x,
          element.y + anchor.y - centre.y - at.y
        )

        assert.ok(off <= 0.03, `${slug} #${index} ${piece.icon}: ${off.toFixed(3)} m off`)
      })
    }
  })

  it('moves a kit dropped at an edge inside the stage, its layout kept', () => {
    const tolerance = 0.002
    for (const slug of Object.keys(KITS)) {
      const middle = place(slug).elements.map((piece) => toMetres(piece, STAGE))
      for (const point of [
        { x: 0, y: 0 },
        { x: 1, y: 1 },
        { x: 0, y: 1 },
        { x: 1, y: 0.5 }
      ]) {
        const pieces = place(slug, point).elements
        const first = toMetres(pieces[0], STAGE)
        const shift = { x: first.x - middle[0].x, y: first.y - middle[0].y }
        pieces.forEach((piece, index) => {
          const box = boxOf(piece)
          const where = `${slug} at ${point.x},${point.y}: ${piece.icon} #${index}`
          assert.ok(box.left >= -tolerance && box.back >= -tolerance, `${where} leaves the stage`)
          assert.ok(box.right <= 10 + tolerance, `${where} leaves the stage`)
          assert.ok(box.front <= stageDepthOf(STAGE) + tolerance, `${where} leaves the stage`)
          const metres = toMetres(piece, STAGE)
          assert.ok(Math.abs(metres.x - middle[index].x - shift.x) <= tolerance, where)
          assert.ok(Math.abs(metres.y - middle[index].y - shift.y) <= tolerance, where)
        })
      }
    }
  })

  it('centres a kit on a stage too small for it', () => {
    const stage = { width: 2, aspect_ratio: 1 }
    const box = selectionBox(place('drum_kit_double', { x: 0, y: 1 }, stage).elements, ICONS, stage)

    assert.ok(Math.abs((box.left + box.right) / 2 - 1) <= 0.002)
    assert.ok(Math.abs((box.back + box.front) / 2 - 1) <= 0.002)
  })
})

describe("a kit's rows (#1538)", () => {
  it('proposes the inputs of « Batterie » on their pieces, in the order of the kit', () => {
    const added = placing('drum_kit')

    // The kick is p0, the snare p1, the hi-hat p2, the floor tom p3, the overheads p8 and p9.
    assert.deepEqual(added.inputs.map(inputRow), [
      [1, 'KICK IN', 'p0', 'kick-in'],
      [2, 'KICK OUT', 'p0', 'kick-out'],
      [3, 'SNARE TOP', 'p1', 'snare-top'],
      [4, 'HI-HAT', 'p2', 'hi-hat'],
      [5, 'TOM 1', 'p0', 'tom-1'],
      [6, 'TOM 2', 'p0', 'tom-2'],
      [7, 'FLOOR TOM', 'p3', 'floor-tom'],
      [8, 'OH L', 'p9', 'oh'],
      [9, 'OH R', 'p8', 'oh']
    ])
    assert.deepEqual(
      added.inputs
        .slice(-2)
        .map((row) => [row.stereo, row.microphone, row.stand, row.phantom_power]),
      [
        [false, 'KM 184', 'Grand pied perche', true],
        [false, 'KM 184', 'Grand pied perche', true]
      ]
    )
  })

  it("proposes each piece's own backline lines, sized as it is", () => {
    assert.deepEqual(placing('drum_kit').backline.map(lineRow), [
      ['Grosse caisse 22" × 18" et sa pédale', 'p0'],
      ['Toms 10" × 7" et 12" × 8"', 'p0'],
      ['Caisse claire 14" × 5,5" et son pied', 'p1'],
      ['Charleston 14" et son pied', 'p2'],
      ['Tom basse 16" × 16"', 'p3'],
      ['Pied de cymbale perche', 'p4'],
      ['Pied de cymbale perche', 'p5'],
      ['Siège de batterie', 'p6'],
      ['Tapis de batterie 2 × 1,8 m', 'p7']
    ])
  })

  it('ticks only the inputs the jazz kit ticks', () => {
    const added = placing('drum_kit_jazz')

    assert.deepEqual(added.inputs.map(inputRow), [
      [1, 'KICK OUT', 'p0', 'kick-out'],
      [2, 'SNARE TOP', 'p1', 'snare-top'],
      [3, 'OH L', 'p9', 'oh'],
      [4, 'OH R', 'p8', 'oh']
    ])
    assert.deepEqual(added.backline.map(lineRow), [
      ['Grosse caisse 18" × 14" et sa pédale', 'p0'],
      ['Tom 12" × 8"', 'p0'],
      ['Caisse claire 14" × 5,5" et son pied', 'p1'],
      ['Charleston 14" et son pied', 'p2'],
      ['Tom basse 14" × 14"', 'p3'],
      ['Pied de cymbale perche', 'p4'],
      ['Pied de cymbale perche', 'p5'],
      ['Siège de batterie', 'p6'],
      ['Tapis de batterie 1,8 × 1,6 m', 'p7']
    ])
  })

  // The kick at the audience's left is p1, the toms numbered from the drummer's left: p0's 12" first.
  it("tells the double kit's kicks by side and numbers its toms, none twice", () => {
    const added = placing('drum_kit_double')

    assert.deepEqual(added.inputs.map(inputRow), [
      [1, 'KICK IN L', 'p1', 'kick-in'],
      [2, 'KICK IN R', 'p0', 'kick-in'],
      [3, 'SNARE TOP', 'p2', 'snare-top'],
      [4, 'HI-HAT', 'p3', 'hi-hat'],
      [5, 'TOM 1', 'p0', 'tom-1'],
      [6, 'TOM 2', 'p1', 'tom-1'],
      [7, 'FLOOR TOM 1', 'p4', 'floor-tom'],
      [8, 'FLOOR TOM 2', 'p5', 'floor-tom'],
      [9, 'OH L', 'p13', 'oh'],
      [10, 'OH R', 'p12', 'oh']
    ])
    assert.deepEqual(added.backline.map(lineRow), [
      ['Grosse caisse 22" × 18" et sa pédale', 'p0'],
      ['Tom 12" × 8"', 'p0'],
      ['Grosse caisse 22" × 18" et sa pédale', 'p1'],
      ['Tom 13" × 9"', 'p1'],
      ['Caisse claire 14" × 6,5" et son pied', 'p2'],
      ['Charleston 14" et son pied', 'p3'],
      ['Tom basse 16" × 16"', 'p4'],
      ['Tom basse 18" × 16"', 'p5'],
      ['Pied de cymbale perche', 'p6'],
      ['Pied de cymbale perche', 'p7'],
      ['Pied de cymbale perche', 'p8'],
      ['Pied de cymbale perche', 'p9'],
      ['Siège de batterie', 'p10'],
      ['Tapis de batterie 2,4 × 2,1 m', 'p11']
    ])
  })

  it("leaves the kit's unticked inputs unticked: the snare's bottom, the ride", () => {
    const names = placing('drum_kit').inputs.map((row) => row.name)

    assert.ok(!names.includes('SNARE BOTTOM') && !names.includes('RIDE'))
  })

  it("offers the ride's stand its RIDE, unticked, and the overhead its side, in their panels", () => {
    const { elements } = placed('drum_kit')
    const inputsOf = (element) =>
      suggestionsFor(element, ICONS, STAGE, 'fr', elements)
        .filter((suggestion) => suggestion.list === 'inputs')
        .map((suggestion) => [suggestion.key, suggestion.name, suggestion.checked])

    assert.deepEqual(inputsOf(elements[5]), [['ride', 'RIDE', false]])
    assert.deepEqual(inputsOf(elements[4]), [])
    assert.deepEqual(inputsOf(elements[9]), [['oh', 'OH L', true]])
  })

  it("proposes to a list created later the kit's names and order, each piece's own inputs", () => {
    assert.deepEqual(laterList('drum_kit').map(inputRow), placing('drum_kit').inputs.map(inputRow))
    assert.deepEqual(
      laterList('drum_kit_double').map((row) => [row.name, row.element_id]),
      [
        ['KICK IN L', 'p1'],
        ['KICK IN R', 'p0'],
        ['KICK OUT L', 'p1'],
        ['KICK OUT R', 'p0'],
        ['SNARE TOP', 'p2'],
        ['HI-HAT', 'p3'],
        ['TOM 1', 'p0'],
        ['TOM 2', 'p1'],
        ['FLOOR TOM 1', 'p4'],
        ['FLOOR TOM 2', 'p5'],
        ['OH L', 'p13'],
        ['OH R', 'p12']
      ]
    )
  })

  it('proposes the rows of a duplicated kit in the order of the kit, after the first', () => {
    const { elements, tickedInputs } = placed('drum_kit')
    const plot = plotOf(elements)
    const rows = suggestedRows(placedEntries(elements, plot, ROW_LISTS, tickedInputs), plot)
    const places = new Map(
      duplicatePlacements(elements, STAGE, false).map((spot) => [spot.id, spot])
    )
    const copies = elements.map((element) => ({
      ...element,
      ...places.get(element.id),
      id: `copy-${element.id}`,
      group: 'copy'
    }))
    const withCopies = plotOf([...elements, ...copies], 'fr', rows)

    assert.deepEqual(
      suggestedRows(placedEntries(copies, withCopies), withCopies).inputs.map(inputRow),
      [
        [10, 'KICK IN 2', 'copy-p0', 'kick-in'],
        [11, 'KICK OUT 2', 'copy-p0', 'kick-out'],
        [12, 'SNARE TOP 2', 'copy-p1', 'snare-top'],
        [13, 'HI-HAT 2', 'copy-p2', 'hi-hat'],
        [14, 'TOM 1 2', 'copy-p0', 'tom-1'],
        [15, 'TOM 2 2', 'copy-p0', 'tom-2'],
        [16, 'FLOOR TOM 2', 'copy-p3', 'floor-tom'],
        [17, 'OH L 2', 'copy-p9', 'oh'],
        [18, 'OH R 2', 'copy-p8', 'oh']
      ]
    )
  })

  it('writes the lines of an English rider in English', () => {
    assert.deepEqual(
      placing('drum_kit', 'en')
        .backline.slice(0, 2)
        .map((row) => row.name),
      ['22" × 18" kick drum and pedal', '10" × 7" and 12" × 8" rack toms']
    )
  })

  it('links every row to its piece, so taking the floor tom off takes its rows', () => {
    const added = placing('drum_kit')
    const floorTom = rowMatcher(['p3'])

    assert.deepEqual(
      [...added.inputs, ...added.backline].filter(floorTom).map((row) => row.name),
      ['FLOOR TOM', 'Tom basse 16" × 16"']
    )
  })
})
