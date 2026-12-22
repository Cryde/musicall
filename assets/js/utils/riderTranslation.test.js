import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { describe, it } from 'node:test'
import { LINEUPS } from '../stagePlot/lineups.js'
import { ICONS as MODELS } from '../stagePlot/testCatalogue.js'
import { placedLineup, STAGE } from '../stagePlot/testLineup.js'
import { riderTranslations } from './riderTranslation.js'
import { withLabelSides } from './stagePlotLabels.js'
import { catalogueName } from './stagePlotNames.js'

/** The catalogue with a name of its own in each language for every model. */
const ICONS = Object.fromEntries(
  Object.entries(MODELS).map(([slug, icon]) => {
    const labels = icon.document_labels ?? { fr: `${slug} (fr)`, en: `${slug} (en)` }

    return [slug, { ...icon, label: labels.fr, document_labels: labels }]
  })
)
ICONS.riser.size_ranges = { width: { min: 1, max: 12 }, depth: { min: 1, max: 12 } }

const element = (id, icon, label, more = {}) => ({
  id,
  icon,
  x: 0.5,
  y: 0.4,
  rotation: 0,
  label,
  ...more
})

const plotSection = (elements, more = {}, id = 'plot') => ({
  id,
  type: 'stage_plot',
  content: { version: 1, stage: STAGE, elements, legend: [], ...more }
})

/** A row of either list, tied to no element until `more` says so. */
const row = (id, name, more = {}) => ({
  id,
  name,
  microphone: null,
  stand: null,
  monitor_type: null,
  element_id: null,
  suggestion: null,
  ...more
})

const patchSection = ({ inputs = [], outputs = [] }) => ({
  id: 'patch',
  type: 'patch_list',
  content: null,
  patch_list: { inputs, outputs }
})

const backlineSection = (rows) => ({
  id: 'backline',
  type: 'backline',
  content: null,
  backline: { rows }
})

const riderIn = (language, ...items) => ({ language, items })
const intoEnglish = (...items) => riderTranslations(riderIn('fr', ...items), ICONS, 'en')

/** A rider holding `lineup`, its labels and its rows as the editor writes them in `language`. */
function lineupRider(lineup, language) {
  const { elements, groups, rows } = placedLineup(lineup, language, { iconsBySlug: ICONS })
  const labelled = elements.map((placed) => ({
    ...placed,
    label: placed.label ?? catalogueName(ICONS[placed.icon], language)
  }))
  const plot = withLabelSides({ stage: STAGE, elements: labelled, groups, legend: [] }, ICONS)
  const withIds = (list) => rows[list].map((line, index) => ({ ...line, id: `${list}-${index}` }))

  return riderIn(
    language,
    { id: 'plot', type: 'stage_plot', content: plot },
    patchSection({ inputs: withIds('inputs'), outputs: withIds('outputs') }),
    backlineSection(withIds('backline'))
  )
}

/** `rider` once its translations are applied, as the server writes them in the copy. */
function translatedRider(rider, language) {
  const translations = riderTranslations(rider, ICONS, language)
  const applied = (entries, changes) =>
    entries.map((entry) => ({ ...entry, ...changes.find(({ id }) => id === entry.id) }))
  const [plot, patch, backline] = rider.items
  const [labels] = translations.stage_plots

  return riderIn(
    language,
    {
      ...plot,
      content: {
        ...plot.content,
        elements: applied(plot.content.elements, labels.elements),
        groups: applied(plot.content.groups, labels.groups)
      }
    },
    patchSection({
      inputs: applied(patch.patch_list.inputs, translations.patch_rows),
      outputs: applied(patch.patch_list.outputs, translations.patch_rows)
    }),
    backlineSection(applied(backline.backline.rows, translations.backline_rows))
  )
}

/** The rider and the payload TechRiderDuplicateTranslationTest sends, so the two sides cannot drift. */
const SHARED = JSON.parse(
  readFileSync(
    new URL('../../../tests/Fixtures/TechRider/duplicate-into-english.json', import.meta.url)
  )
)

