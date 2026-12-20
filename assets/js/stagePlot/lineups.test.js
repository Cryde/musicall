import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import {
  DEFAULT_ASPECT_RATIO,
  DEFAULT_STAGE_WIDTH,
  MAX_LABEL_LENGTH,
  PDF_FRONT_BAR_MM
} from '../constants/stagePlot.js'
import en from '../i18n/en/band_space_tech_rider.json' with { type: 'json' }
import fr from '../i18n/fr/band_space_tech_rider.json' with { type: 'json' }
import { RIDER_LANGUAGES } from '../utils/riderLanguage.js'
import { boxesOverlap } from '../utils/stagePlotLabels.js'
import { selectionBox } from '../utils/stagePlotMeasurements.js'
import { placedEntries, ROW_LISTS, suggestedRows } from '../utils/stagePlotPatch.js'
import { pdfPlotWidth, stageDepthOf } from '../utils/stagePlotScale.js'
import { tilePlacement } from './kits.js'
import { LINEUPS, lineupPlacements } from './lineups.js'
import { BUILDERS } from './registry.js'
import { ICONS } from './testCatalogue.js'

const STAGE = { width: DEFAULT_STAGE_WIDTH, aspect_ratio: DEFAULT_ASPECT_RATIO }
// The front of the stage the printed « Public » bar covers.
const STAGE_FRONT =
  stageDepthOf(STAGE) -
  (PDF_FRONT_BAR_MM * DEFAULT_STAGE_WIDTH) / pdfPlotWidth(DEFAULT_ASPECT_RATIO)

const lineupNamed = (key) => LINEUPS.find((lineup) => lineup.key === key)

/** What a line-up's element places, as the editor places it: a kit tile its pieces (#1538). */
const tileOf = ({ icon, x, y, rotation, label }, language) =>
  tilePlacement(icon, { x, y }, { rotation, label }, { stage: STAGE, iconsBySlug: ICONS, language })

/**
 * The box each element of a line-up covers on the default stage, in metres, `top` at the back: a kit's
 * pieces as one, standing on their rug by design.
 */
const lineupBoxes = (lineup) =>
  lineupPlacements(lineup, 'fr').map((placement) => {
    const { left, right, back, front } = selectionBox(
      tileOf(placement, 'fr').elements,
      ICONS,
      STAGE
    )

    return { left, right, top: back, bottom: front }
  })

/** A message of a catalogue by its whole key, `band_space_tech_rider.` and all. */
const messageAt = (catalogue, key) =>
  key
    .split('.')
    .slice(1)
    .reduce((messages, part) => messages?.[part], catalogue)

/**
 * The line-up placed on an empty plot as the editor does, its kit as grouped pieces with the inputs
 * it ticks, with the rows of a patch list already typed.
 */
function placing(key, language, rows = {}) {
  const tickedInputs = new Map()
  const elements = lineupPlacements(lineupNamed(key), language).flatMap((placement, index) => {
    const tile = tileOf(placement, language)

    return tile.elements.map(({ ticked, ...element }, part) => {
      const id = `e${index}.${part}`
      if (ticked) tickedInputs.set(id, ticked)

      return { ...element, id, ...(tile.group === null ? {} : { group: `g${index}` }) }
    })
  })
  const plot = {
    elements,
    stage: STAGE,
    rows: { inputs: [], outputs: [], backline: [], ...rows },
    iconsBySlug: ICONS,
    language
  }

  return suggestedRows(placedEntries(elements, plot, ROW_LISTS, tickedInputs), plot)
}

const channelsAndNames = (rows) => rows.map((row) => [row.channel, row.name])

