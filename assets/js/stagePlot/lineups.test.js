import assert from 'node:assert/strict'
import { readFile } from 'node:fs/promises'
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
import { placedEntries, suggestedRows } from '../utils/stagePlotPatch.js'
import { pdfPlotWidth, rotatedHalfExtent, stageDepthOf, toMetres } from '../utils/stagePlotScale.js'
import { LINEUPS, lineupPlacements } from './lineups.js'
import { BUILDERS } from './registry.js'

/** Each model's footprint in metres, as `npm run stage-plot-artwork` measured it. */
const MANIFEST = new URL(
  '../../../public/images/band_space/stage_plot/manifest.json',
  import.meta.url
)

const STAGE = { width: DEFAULT_STAGE_WIDTH, aspect_ratio: DEFAULT_ASPECT_RATIO }
// The front of the stage the printed « Public » bar covers.
const STAGE_FRONT =
  stageDepthOf(STAGE) -
  (PDF_FRONT_BAR_MM * DEFAULT_STAGE_WIDTH) / pdfPlotWidth(DEFAULT_ASPECT_RATIO)

const lineupNamed = (key) => LINEUPS.find((lineup) => lineup.key === key)

/** The box an element covers on the default stage, in metres, `top` at the back. */
function boxOf(element, footprints) {
  const centre = toMetres(element, STAGE)
  const half = rotatedHalfExtent(footprints[element.icon], element.rotation)

  return {
    left: centre.x - half.x,
    top: centre.y - half.y,
    right: centre.x + half.x,
    bottom: centre.y + half.y
  }
}

/** A message of a catalogue by its whole key, `band_space_tech_rider.` and all. */
const messageAt = (catalogue, key) =>
  key
    .split('.')
    .slice(1)
    .reduce((messages, part) => messages?.[part], catalogue)

/** The line-up placed on an empty plot as the editor does, with the rows of a patch list already typed. */
function placing(key, language, rows = {}) {
  const elements = lineupPlacements(lineupNamed(key), language).map((placement, index) => ({
    ...placement,
    id: `e${index}`
  }))
  const plot = {
    elements,
    stage: STAGE,
    rows: { inputs: [], outputs: [], backline: [], ...rows },
    iconsBySlug: {},
    language
  }

  return suggestedRows(placedEntries(elements, plot), plot)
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

  it('lays every element inside the default stage, clear of the audience bar and of the others', async () => {
    const { footprints } = JSON.parse(await readFile(MANIFEST, 'utf8'))

    for (const { key, elements } of LINEUPS) {
      const boxes = elements.map((element) => boxOf(element, footprints))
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

    assert.deepEqual(channelsAndNames(added.inputs), [
      [1, 'KICK IN'],
      [2, 'KICK OUT'],
      [3, 'SNARE TOP'],
      [4, 'HI-HAT'],
      [5, 'TOM 1'],
      [6, 'TOM 2'],
      [7, 'FLOOR TOM'],
      [8, 'OH'],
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
    assert.deepEqual(
      added.backline.map((row) => [row.name, row.quantity]),
      [
        ['Grosse caisse 22" et sa pédale', 1],
        ['Caisse claire 14" et son pied', 1],
        ['Charleston et son pied', 1],
        ['Toms 10", 12" et 16"', 1],
        ['Pieds de cymbale perche', 2],
        ['Tapis de batterie', 1],
        ['Siège de batterie', 1],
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