describe('riderTranslations', () => {
  it('writes the payload the server is tested with', () => {
    const named = (slug, fr, en) => ({ [slug]: { ...ICONS[slug], document_labels: { fr, en } } })
    const icons = {
      ...ICONS,
      ...named('kick_drum', 'Grosse caisse', 'Kick drum'),
      ...named('snare_drum', 'Caisse claire sur pied', 'Snare on stand')
    }

    assert.deepEqual(riderTranslations(SHARED.rider, icons, 'en'), SHARED.translations)
  })

  it('turns every line-up into the one the editor places in the other language, both ways', () => {
    for (const lineup of LINEUPS) {
      const [french, english] = [lineupRider(lineup, 'fr'), lineupRider(lineup, 'en')]

      assert.deepEqual(translatedRider(french, 'en'), english, lineup.key)
      assert.deepEqual(translatedRider(english, 'fr'), french, lineup.key)
    }
  })

  it('translates a label only while it is exactly the one the app wrote', () => {
    const { stage_plots: plots } = intoEnglish(
      plotSection([
        element('mine', 'cajon', 'Cajon de Léa', { x: 0.2 }),
        element('placed', 'cajon', 'cajon (fr)', { x: 0.5, label_side: 'below' }),
        element('unlabelled', 'cajon', null, { x: 0.8 }),
        // Another icon's name, so the band wrote it.
        element('borrowed', 'cajon', 'Retour 1', { y: 0.8 })
      ])
    )

    assert.deepEqual(
      plots[0].elements.filter((changes) => 'label' in changes),
      [{ id: 'placed', label: 'cajon (en)' }]
    )
  })

  it('translates the group of a kit and the legend, not the ones the band named', () => {
    const members = (group, y) => [
      element(`${group}-1`, 'cajon', null, { group, x: 0.3, y }),
      element(`${group}-2`, 'cajon', null, { group, x: 0.6, y })
    ]
    const { stage_plots: plots } = intoEnglish(
      plotSection([...members('kit', 0.2), ...members('own', 0.7)], {
        groups: [
          { id: 'kit', label: 'Batterie', label_side: 'below' },
          { id: 'own', label: 'Percus de Tom', label_side: 'below' }
        ],
        legend: [
          { icon: 'cajon', label: 'Prise 16A' },
          { icon: 'cajon', label: 'cajon (fr)' },
          { icon: 'cajon', label: null }
        ]
      })
    )

    assert.deepEqual(plots, [
      {
        item_id: 'plot',
        elements: [],
        groups: [{ id: 'kit', label: 'Drum kit' }],
        legend: [{ index: 1, label: 'cajon (en)' }]
      }
    ])
  })

  it('moves the label of a neighbour a longer translation would cover', () => {
    const stored = withLabelSides(
      {
        stage: STAGE,
        elements: [
          element('app', 'vocal_mic', 'Chœurs', { x: 0.4 }),
          element('band', 'vocal_mic', 'Chant de Léa et Tom', { x: 0.5 })
        ]
      },
      ICONS
    )
    assert.deepEqual(
      stored.elements.map((placed) => placed.label_side),
      ['below', 'below']
    )

    assert.deepEqual(intoEnglish(plotSection(stored.elements)).stage_plots[0].elements, [
      { id: 'app', label: 'Backing vocal' },
      { id: 'band', label_side: 'above' }
    ])
  })

  it('translates the sizes a line names, and the name it had before it named them', () => {
    const { backline_rows: rows } = intoEnglish(
      plotSection([
        element('kick', 'kick_drum', null, { x: 0.3 }),
        element('riser', 'riser', null, { x: 0.7, width: 2.5, depth: 1.5 })
      ]),
      backlineSection([
        row('old', 'Praticable', { element_id: 'riser', suggestion: 'riser' }),
        row('sized', 'Praticable 2,5 × 1,5 m', { element_id: 'riser', suggestion: 'riser' }),
        // Another size than its element's: the band's word.
        row('edited', 'Praticable 3 × 2 m', { element_id: 'riser', suggestion: 'riser' }),
        // Gear is never numbered, so this is the band's too.
        row('numbered', 'Praticable 2', { element_id: 'riser', suggestion: 'riser' }),
        row('unlinked', 'Praticable 2,5 × 1,5 m')
      ])
    )

    assert.deepEqual(rows, [
      { id: 'old', name: 'Riser' },
      { id: 'sized', name: 'Riser 2.5 × 1.5 m' }
    ])
  })

  it('reads back the number that tells two rows of one name apart', () => {
    const wedge = (id, label) => element(id, 'wedge_monitor', label)
    const output = (id, name, elementId) =>
      row(id, name, { element_id: elementId, suggestion: 'monitor' })
    const { patch_rows: rows } = intoEnglish(
      plotSection([wedge('a', null), wedge('b', 'Retour 2'), wedge('c', 'Retour chant')]),
      patchSection({
        outputs: [
          output('plain', 'RETOUR', 'a'),
          output('numbered', 'RETOUR 3', 'a'),
          output('named', 'RETOUR 2', 'b'),
          output('named-twice', 'RETOUR 2 2', 'b'),
          // The element was renamed after its row was named.
          output('before-its-label', 'RETOUR 4', 'c'),
          output('band', 'RETOUR CHANT', 'c'),
          output('typed', 'RETOUR 3 BIS', 'a')
        ]
      })
    )

    assert.deepEqual(rows, [
      { id: 'plain', name: 'MON' },
      { id: 'numbered', name: 'MON 3' },
      { id: 'named', name: 'MON 2' },
      { id: 'named-twice', name: 'MON 2 2' },
      { id: 'before-its-label', name: 'MON 4' }
    ])
  })

  it("translates what was picked from the patch list's own lists, on a row added by hand too", () => {
    const { patch_rows: rows } = intoEnglish(
      patchSection({
        inputs: [
          row('picked', 'Banjo de Tom', { microphone: 'DI active', stand: 'Grand pied perche' }),
          row('typed', 'Kazoo', { microphone: 'SM57', stand: 'Pied du groupe' })
        ],
        outputs: [
          row('monitor', 'Léa', { monitor_type: 'In-ear HF stéréo' }),
          row('same', 'Tom', { monitor_type: 'Wedge 15"' })
        ]
      })
    )

    assert.deepEqual(rows, [
      { id: 'picked', microphone: 'Active DI', stand: 'Tall boom stand' },
      { id: 'monitor', monitor_type: 'Wireless in-ear, stereo' }
    ])
  })

  it('lists nothing in the language the rider is already in', () => {
    assert.deepEqual(riderTranslations(lineupRider(LINEUPS[0], 'fr'), ICONS, 'fr'), {
      stage_plots: [],
      patch_rows: [],
      backline_rows: []
    })
  })

  it('reads a plot whose lists were stored as null, which the server accepts', () => {
    const plot = { stage: null, groups: null, legend: null }

    assert.deepEqual(intoEnglish(plotSection([element('e', 'cajon', 'cajon (fr)')], plot)), {
      stage_plots: [
        {
          item_id: 'plot',
          elements: [{ id: 'e', label: 'cajon (en)', label_side: 'below' }],
          groups: [],
          legend: []
        }
      ],
      patch_rows: [],
      backline_rows: []
    })
    assert.deepEqual(intoEnglish(plotSection(null)), {
      stage_plots: [],
      patch_rows: [],
      backline_rows: []
    })
  })

  it('reads a plot never saved, and one saved before it had a stage, groups or a legend', () => {
    const { stage_plots: plots } = intoEnglish(
      { id: 'empty', type: 'stage_plot', content: null },
      {
        id: 'old',
        type: 'stage_plot',
        content: { elements: [element('e', 'cajon', 'cajon (fr)')] }
      }
    )

    assert.deepEqual(plots, [
      {
        item_id: 'old',
        elements: [{ id: 'e', label: 'cajon (en)', label_side: 'below' }],
        groups: [],
        legend: []
      }
    ])
  })
})