describe('starter line-ups', () => {
  it('places only models of the catalogue', () => {
    const unknown = LINEUPS.flatMap(({ key, elements }) =>
      elements.filter(({ icon }) => !(icon in BUILDERS)).map(({ icon }) => `${key}: ${icon}`)
    )

    assert.deepEqual(unknown, [])
  })

  it('has its own key, and a name in each interface language', () => {
    assert.equal(new Set(LINEUPS.map(({ key }) => key)).size, LINEUPS.length)
    for (const { nameKey } of LINEUPS) {
      for (const catalogue of [fr, en]) assert.equal(typeof messageAt(catalogue, nameKey), 'string')
    }
  })

  it('lays every element inside the default stage, clear of the audience bar and of the others', () => {
    for (const lineup of LINEUPS) {
      const { key, elements } = lineup
      const boxes = lineupBoxes(lineup)
      boxes.forEach((box, index) => {
        const where = `${key}: ${elements[index].icon} #${index}`
        assert.ok(box.left >= 0 && box.right <= DEFAULT_STAGE_WIDTH, `${where} leaves the stage`)
        assert.ok(box.top >= 0 && box.bottom <= STAGE_FRONT, `${where} leaves the stage`)
        boxes.slice(index + 1).forEach((other, offset) => {
          assert.ok(!boxesOverlap(box, other), `${where} covers #${index + 1 + offset}`)
        })
      })
    }
  })

  it('writes each label in every rider language, short enough to be stored', () => {
    for (const lineup of LINEUPS) {
      for (const language of RIDER_LANGUAGES) {
        for (const { label } of lineupPlacements(lineup, language)) {
          if (label === null) continue
          assert.ok(
            label.trim() !== '' && label.length <= MAX_LABEL_LENGTH,
            `${lineup.key}: ${label}`
          )
        }
      }
    }
  })

  it('proposes the rows of « Rock 4 pièces » in the usual order, with one bass DI', () => {
    const added = placing('rock_four_piece', 'fr')

    // The kit's pieces (#1538): its stereo OH as one mic on each overhead.
    assert.deepEqual(channelsAndNames(added.inputs), [
      [1, 'KICK IN'],
      [2, 'KICK OUT'],
      [3, 'SNARE TOP'],
      [4, 'HI-HAT'],
      [5, 'TOM 1'],
      [6, 'TOM 2'],
      [7, 'FLOOR TOM'],
      [8, 'OH L'],
      [9, 'OH R'],
      [10, 'BASS DI'],
      [11, 'GTR AMP'],
      [12, 'LEAD VOX'],
      [13, 'BACK VOX'],
      [14, 'BACK VOX 2']
    ])
    assert.deepEqual(channelsAndNames(added.outputs), [
      [1, 'RETOUR 1'],
      [2, 'RETOUR 2'],
      [3, 'RETOUR 3']
    ])
    // Each piece's own line, sized as the kit sizes it.
    assert.deepEqual(
      added.backline.map((row) => [row.name, row.quantity]),
      [
        ['Grosse caisse 22" × 18" et sa pédale', 1],
        ['Toms 10" × 7" et 12" × 8"', 1],
        ['Caisse claire 14" × 5,5" et son pied', 1],
        ['Charleston 14" et son pied', 1],
        ['Tom basse 16" × 16"', 1],
        ['Pied de cymbale perche', 1],
        ['Pied de cymbale perche', 1],
        ['Siège de batterie', 1],
        ['Tapis de batterie 2 × 1,8 m', 1],
        ['Stand basse', 1],
        ['Ampli basse, tête et baffle', 1],
        ['Stand guitare', 1],
        ['Ampli guitare', 1]
      ]
    )
  })

  it('names the voices and the mixes of an English rider by the same rules', () => {
    const added = placing('rock_four_piece', 'en')

    assert.deepEqual(
      added.inputs.slice(-3).map((row) => row.name),
      ['LEAD VOX', 'BACK VOX', 'BACK VOX 2']
    )
    assert.deepEqual(
      added.outputs.map((row) => row.name),
      ['MON 1', 'MON 2', 'MON 3']
    )
  })

  it('numbers its rows after the channels already taken', () => {
    const added = placing('solo_voice_guitar', 'fr', {
      inputs: [{ channel: 1, stereo: false, name: 'CLICK' }]
    })

    assert.deepEqual(channelsAndNames(added.inputs), [
      [2, 'AC GTR DI'],
      [3, 'VOX']
    ])
  })
})
