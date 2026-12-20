import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { PATCH_DIRECTIONS } from './patchListTabs.js'
import {
  contextFor,
  linkedRow,
  placedEntries,
  placedSuggestions,
  renamedLines,
  suggestedRows,
  suggestionsFor,
  versionRows
} from './stagePlotPatch.js'

// 10 m by 5 m, so a tenth of the width is a metre and a fifth of the depth is a metre.
const STAGE = { width: 10, aspect_ratio: 2 }
const ICON_LABELS = {
  drum_kit: 'Batterie',
  electric_guitar: 'Guitare électrique',
  guitar_amp: 'Ampli guitare',
  bass_guitar: 'Basse',
  bass_amp: 'Ampli basse',
  vocal_mic: 'Micro chant',
  di_box: 'Boîte de DI',
  instrument_mic: 'Micro instrument',
  kick_drum: 'Grosse caisse',
  drum_stool: 'Siège de batterie',
  drum_rug: 'Tapis de batterie',
  wedge_monitor: 'Retour de scène'
}

const RUG_SIZES = { width: { min: 1, max: 6 }, depth: { min: 1, max: 6 } }
const RISER_SIZES = { width: { min: 0.5, max: 12 }, depth: { min: 0.5, max: 12 } }

const ICONS = {
  ...Object.fromEntries(
    Object.entries(ICON_LABELS).map(([slug, label]) => [slug, { slug, label }])
  ),
  drum_rug: {
    slug: 'drum_rug',
    label: 'Tapis de batterie',
    footprint_width: 2,
    footprint_depth: 1.8,
    is_resizable: true,
    size_ranges: RUG_SIZES
  }
}

// The drums' properties, as TechRiderStagePlotIcon::properties() serves them (#1537).
const inches = (name, part, value, [min, max]) => ({
  name,
  part,
  kind: 'number',
  default: value,
  unit: 'inch',
  min,
  max,
  step: 0.5
})
const drumSize = (part, [diameter, depth], diameters, depths) => {
  const prefix = part ? `${part}_` : ''

  return [
    inches(`${prefix}diameter`, part, diameter, diameters),
    inches(`${prefix}depth`, part, depth, depths)
  ]
}
const FINISH = {
  name: 'finish',
  part: null,
  kind: 'choice',
  default: null,
  values: ['black', 'white', 'silver', 'red', 'blue', 'green', 'natural_wood', 'dark_wood']
}
const TOM = [
  [6, 16],
  [5, 14]
]
const KICK_SHELL = drumSize(null, [22, 18], [16, 28], [10, 24])
const ONE_TOM = [...KICK_SHELL, ...drumSize('tom_1', [12, 8], ...TOM), FINISH]
const TWO_TOMS = [
  ...KICK_SHELL,
  ...drumSize('tom_1', [10, 7], ...TOM),
  ...drumSize('tom_2', [12, 8], ...TOM),
  FINISH
]
const DRUM_ICONS = {
  kick_drum: {
    slug: 'kick_drum',
    label: 'Grosse caisse',
    properties: [...KICK_SHELL, FINISH],
    variants: [
      { value: 'one_tom', properties: ONE_TOM },
      { value: 'two_toms', properties: TWO_TOMS },
      { value: 'double_pedal', properties: [...KICK_SHELL, FINISH] },
      { value: 'double_pedal_one_tom', properties: ONE_TOM },
      { value: 'double_pedal_two_toms', properties: TWO_TOMS }
    ]
  },
  snare_drum: {
    slug: 'snare_drum',
    label: 'Caisse claire sur pied',
    properties: [...drumSize(null, [14, 5.5], [10, 15], [3, 9]), FINISH]
  },
  floor_tom: {
    slug: 'floor_tom',
    label: 'Tom basse',
    properties: [...drumSize(null, [16, 16], [12, 20], [10, 20]), FINISH]
  },
  tom_stand: {
    slug: 'tom_stand',
    label: 'Tom sur pied',
    properties: [...drumSize(null, [12, 8], ...TOM), FINISH]
  },
  hi_hat: {
    slug: 'hi_hat',
    label: 'Charleston',
    properties: [inches('diameter', null, 14, [8, 16])]
  },
  cymbal_straight: {
    slug: 'cymbal_straight',
    label: 'Cymbale sur pied droit',
    properties: [
      {
        name: 'type',
        part: null,
        kind: 'choice',
        default: 'crash',
        values: ['crash', 'ride', 'china', 'splash']
      },
      inches('diameter', null, 18, [6, 24])
    ]
  }
}

function element(id, icon, x, y, label = ICON_LABELS[icon] ?? '') {
  return { id, icon, x, y, label }
}

function plotOf(elements, rows = {}) {
  return {
    elements,
    stage: STAGE,
    rows: { inputs: [], outputs: [], ...rows },
    iconsBySlug: ICONS
  }
}

/** The rows placing `placed` adds to `plot`, as the editor would. */
function placing(placed, plot) {
  return suggestedRows(
    placedSuggestions(placed, plot).map((suggestion) => ({ element: placed, suggestion })),
    plot
  )
}

/** A row an element already brought, as the patch list holds it. */
function linked(elementId, suggestion, channel, extra = {}) {
  return {
    element_id: elementId,
    suggestion,
    channel,
    stereo: false,
    name: suggestion.toUpperCase(),
    ...extra
  }
}

const summary = (rows) => rows.map((row) => [row.channel, row.stereo, row.name])

describe('the rows a placed element proposes', () => {
  it('proposes a kit its checked inputs, a stereo overhead taking two channels', () => {
    const kit = element('kit', 'drum_kit', 0.5, 0.3)
    const added = placing(kit, plotOf([kit]))

    assert.deepEqual(summary(added.inputs), [
      [1, false, 'KICK IN'],
      [2, false, 'KICK OUT'],
      [3, false, 'SNARE TOP'],
      [4, false, 'HI-HAT'],
      [5, false, 'TOM 1'],
      [6, false, 'TOM 2'],
      [7, false, 'FLOOR TOM'],
      [8, true, 'OH']
    ])
    assert.deepEqual(added.outputs, [])
    assert.deepEqual(added.inputs[0], {
      stereo: false,
      microphone: 'Beta 91A',
      routing: '',
      colour: null,
      element_id: 'kit',
      suggestion: 'kick-in',
      stand: 'Aucun',
      phantom_power: true,
      monitor_type: '',
      name: 'KICK IN',
      channel: 1
    })
  })

  it('lists the unchecked ones too, and the backline it brings', () => {
    const kit = element('kit', 'drum_kit', 0.5, 0.3)
    const listed = suggestionsFor(kit, ICONS)

    assert.deepEqual(
      listed.filter((suggestion) => !suggestion.checked).map((suggestion) => suggestion.key),
      ['snare-bottom', 'ride']
    )
    assert.deepEqual(
      listed
        .filter((suggestion) => suggestion.list === 'backline')
        .map((suggestion) => suggestion.key),
      ['kick', 'snare', 'hi-hat', 'toms', 'cymbals', 'rug', 'throne']
    )
  })

  it('proposes a kit its backline, each line counted and left to the organiser (#1467)', () => {
    const kit = element('kit', 'drum_kit', 0.5, 0.3)
    const added = placing(kit, plotOf([kit], { backline: [] }))

    assert.deepEqual(
      added.backline.map((row) => [row.quantity, row.name, row.provided_by]),
      [
        [1, 'Grosse caisse 22" et sa pédale', 'venue'],
        [1, 'Caisse claire 14" et son pied', 'venue'],
        [1, 'Charleston et son pied', 'venue'],
        [1, 'Toms 10", 12" et 16"', 'venue'],
        [2, 'Pieds de cymbale perche', 'venue'],
        [1, 'Tapis de batterie', 'venue'],
        [1, 'Siège de batterie', 'venue']
      ]
    )
    assert.deepEqual(added.backline[6], {
      quantity: 1,
      name: 'Siège de batterie',
      provided_by: 'venue',
      note: '',
      element_id: 'kit',
      suggestion: 'throne'
    })
  })

  it('proposes a separate stool and a separate rug their line', () => {
    const stool = element('stool', 'drum_stool', 0.2, 0.5)
    const rug = element('rug', 'drum_rug', 0.8, 0.5)

    assert.deepEqual(
      placing(stool, plotOf([stool, rug], { backline: [] })).backline.map((row) => row.name),
      ['Siège de batterie']
    )
    assert.deepEqual(
      placing(rug, plotOf([stool, rug], { backline: [] })).backline.map((row) => row.name),
      ['Tapis de batterie 2 × 1,8 m']
    )
  })

  it('proposes no backline to a rider without a backline section', () => {
    const kit = element('kit', 'drum_kit', 0.5, 0.3)

    assert.deepEqual(placing(kit, plotOf([kit])).backline, [])
  })

  it('proposes each built-in its rows', () => {
    const proposed = (icon) => {
      const placed = element('a', icon, 0.5, 0.5)
      const added = placing(placed, plotOf([placed]))
      return [...added.inputs, ...added.outputs].map((row) => row.name)
    }

    assert.deepEqual(
      Object.fromEntries(
        [
          'drum_stool',
          'congas',
          'cajon',
          'electric_guitar',
          'acoustic_guitar',
          'bass_guitar',
          'violin',
          'keyboard',
          'keyboard_stand',
          'brass',
          'guitar_amp',
          'bass_amp',
          'dj_decks'
        ].map((icon) => [icon, proposed(icon)])
      ),
      {
        drum_stool: [],
        congas: ['CONGA 1', 'CONGA 2'],
        cajon: ['CAJON IN'],
        electric_guitar: ['GTR DI'],
        acoustic_guitar: ['AC GTR DI'],
        bass_guitar: ['BASS DI'],
        violin: ['VLN'],
        keyboard: ['KEYS'],
        keyboard_stand: [],
        brass: ['TRP'],
        guitar_amp: ['GTR AMP'],
        bass_amp: ['BASS DI'],
        dj_decks: ['DJ', 'RETOUR DJ']
      }
    )
  })

  it("proposes a family module's rows", () => {
    const guitar = element('g', 'electric_guitar_single_cut', 0.5, 0.5)
    const piano = element('p', 'grand_piano', 0.2, 0.5)

    assert.deepEqual(summary(placing(guitar, plotOf([guitar])).inputs), [[1, false, 'GTR DI']])
    assert.deepEqual(summary(placing(piano, plotOf([piano])).inputs), [[1, true, 'PIANO']])
  })

  it('puts a monitor in the outputs, with its type', () => {
    const wedge = element('w', 'wedge_monitor', 0.5, 0.9)
    const added = placing(wedge, plotOf([wedge]))

    assert.deepEqual(added.inputs, [])
    assert.deepEqual(
      added.outputs.map((row) => [row.channel, row.name, row.monitor_type, row.microphone]),
      [[1, 'RETOUR', 'Wedge 15"', '']]
    )
  })

  it('names a vocal from its label, not from the catalogue name it starts with', () => {
    const named = (label) => {
      const mic = element('m', 'vocal_mic', 0.5, 0.8, label)
      return placing(mic, plotOf([mic])).inputs[0].name
    }

    assert.equal(named('Micro chant'), 'VOX')
    assert.equal(named('Chant lead'), 'LEAD VOX')
    assert.equal(named('Chœurs'), 'BACK VOX')
    assert.equal(named('Léa'), 'LÉA')
  })

  it('names a wedge and an in-ear after their label', () => {
    const wedge = element('w', 'wedge_monitor', 0.5, 0.9, 'Retour 2')
    const iem = element('i', 'in_ear_pack', 0.6, 0.9, 'In-ear batterie')

    assert.equal(suggestionsFor(wedge, ICONS)[0].name, 'RETOUR 2')
    assert.equal(suggestionsFor(iem, ICONS)[0].name, 'IEM BATTERIE')
  })
})

describe('the rules of the stage around an element', () => {
  it('starts a guitar beside its amp with its DI unchecked, and says why', () => {
    const amp = element('amp', 'guitar_amp', 0.3, 0.5)
    const guitar = element('gtr', 'electric_guitar', 0.5, 0.5)
    const plot = plotOf([amp, guitar])

    assert.deepEqual(placedSuggestions(guitar, plot), [])
    assert.deepEqual(contextFor(guitar, plot).hints, [
      {
        key: 'band_space_tech_rider.patch_suggestions.guitar_beside_amp_unchecked',
        params: { amp: 'Ampli guitare' },
        remove: null
      }
    ])
  })

  it('offers to remove the DI of a guitar beside its amp that has one', () => {
    const amp = element('amp', 'guitar_amp', 0.3, 0.5)
    const guitar = element('gtr', 'electric_guitar', 0.5, 0.5)
    const plot = plotOf([amp, guitar], { inputs: [linked('gtr', 'di', 1)] })

    assert.deepEqual(contextFor(guitar, plot).hints, [
      {
        key: 'band_space_tech_rider.patch_suggestions.guitar_beside_amp_doubled',
        params: { amp: 'Ampli guitare' },
        remove: { elementId: 'gtr', list: 'inputs', key: 'di' }
      }
    ])
    assert.deepEqual(contextFor(amp, plot).hints, [
      {
        key: 'band_space_tech_rider.patch_suggestions.amp_beside_guitar_with_di',
        params: { guitar: 'Guitare électrique' },
        remove: { elementId: 'gtr', list: 'inputs', key: 'di' }
      }
    ])
  })

  it('leaves a guitar far from any amp with its DI', () => {
    const amp = element('amp', 'guitar_amp', 0.1, 0.5)
    const guitar = element('gtr', 'electric_guitar', 0.9, 0.5)

    assert.deepEqual(
      placedSuggestions(guitar, plotOf([amp, guitar])).map((suggestion) => suggestion.key),
      ['di']
    )
  })

  it('gives a bass and its amp one DI between them', () => {
    const bass = element('bass', 'bass_guitar', 0.5, 0.5)
    const amp = element('amp', 'bass_amp', 0.6, 0.5)
    const plot = plotOf([bass, amp], { inputs: [linked('bass', 'di', 1)] })

    assert.deepEqual(placedSuggestions(amp, plot), [])
    assert.deepEqual(contextFor(amp, plot).hints, [
      {
        key: 'band_space_tech_rider.patch_suggestions.bass_di_unchecked',
        params: { other: 'Basse' },
        remove: null
      }
    ])
  })

  it('offers to remove a second bass DI', () => {
    const bass = element('bass', 'bass_guitar', 0.5, 0.5)
    const amp = element('amp', 'bass_amp', 0.6, 0.5)
    const plot = plotOf([bass, amp], {
      inputs: [linked('bass', 'di', 1), linked('amp', 'di', 2)]
    })

    assert.deepEqual(contextFor(bass, plot).hints, [
      {
        key: 'band_space_tech_rider.patch_suggestions.bass_di_doubled',
        params: { other: 'Ampli basse' },
        remove: { elementId: 'bass', list: 'inputs', key: 'di' }
      }
    ])
  })

  it('starts a DI beside a source that has its inputs unchecked', () => {
    const guitar = element('gtr', 'electric_guitar', 0.5, 0.5)
    const di = element('di', 'di_box', 0.55, 0.5)
    const withInputs = plotOf([guitar, di], { inputs: [linked('gtr', 'di', 1)] })

    assert.deepEqual(placedSuggestions(di, withInputs), [])
    assert.deepEqual(contextFor(di, withInputs).hints, [
      {
        key: 'band_space_tech_rider.patch_suggestions.extra_input_unchecked',
        params: { source: 'Guitare électrique' },
        remove: null
      }
    ])
    // Its source has no inputs yet: the DI is a source of its own.
    assert.equal(placedSuggestions(di, plotOf([guitar, di])).length, 1)
  })

  it('warns about a mic beside a source that has its inputs, once it has its own', () => {
    const kit = element('kit', 'drum_kit', 0.5, 0.3)
    const mic = element('mic', 'instrument_mic', 0.55, 0.3)
    const plot = plotOf([kit, mic], {
      inputs: [linked('kit', 'kick-in', 1), linked('mic', 'line', 2)]
    })

    assert.deepEqual(contextFor(mic, plot), {
      unchecked: new Set(['inputs:line']),
      hints: [
        {
          key: 'band_space_tech_rider.patch_suggestions.extra_input_doubled',
          params: { source: 'Batterie' },
          remove: null
        }
      ]
    })
    // Two metres away it is another source.
    const far = element('mic', 'instrument_mic', 0.7, 0.3)
    assert.equal(
      contextFor(far, plotOf([kit, far], { inputs: [linked('kit', 'kick-in', 1)] })).hints.length,
      0
    )
  })

  it('starts a drum part beside a kit without the rows the kit already has', () => {
    const kit = element('kit', 'drum_kit', 0.5, 0.3)
    const kick = element('kick', 'kick_drum', 0.55, 0.3)
    const plot = plotOf([kit, kick], { inputs: [linked('kit', 'kick-in', 1)] })

    assert.deepEqual(
      placedSuggestions(kick, plot).map((suggestion) => suggestion.key),
      ['kick-out']
    )
    assert.deepEqual(contextFor(kick, plot).hints, [
      {
        key: 'band_space_tech_rider.patch_suggestions.shared_gear_unchecked',
        params: { neighbours: 'Batterie', rows: 'KICK IN' },
        remove: null
      }
    ])
  })

  it("starts a kick's toms beside a kit that has its own unchecked (#1528)", () => {
    const kit = element('kit', 'drum_kit', 0.5, 0.3)
    const kick = { ...element('kick', 'kick_drum', 0.55, 0.3), variant: 'double_pedal_one_tom' }
    const plot = plotOf([kit, kick], {
      inputs: [linked('kit', 'tom-1', 1)],
      backline: [linked('kit', 'toms', null)]
    })

    assert.deepEqual(
      placedSuggestions(kick, plot).map((suggestion) => `${suggestion.list}:${suggestion.key}`),
      ['inputs:kick-in', 'inputs:kick-out', 'backline:kick']
    )
  })

  it('warns about a drum part that doubles a row of the kit', () => {
    const kit = element('kit', 'drum_kit', 0.5, 0.3)
    const kick = element('kick', 'kick_drum', 0.55, 0.3)
    const plot = plotOf([kit, kick], {
      inputs: [
        linked('kit', 'kick-in', 1),
        linked('kit', 'kick-out', 2),
        linked('kick', 'kick-in', 3)
      ]
    })

    assert.deepEqual(contextFor(kick, plot).hints, [
      {
        key: 'band_space_tech_rider.patch_suggestions.shared_gear_doubled',
        params: { neighbours: 'Batterie', rows: 'KICK IN' },
        remove: null
      }
    ])
  })

  it('starts a stool beside a kit that counts its throne unchecked, and says why (#1467)', () => {
    const kit = element('kit', 'drum_kit', 0.5, 0.3)
    const stool = element('stool', 'drum_stool', 0.5, 0.4)
    const plot = plotOf([kit, stool], { backline: [linked('kit', 'throne', null)] })

    assert.deepEqual([...contextFor(stool, plot).unchecked], ['backline:throne'])
    assert.deepEqual(placedSuggestions(stool, plot), [])
    assert.deepEqual(contextFor(stool, plot).hints, [
      {
        key: 'band_space_tech_rider.patch_suggestions.shared_gear_unchecked',
        params: { neighbours: 'Batterie', rows: 'Siège de batterie' },
        remove: null
      }
    ])
  })

  it('starts a rug beside a kit that counts its rug unchecked', () => {
    const kit = element('kit', 'drum_kit', 0.5, 0.3)
    const rug = element('rug', 'drum_rug', 0.5, 0.35)
    const plot = plotOf([kit, rug], { backline: [linked('kit', 'rug', null)] })

    assert.deepEqual(placedSuggestions(rug, plot), [])
    assert.deepEqual(contextFor(rug, plot).hints, [
      {
        key: 'band_space_tech_rider.patch_suggestions.shared_gear_unchecked',
        params: { neighbours: 'Batterie', rows: 'Tapis de batterie' },
        remove: null
      }
    ])
  })

  it('leaves a stool its throne beside a kit whose throne was unticked', () => {
    const kit = element('kit', 'drum_kit', 0.5, 0.3)
    const stool = element('stool', 'drum_stool', 0.5, 0.4)
    const plot = plotOf([kit, stool], { backline: [linked('kit', 'rug', null)] })

    assert.deepEqual(
      placedSuggestions(stool, plot).map((suggestion) => suggestion.key),
      ['throne']
    )
    assert.deepEqual(contextFor(stool, plot).hints, [])
  })

  it('starts the throne and the rug of a kit beside a separate stool and rug unchecked, and says why', () => {
    const kit = element('kit', 'drum_kit', 0.5, 0.3)
    const stool = element('stool', 'drum_stool', 0.5, 0.4)
    const rug = element('rug', 'drum_rug', 0.5, 0.35)
    const plot = plotOf([stool, rug, kit], {
      backline: [linked('stool', 'throne', null), linked('rug', 'rug', null)]
    })

    assert.deepEqual([...contextFor(kit, plot).unchecked], ['backline:rug', 'backline:throne'])
    const backline = placedSuggestions(kit, plot).filter(
      (suggestion) => suggestion.list === 'backline'
    )
    assert.deepEqual(
      backline.map((suggestion) => suggestion.key),
      ['kick', 'snare', 'hi-hat', 'toms', 'cymbals']
    )
    assert.deepEqual(contextFor(kit, plot).hints, [
      {
        key: 'band_space_tech_rider.patch_suggestions.shared_gear_unchecked',
        params: {
          neighbours: 'Tapis de batterie, Siège de batterie',
          rows: 'Tapis de batterie, Siège de batterie'
        },
        remove: null
      }
    ])
  })

  it('warns about a kit whose throne doubles the stool beside it', () => {
    const kit = element('kit', 'drum_kit', 0.5, 0.3)
    const stool = element('stool', 'drum_stool', 0.5, 0.4)
    const plot = plotOf([stool, kit], {
      backline: [linked('stool', 'throne', null), linked('kit', 'throne', null)]
    })

    assert.deepEqual(contextFor(kit, plot).hints, [
      {
        key: 'band_space_tech_rider.patch_suggestions.shared_gear_doubled',
        params: { neighbours: 'Siège de batterie', rows: 'Siège de batterie' },
        remove: null
      }
    ])
  })

  it('starts a kit beside a separate kick without the rows the kick already has, as the kick beside a kit', () => {
    const kick = element('kick', 'kick_drum', 0.55, 0.3)
    const kit = element('kit', 'drum_kit', 0.5, 0.3)
    const plot = plotOf([kick, kit], {
      inputs: [linked('kick', 'kick-in', 1)],
      backline: [linked('kick', 'kick', null)]
    })

    assert.deepEqual([...contextFor(kit, plot).unchecked], ['inputs:kick-in', 'backline:kick'])
    assert.deepEqual(contextFor(kit, plot).hints, [
      {
        key: 'band_space_tech_rider.patch_suggestions.shared_gear_unchecked',
        params: { neighbours: 'Grosse caisse', rows: 'KICK IN, Grosse caisse 22" et sa pédale' },
        remove: null
      }
    ])
  })

  it('leaves a kit its throne beside a stool that brings none, or far from one', () => {
    const kit = element('kit', 'drum_kit', 0.5, 0.3)
    const stool = element('stool', 'drum_stool', 0.5, 0.4)
    const farStool = element('far', 'drum_stool', 0.9, 0.9)
    const keys = (plot) =>
      placedSuggestions(kit, plot)
        .filter((suggestion) => suggestion.list === 'backline')
        .map((suggestion) => suggestion.key)

    assert.ok(keys(plotOf([stool, kit], { backline: [] })).includes('throne'))
    assert.ok(
      keys(plotOf([farStool, kit], { backline: [linked('far', 'throne', null)] })).includes(
        'throne'
      )
    )
  })
})

describe('the channels new rows take', () => {
  it('follows on from the highest channel taken, as a new row in the grid does', () => {
    const mic = element('m', 'vocal_mic', 0.5, 0.8)
    const plot = plotOf([mic], {
      inputs: [
        { channel: 1, stereo: false, name: 'A' },
        { channel: 9, stereo: true, name: 'B' }
      ]
    })

    assert.deepEqual(summary(placing(mic, plot).inputs), [[11, false, 'VOX']])
  })

  it('numbers a batch in the usual order of a patch list, whatever order it was placed in', () => {
    const mic = element('m', 'vocal_mic', 0.5, 0.8)
    const bass = element('b', 'bass_guitar', 0.8, 0.5)
    const keys = element('k', 'keyboard', 0.2, 0.5)
    const kit = element('kit', 'drum_kit', 0.5, 0.2)
    const wedge = element('w', 'wedge_monitor', 0.5, 0.95)
    const plot = plotOf([mic, bass, keys, kit, wedge])
    const entries = [mic, bass, keys, kit, wedge].flatMap((placed) =>
      placedSuggestions(placed, plot).map((suggestion) => ({ element: placed, suggestion }))
    )

    const added = suggestedRows(entries, plot)

    assert.deepEqual(
      added.inputs.map((row) => [row.channel, row.name]),
      [
        [1, 'KICK IN'],
        [2, 'KICK OUT'],
        [3, 'SNARE TOP'],
        [4, 'HI-HAT'],
        [5, 'TOM 1'],
        [6, 'TOM 2'],
        [7, 'FLOOR TOM'],
        [8, 'OH'],
        [10, 'BASS DI'],
        [11, 'KEYS'],
        [13, 'VOX']
      ]
    )
    // Outputs have channels of their own.
    assert.deepEqual(summary(added.outputs), [[1, false, 'RETOUR']])
  })

  it('leaves a stereo row unnumbered when only the last channel is free', () => {
    const keys = element('k', 'keyboard', 0.2, 0.5)
    const plot = plotOf([keys], { inputs: [{ channel: 998, stereo: false, name: 'CLICK' }] })

    const row = placing(keys, plot).inputs.find((candidate) => candidate.name === 'KEYS')

    assert.deepEqual([row.channel, row.stereo], [null, true])
  })

  it('puts a DI with the source it stands by', () => {
    const mic = element('m', 'vocal_mic', 0.5, 0.8)
    const guitar = element('g', 'acoustic_guitar', 0.2, 0.5)
    const di = element('di', 'di_box', 0.25, 0.5)
    const plot = plotOf([mic, guitar, di])
    const entries = [mic, di].map((placed) => ({
      element: placed,
      suggestion: placedSuggestions(placed, plot)[0]
    }))

    assert.deepEqual(
      suggestedRows(entries, plot).inputs.map((row) => row.name),
      ['DI', 'VOX']
    )
  })

  it('tells two rows of the same name apart', () => {
    const first = element('a', 'vocal_mic', 0.4, 0.8)
    const second = element('b', 'vocal_mic', 0.6, 0.8)
    const plot = plotOf([first, second], { inputs: [{ channel: 1, stereo: false, name: 'VOX' }] })

    assert.deepEqual(summary(placing(second, plot).inputs), [[2, false, 'VOX 2']])
  })

  it('leaves the channel to be typed past the last one', () => {
    const mic = element('m', 'vocal_mic', 0.5, 0.8)
    const plot = plotOf([mic], { inputs: [{ channel: 999, stereo: false, name: 'LAST' }] })

    assert.equal(placing(mic, plot).inputs[0].channel, null)
  })
})

describe('several elements placed at once', () => {
  it('lets each see the rows of those before it, as if placed one by one', () => {
    const bass = element('b', 'bass_guitar', 0.4, 0.5)
    const amp = element('a', 'bass_amp', 0.5, 0.5)
    const kit = element('kit', 'drum_kit', 0.5, 0.2)
    const kick = element('kick', 'kick_drum', 0.52, 0.22)
    const plot = plotOf([bass, amp, kit, kick])

    const entries = placedEntries([bass, amp, kit, kick], plot)

    // One DI for the bass and its amp, and nothing for a kick the kit already counts.
    assert.deepEqual(
      entries.map(({ element: placed, suggestion }) => `${placed.id}:${suggestion.key}`),
      [
        'b:di',
        'kit:kick-in',
        'kit:kick-out',
        'kit:snare-top',
        'kit:hi-hat',
        'kit:tom-1',
        'kit:tom-2',
        'kit:floor-tom',
        'kit:oh'
      ]
    )
  })

  it('gives a kit and a separate stool one throne, whichever is placed first', () => {
    const kit = element('kit', 'drum_kit', 0.5, 0.3)
    const stool = element('stool', 'drum_stool', 0.5, 0.4)
    const thrones = (placed) =>
      placedEntries(placed, plotOf([kit, stool], { backline: [] }))
        .filter(({ suggestion }) => suggestion.key === 'throne')
        .map(({ element: owner }) => owner.id)

    assert.deepEqual(thrones([kit, stool]), ['kit'])
    assert.deepEqual(thrones([stool, kit]), ['stool'])
  })

  it('fills only the lists asked for, so a new patch list does not bring back unticked backline', () => {
    const kit = element('kit', 'drum_kit', 0.5, 0.3)
    const entries = placedEntries([kit], plotOf([kit], { backline: [] }), PATCH_DIRECTIONS)

    assert.ok(entries.length > 0)
    assert.ok(entries.every(({ suggestion }) => suggestion.list !== 'backline'))
  })

  it('leaves the plot it reads untouched', () => {
    const mic = element('m', 'vocal_mic', 0.5, 0.8)
    const plot = plotOf([mic])

    placedEntries([mic], plot)

    assert.deepEqual(plot.rows, { inputs: [], outputs: [] })
  })
})

describe('the rows of an element', () => {
  it('finds a row by its element and its suggestion', () => {
    const inputs = [linked('kit', 'kick-in', 1), linked('gtr', 'di', 2)]

    assert.equal(linkedRow(inputs, 'gtr', 'di'), inputs[1])
    assert.equal(linkedRow(inputs, 'gtr', 'stereo'), null)
  })
})

describe("a riser's line (#1490)", () => {
  const RISER_ICONS = {
    riser: { slug: 'riser', label: 'Praticable', is_resizable: true, size_ranges: RISER_SIZES }
  }
  const plotWith = (backline) => ({ rows: { backline }, stage: STAGE, iconsBySlug: RISER_ICONS })
  const riser = (size) => ({ ...element('r', 'riser', 0.5, 0.2, 'Praticable'), ...size })
  const line = (elementId, suggestion, name) => ({ element_id: elementId, suggestion, name })
  const backlineName = (placed) =>
    placing(placed, { ...plotOf([placed], { backline: [] }), iconsBySlug: RISER_ICONS }).backline[0]
      .name

  it('is named from its size, width by depth, in French', () => {
    assert.equal(backlineName(riser({ width: 2, depth: 2 })), 'Praticable 2 × 2 m')
    assert.equal(backlineName(riser({ width: 2.5, depth: 1.5 })), 'Praticable 2,5 × 1,5 m')
  })

  it('names a riser saved with only its scale from the square it is drawn as', () => {
    // 6 % of the 10 m stage, 4 times.
    const [suggestion] = suggestionsFor(riser({ scale: 4 }), RISER_ICONS, STAGE)

    assert.equal(suggestion.name, 'Praticable 2,4 × 2,4 m')
    // Before the catalogue says it is resizable, it has no size to give.
    assert.equal(suggestionsFor(riser({ scale: 4 }), {}, STAGE)[0].name, 'Praticable')
  })

  it('follows a resize while it is still named as suggested, or still « Praticable »', () => {
    const resized = riser({ width: 2.5, depth: 2 })
    const previous = { width: 2, depth: 2 }

    for (const name of ['Praticable 2 × 2 m', 'Praticable']) {
      const rows = [line('r', 'riser', name)]
      assert.deepEqual(renamedLines(resized, previous, plotWith(rows)), [
        { row: rows[0], name: 'Praticable 2,5 × 2 m' }
      ])
    }
  })

  it('reads the previous size of a riser saved with only its scale as the square it was drawn as', () => {
    const rows = [line('r', 'riser', 'Praticable 2,4 × 2,4 m')]
    const resized = riser({ scale: 4, width: 3 })

    assert.deepEqual(
      renamedLines(resized, { width: undefined, depth: undefined }, plotWith(rows)),
      [{ row: rows[0], name: 'Praticable 3 × 2,4 m' }]
    )
  })

  it('renames nothing when the size did not change, a line made before #1490 included', () => {
    const riserNow = riser({ width: 2, depth: 2 })
    const rows = [line('r', 'riser', 'Praticable')]

    assert.deepEqual(renamedLines(riserNow, { width: 2, depth: 2 }, plotWith(rows)), [])
  })

  it('leaves a name the band typed alone', () => {
    const resized = riser({ width: 3, depth: 2 })
    const previous = { width: 2, depth: 2 }

    for (const name of ['Estrade batterie', 'Praticable 4 × 4 m', 'Praticable 3 × 2 m']) {
      assert.deepEqual(renamedLines(resized, previous, plotWith([line('r', 'riser', name)])), [])
    }
  })

  it("never touches another element's line, or a line with another suggestion key", () => {
    const resized = riser({ width: 3, depth: 2 })
    const previous = { width: 2, depth: 2 }
    const others = [
      line('other-riser', 'riser', 'Praticable 2 × 2 m'),
      line('r', 'stand', 'Praticable 2 × 2 m')
    ]

    assert.deepEqual(renamedLines(resized, previous, plotWith(others)), [])

    const rows = [...others, line('r', 'riser', 'Praticable 2 × 2 m')]
    assert.equal(renamedLines(resized, previous, plotWith(rows))[0].row, rows[2])
  })
})

describe("a riser's height in its line (#1540)", () => {
  const HEIGHT = {
    name: 'height',
    part: null,
    kind: 'number',
    default: 40,
    unit: 'cm',
    min: 20,
    max: 100,
    step: 20
  }
  const HIGH_RISER_ICONS = {
    riser: {
      slug: 'riser',
      label: 'Praticable',
      is_resizable: true,
      size_ranges: RISER_SIZES,
      document_labels: { fr: 'Praticable', en: 'Riser' },
      properties: [HEIGHT]
    }
  }
  const riser = (props) => ({
    ...element('r', 'riser', 0.5, 0.2, 'Praticable'),
    width: 2.5,
    depth: 1.5,
    ...(props ? { props } : {})
  })
  const lineName = (placed, language = 'fr') =>
    suggestionsFor(placed, HIGH_RISER_ICONS, STAGE, language)[0].name
  const plotWith = (name, language = 'fr') => ({
    rows: { backline: [{ element_id: 'r', suggestion: 'riser', name }] },
    stage: STAGE,
    iconsBySlug: HIGH_RISER_ICONS,
    language
  })

  it('names a height other than 40 cm after its size', () => {
    assert.equal(lineName(riser({ height: 60 })), 'Praticable 2,5 × 1,5 m, hauteur 60 cm')
    assert.equal(lineName(riser({ height: 60 }), 'en'), 'Riser 2.5 × 1.5 m, 60 cm high')
  })

  it('keeps the line every riser had at 40 cm, sent or not, so the lines in riders still follow it', () => {
    assert.equal(lineName(riser()), 'Praticable 2,5 × 1,5 m')
    assert.equal(lineName(riser({ height: 40 })), 'Praticable 2,5 × 1,5 m')
    assert.equal(lineName(riser({}), 'en'), 'Riser 2.5 × 1.5 m')
  })

  it('follows a height while the line is named as suggested, back to 40 cm included', () => {
    const rows = plotWith('Praticable 2,5 × 1,5 m')

    assert.deepEqual(renamedLines(riser({ height: 60 }), { props: undefined }, rows), [
      { row: rows.rows.backline[0], name: 'Praticable 2,5 × 1,5 m, hauteur 60 cm' }
    ])
    const high = plotWith('Riser 2.5 × 1.5 m, 60 cm high', 'en')
    assert.deepEqual(renamedLines(riser({ height: 80 }), { props: { height: 60 } }, high), [
      { row: high.rows.backline[0], name: 'Riser 2.5 × 1.5 m, 80 cm high' }
    ])
    const lowered = plotWith('Praticable 2,5 × 1,5 m, hauteur 60 cm')
    assert.deepEqual(renamedLines(riser(), { props: { height: 60 } }, lowered), [
      { row: lowered.rows.backline[0], name: 'Praticable 2,5 × 1,5 m' }
    ])
  })

  it('follows a resize with its height in the line', () => {
    const rows = plotWith('Praticable 2,5 × 1,5 m, hauteur 60 cm')
    const resized = { ...riser({ height: 60 }), width: 3 }

    assert.deepEqual(renamedLines(resized, { width: 2.5 }, rows), [
      { row: rows.rows.backline[0], name: 'Praticable 3 × 1,5 m, hauteur 60 cm' }
    ])
  })

  it('leaves a name the band typed alone', () => {
    for (const name of ['Estrade batterie', 'Praticable 2,5 × 1,5 m, 60 cm']) {
      assert.deepEqual(
        renamedLines(riser({ height: 60 }), { props: undefined }, plotWith(name)),
        []
      )
    }
  })
})

describe("a kick drum's lines when its variant changes (#1528)", () => {
  const kick = (variant, props) => ({ ...element('kick', 'kick_drum', 0.5, 0.3), variant, props })
  const line = (suggestion, name) => ({ element_id: 'kick', suggestion, name })
  const plotWith = (backline) => ({ rows: { backline }, stage: STAGE, iconsBySlug: DRUM_ICONS })

  it('names its new pedal and its toms while the lines are named as suggested', () => {
    const rows = [
      line('kick', 'Grosse caisse 22" × 18" et sa pédale'),
      line('toms', 'Toms 10" × 7" et 12" × 8"')
    ]

    assert.deepEqual(
      renamedLines(kick('double_pedal_one_tom'), { variant: 'two_toms' }, plotWith(rows)),
      [
        { row: rows[0], name: 'Grosse caisse 22" × 18" et sa double pédale' },
        { row: rows[1], name: 'Tom 12" × 8"' }
      ]
    )
  })

  it('goes back to a single pedal, the default model', () => {
    const rows = [line('kick', 'Grosse caisse 22" × 18" et sa double pédale')]

    assert.deepEqual(renamedLines(kick(null), { variant: 'double_pedal' }, plotWith(rows)), [
      { row: rows[0], name: 'Grosse caisse 22" × 18" et sa pédale' }
    ])
  })

  it('leaves a name the band typed, and a line the new variant does not suggest, alone', () => {
    const rows = [line('kick', 'Ma grosse caisse'), line('toms', 'Tom 12" × 8"')]

    assert.deepEqual(renamedLines(kick('double_pedal'), { variant: 'one_tom' }, plotWith(rows)), [])
  })

  it('writes the new name in the language of the rider', () => {
    const rows = [line('kick', '22" × 18" kick drum and pedal')]

    assert.deepEqual(
      renamedLines(kick('double_pedal'), { variant: null }, { ...plotWith(rows), language: 'en' }),
      [{ row: rows[0], name: '22" × 18" kick drum and double pedal' }]
    )
  })

  // A line placed before #1537 named no depth: it follows as one named as suggested.
  it('follows a line named before its sizes were', () => {
    const rows = [line('kick', 'Grosse caisse 22" et sa pédale'), line('toms', 'Toms 10" et 12"')]

    assert.deepEqual(
      renamedLines(kick('double_pedal_one_tom'), { variant: 'two_toms' }, plotWith(rows)),
      [
        { row: rows[0], name: 'Grosse caisse 22" × 18" et sa double pédale' },
        { row: rows[1], name: 'Tom 12" × 8"' }
      ]
    )
  })

  it('names the sizes a kick keeps across its versions', () => {
    const rows = [line('kick', 'Grosse caisse 20" × 16" et sa pédale')]

    assert.deepEqual(
      renamedLines(
        kick('double_pedal', { diameter: 20, depth: 16 }),
        { variant: null },
        plotWith(rows)
      ),
      [{ row: rows[0], name: 'Grosse caisse 20" × 16" et sa double pédale' }]
    )
  })
})

describe('the rows that follow a new version (#1539)', () => {
  const row = (id, list, suggestion, name, extra = {}) => ({
    element_id: id,
    suggestion,
    name,
    ...(list === 'backline' ? { provided_by: 'venue' } : {}),
    ...extra
  })
  /** A kick's own rows, and `inputs` and `backline` after them. */
  const kickRows = ({ inputs = [], backline = [] } = {}) => ({
    inputs: [
      row('kick', 'inputs', 'kick-in', 'KICK IN'),
      row('kick', 'inputs', 'kick-out', 'KICK OUT'),
      ...inputs
    ],
    backline: [row('kick', 'backline', 'kick', 'Grosse caisse 22" × 18" et sa pédale'), ...backline]
  })
  const kickPlot = (variant, rows) => {
    const kick = { ...element('kick', 'kick_drum', 0.5, 0.3), variant }

    return { kick, plot: { ...plotOf([kick], rows), iconsBySlug: DRUM_ICONS } }
  }
  const keysOf = ({ added, removed }) => ({
    added: added.map(({ suggestion }) => `${suggestion.list}:${suggestion.key}`),
    removed: removed.map(({ list, key }) => `${list}:${key}`)
  })

  it('takes the rows of the toms a kick no longer has, while they bear the name the plot gave', () => {
    const { kick, plot } = kickPlot(
      null,
      kickRows({
        inputs: [
          row('kick', 'inputs', 'tom-1', 'TOM 1'),
          row('kick', 'inputs', 'tom-2', 'TOM 2 2')
        ],
        backline: [row('kick', 'backline', 'toms', 'Toms 10" × 7" et 12" × 8"')]
      })
    )

    assert.deepEqual(keysOf(versionRows(kick, { variant: 'two_toms' }, plot)), {
      added: [],
      removed: ['inputs:tom-1', 'inputs:tom-2', 'backline:toms']
    })
  })

  it('takes the line named before its sizes were too, in the language of the rider', () => {
    const { kick, plot } = kickPlot(null, {
      inputs: [],
      backline: [row('kick', 'backline', 'toms', '10" and 12" rack toms')]
    })

    assert.deepEqual(
      keysOf(versionRows(kick, { variant: 'two_toms' }, { ...plot, language: 'en' })).removed,
      ['backline:toms']
    )
  })

  it('leaves a row the band renamed, and a row of another element', () => {
    const { kick, plot } = kickPlot(
      'one_tom',
      kickRows({
        inputs: [
          row('kick', 'inputs', 'tom-2', 'RACK TOM'),
          row('snare', 'inputs', 'tom-2', 'TOM 2')
        ]
      })
    )

    assert.deepEqual(keysOf(versionRows(kick, { variant: 'two_toms' }, plot)), {
      added: [],
      removed: []
    })
  })

  it('brings the rows of the toms a kick now has, as placing it would', () => {
    const { kick, plot } = kickPlot('two_toms', kickRows())
    const change = versionRows(kick, { variant: null }, plot)
    const added = suggestedRows(change.added, plot)

    assert.deepEqual(keysOf(change), {
      added: ['inputs:tom-1', 'inputs:tom-2', 'backline:toms'],
      removed: []
    })
    assert.deepEqual(
      added.inputs.map((one) => [one.channel, one.name]),
      [
        [1, 'TOM 1'],
        [2, 'TOM 2']
      ]
    )
    assert.deepEqual(
      added.backline.map((one) => one.name),
      ['Toms 10" × 7" et 12" × 8"']
    )
  })

  it("takes and brings back the toms of a kit's kick, numbered among its group's (#1538)", () => {
    const tom = { ...element('tom', 'tom_stand', 0.6, 0.3), group: 'g' }
    const groupPlot = (kick, rows) => ({ ...plotOf([kick, tom], rows), iconsBySlug: DRUM_ICONS })
    const tomRow = row('tom', 'inputs', 'tom', 'TOM 1')
    const kick = { ...element('kick', 'kick_drum', 0.5, 0.3), variant: null, group: 'g' }
    const withToms = groupPlot(
      kick,
      kickRows({
        inputs: [
          tomRow,
          row('kick', 'inputs', 'tom-1', 'TOM 2'),
          row('kick', 'inputs', 'tom-2', 'TOM 3')
        ],
        backline: [row('kick', 'backline', 'toms', 'Toms 10" × 7" et 12" × 8"')]
      })
    )

    assert.deepEqual(keysOf(versionRows(kick, { variant: 'two_toms' }, withToms)), {
      added: [],
      removed: ['inputs:tom-1', 'inputs:tom-2', 'backline:toms']
    })

    const back = { ...kick, variant: 'two_toms' }
    const without = groupPlot(back, kickRows({ inputs: [tomRow] }))
    assert.deepEqual(
      suggestedRows(versionRows(back, { variant: null }, without).added, without).inputs.map(
        (one) => one.name
      ),
      ['TOM 2', 'TOM 3']
    )
  })

  it('brings no row the element already has', () => {
    const { kick, plot } = kickPlot(
      'two_toms',
      kickRows({ inputs: [row('kick', 'inputs', 'tom-1', 'RACK TOM')] })
    )

    assert.deepEqual(keysOf(versionRows(kick, { variant: null }, plot)).added, [
      'inputs:tom-2',
      'backline:toms'
    ])
  })

  it("gives a new line the provider its element's other lines share, else the organiser", () => {
    const providedBy = (...providers) => {
      const { kick, plot } = kickPlot('one_tom', {
        inputs: [],
        backline: providers.map((provided_by, index) =>
          row('kick', 'backline', `line-${index}`, 'Ligne', { provided_by })
        )
      })

      return suggestedRows(versionRows(kick, { variant: null }, plot).added, plot).backline.map(
        (line) => line.provided_by
      )
    }

    assert.deepEqual(providedBy('band', 'band'), ['band'])
    assert.deepEqual(providedBy('band', 'venue'), ['venue'])
    assert.deepEqual(providedBy(), ['venue'])
  })

  it('takes the line of the stand a synth no longer stands on, and brings it back', () => {
    const synth = { ...element('synth', 'synth', 0.5, 0.3), variant: 'no_stand' }
    const rows = {
      inputs: [row('synth', 'inputs', 'synth', 'SYNTH')],
      backline: [row('synth', 'backline', 'stand', 'Stand de clavier')]
    }

    assert.deepEqual(keysOf(versionRows(synth, { variant: null }, plotOf([synth], rows))), {
      added: [],
      removed: ['backline:stand']
    })

    const back = { ...synth, variant: null }
    assert.deepEqual(
      keysOf(versionRows(back, { variant: 'no_stand' }, plotOf([back], { ...rows, backline: [] }))),
      { added: ['backline:stand'], removed: [] }
    )
  })

  it('leaves the rows of a rack alone, whatever its height', () => {
    const rack = { ...element('rack', 'io_rack', 0.5, 0.3), variant: '6u' }

    assert.deepEqual(
      keysOf(versionRows(rack, { variant: null }, plotOf([rack], { backline: [] }))),
      {
        added: [],
        removed: []
      }
    )
  })
})

describe("a drum's lines name its sizes (#1537)", () => {
  const drum = (icon, variant = null, props = undefined) => ({
    ...element('d', icon, 0.5, 0.3),
    variant,
    props
  })
  const backlineOf = (placed, language = 'fr') =>
    suggestionsFor(placed, DRUM_ICONS, STAGE, language)
      .filter((suggestion) => suggestion.list === 'backline')
      .map((suggestion) => suggestion.name)

  it('names each drum by its diameter and depth, a hi-hat by its diameter, in French', () => {
    assert.deepEqual(backlineOf(drum('kick_drum')), ['Grosse caisse 22" × 18" et sa pédale'])
    assert.deepEqual(backlineOf(drum('kick_drum', 'two_toms')), [
      'Grosse caisse 22" × 18" et sa pédale',
      'Toms 10" × 7" et 12" × 8"'
    ])
    assert.deepEqual(backlineOf(drum('kick_drum', 'one_tom')), [
      'Grosse caisse 22" × 18" et sa pédale',
      'Tom 12" × 8"'
    ])
    assert.deepEqual(backlineOf(drum('snare_drum')), ['Caisse claire 14" × 5,5" et son pied'])
    assert.deepEqual(backlineOf(drum('floor_tom')), ['Tom basse 16" × 16"'])
    assert.deepEqual(backlineOf(drum('tom_stand')), ['Tom 12" × 8" et son pied de caisse claire'])
    assert.deepEqual(backlineOf(drum('hi_hat')), ['Charleston 14" et son pied'])
  })

  it('writes them with English decimals on an English rider', () => {
    assert.deepEqual(backlineOf(drum('kick_drum', 'double_pedal_two_toms'), 'en'), [
      '22" × 18" kick drum and double pedal',
      '10" × 7" and 12" × 8" rack toms'
    ])
    assert.deepEqual(backlineOf(drum('snare_drum'), 'en'), ['14" × 5.5" snare drum and stand'])
    assert.deepEqual(backlineOf(drum('floor_tom'), 'en'), ['16" × 16" floor tom'])
    assert.deepEqual(backlineOf(drum('tom_stand'), 'en'), ['12" × 8" tom and snare stand'])
    assert.deepEqual(backlineOf(drum('hi_hat'), 'en'), ['14" hi-hat and stand'])
  })

  it('names the sizes the element was given, a half inch with a comma in French', () => {
    const snare = drum('snare_drum', null, { diameter: 13, depth: 6.5 })

    assert.deepEqual(backlineOf(snare), ['Caisse claire 13" × 6,5" et son pied'])
    assert.deepEqual(backlineOf(snare, 'en'), ['13" × 6.5" snare drum and stand'])
  })

  // Drummers usually bring their cymbals: the venue is asked for a stand.
  it('asks for a cymbal stand alone, whatever its cymbal', () => {
    assert.deepEqual(backlineOf(drum('cymbal_straight', null, { type: 'china', diameter: 16 })), [
      'Pied de cymbale droit'
    ])
  })

  it('keeps the name a line had before it named its sizes while the catalogue gives none', () => {
    assert.deepEqual(
      suggestionsFor(drum('snare_drum'), {}, STAGE, 'fr')
        .filter((suggestion) => suggestion.list === 'backline')
        .map((suggestion) => suggestion.name),
      ['Caisse claire 14" et son pied']
    )
  })
})

describe("a kit's pieces, told apart within their group (#1538)", () => {
  const piece = (id, icon, x, extra = {}) => ({ ...element(id, icon, x, 0.3), ...extra })
  const inputsOf = (placed, elements = []) =>
    suggestionsFor(placed, DRUM_ICONS, STAGE, 'fr', elements)
      .filter((suggestion) => suggestion.list === 'inputs')
      .map((suggestion) => [suggestion.key, suggestion.name, suggestion.checked])

  it("proposes a stand its ride's mic, unchecked, by its cymbal's type", () => {
    assert.deepEqual(inputsOf(piece('c', 'cymbal_straight', 0.5)), [])
    assert.deepEqual(inputsOf(piece('c', 'cymbal_straight', 0.5, { props: { type: 'ride' } })), [
      ['ride', 'RIDE', false]
    ])
  })

  it('names a pair by side as the audience sees it, within one group only', () => {
    const left = piece('l', 'overhead_mic', 0.4, { group: 'g' })
    const right = piece('r', 'overhead_mic', 0.6, { group: 'g' })
    const apart = piece('a', 'overhead_mic', 0.2)
    const elements = [right, left, apart]

    assert.deepEqual(inputsOf(left, elements), [['oh', 'OH L', true]])
    assert.deepEqual(inputsOf(right, elements), [['oh', 'OH R', true]])
    assert.deepEqual(inputsOf(apart, elements), [['oh', 'OH', true]])
  })

  it("leaves a kit drawn as one model out of its group's naming", () => {
    const kit = piece('d', 'drum_kit', 0.5, { group: 'g' })
    const overhead = piece('o', 'overhead_mic', 0.6, { group: 'g' })
    const elements = [kit, overhead]

    assert.deepEqual(inputsOf(kit, elements).slice(-2), [
      ['ride', 'RIDE', false],
      ['oh', 'OH', true]
    ])
    assert.deepEqual(inputsOf(overhead, elements), [['oh', 'OH', true]])
  })

  // The audience's right is the drummer's left.
  it("numbers a group's toms from the drummer's left, a kick's in their order", () => {
    const kick = piece('k', 'kick_drum', 0.5, { variant: 'two_toms', group: 'g' })
    const tom = piece('t', 'tom_stand', 0.6, { group: 'g' })

    assert.deepEqual(inputsOf(kick, [kick, tom]).slice(2), [
      ['tom-1', 'TOM 2', true],
      ['tom-2', 'TOM 3', true]
    ])
    assert.deepEqual(inputsOf(tom, [kick, tom]), [['tom', 'TOM 1', true]])
  })

  it("proposes a group's inputs in the kit's order, whatever order its pieces were placed in", () => {
    const elements = [
      piece('r', 'overhead_mic', 0.6, { group: 'g' }),
      piece('l', 'overhead_mic', 0.4, { group: 'g' }),
      piece('f', 'floor_tom', 0.4, { group: 'g' }),
      piece('s', 'snare_drum', 0.55, { group: 'g' }),
      piece('k', 'kick_drum', 0.5, { group: 'g' })
    ]
    const plot = plotOf(elements)

    assert.deepEqual(
      suggestedRows(placedEntries(elements, plot), plot).inputs.map((row) => [
        row.channel,
        row.name,
        row.element_id
      ]),
      [
        [1, 'KICK IN', 'k'],
        [2, 'KICK OUT', 'k'],
        [3, 'SNARE TOP', 's'],
        [4, 'FLOOR TOM', 'f'],
        [5, 'OH L', 'l'],
        [6, 'OH R', 'r']
      ]
    )
  })
})

describe("a drum's lines when a property changes (#1537)", () => {
  const plotWith = (backline, language = 'fr') => ({
    rows: { backline },
    stage: STAGE,
    iconsBySlug: DRUM_ICONS,
    language
  })
  const line = (elementId, suggestion, name) => ({ element_id: elementId, suggestion, name })

  it('renames a line still named as suggested, and leaves one the band edited', () => {
    const snare = { ...element('s', 'snare_drum', 0.5, 0.3), props: { depth: 6.5 } }
    const untouched = [line('s', 'snare', 'Caisse claire 14" × 5,5" et son pied')]
    const edited = [line('s', 'snare', 'Caisse claire en laiton 14" × 5,5"')]

    assert.deepEqual(renamedLines(snare, { props: undefined }, plotWith(untouched)), [
      { row: untouched[0], name: 'Caisse claire 14" × 6,5" et son pied' }
    ])
    assert.deepEqual(renamedLines(snare, { props: undefined }, plotWith(edited)), [])
  })

  it("renames a kick's toms when a tom's size changes, and its own line when its own does", () => {
    const kick = {
      ...element('k', 'kick_drum', 0.5, 0.3),
      variant: 'two_toms',
      props: { tom_2_diameter: 13 }
    }
    const rows = [
      line('k', 'kick', 'Grosse caisse 22" × 18" et sa pédale'),
      line('k', 'toms', 'Toms 10" × 7" et 12" × 8"')
    ]

    assert.deepEqual(renamedLines(kick, { props: {} }, plotWith(rows)), [
      { row: rows[1], name: 'Toms 10" × 7" et 13" × 8"' }
    ])
  })

  it('renames nothing for a finish, which no line names', () => {
    const tom = { ...element('t', 'floor_tom', 0.5, 0.3), props: { finish: 'black' } }

    assert.deepEqual(
      renamedLines(tom, { props: {} }, plotWith([line('t', 'toms', 'Tom basse 16" × 16"')])),
      []
    )
  })

  it('follows on an English rider, never a line written in French', () => {
    const tom = { ...element('t', 'floor_tom', 0.5, 0.3), props: { diameter: 18 } }

    assert.deepEqual(
      renamedLines(tom, { props: {} }, plotWith([line('t', 'toms', '16" × 16" floor tom')], 'en')),
      [
        {
          row: { element_id: 't', suggestion: 'toms', name: '16" × 16" floor tom' },
          name: '18" × 16" floor tom'
        }
      ]
    )
    assert.deepEqual(
      renamedLines(tom, { props: {} }, plotWith([line('t', 'toms', 'Tom basse 16" × 16"')], 'en')),
      []
    )
  })
})

describe("a drum rug's line (#1527)", () => {
  const rug = (size) => ({ ...element('rug', 'drum_rug', 0.5, 0.35), ...size })
  const line = (name) => ({ element_id: 'rug', suggestion: 'rug', name })
  const plotWith = (backline) => ({ rows: { backline }, stage: STAGE, iconsBySlug: ICONS })

  it('is named from its size, like a riser', () => {
    const sized = rug({ width: 3, depth: 2.5 })

    assert.deepEqual(
      placing(sized, plotOf([sized], { backline: [] })).backline.map((row) => row.name),
      ['Tapis de batterie 3 × 2,5 m']
    )
  })

  it('names a drum rug saved before it could be sized from the 2 × 1,8 m it was drawn as', () => {
    assert.equal(suggestionsFor(rug({}), ICONS, STAGE)[0].name, 'Tapis de batterie 2 × 1,8 m')
  })

  it('follows a resize, the line of a drum rug saved before it could be sized included', () => {
    const rows = [line('Tapis de batterie 2 × 1,8 m')]

    assert.deepEqual(
      renamedLines(
        rug({ width: 3, depth: 1.8 }),
        { width: undefined, depth: undefined },
        plotWith(rows)
      ),
      [{ row: rows[0], name: 'Tapis de batterie 3 × 1,8 m' }]
    )
  })

  it('leaves the line of a drum kit alone, which names no size', () => {
    const kit = element('kit', 'drum_kit', 0.5, 0.3)
    const rows = [{ element_id: 'kit', suggestion: 'rug', name: 'Tapis de batterie' }]

    assert.deepEqual(renamedLines(kit, { width: 2, depth: 2 }, plotWith(rows)), [])
  })
})

describe('on an English rider (#1498)', () => {
  const english = (elements, rows = {}) => ({
    ...plotOf(elements, { backline: [], ...rows }),
    language: 'en'
  })
  const ENGLISH_ICONS = {
    ...ICONS,
    wedge_monitor: {
      slug: 'wedge_monitor',
      label: 'Retour de scène',
      document_labels: { fr: 'Retour de scène', en: 'Wedge monitor' }
    },
    riser: {
      slug: 'riser',
      label: 'Praticable',
      is_resizable: true,
      size_ranges: RISER_SIZES,
      document_labels: { fr: 'Praticable', en: 'Riser' }
    }
  }

  it('proposes English stands and backline lines, the input names as they are', () => {
    const kit = element('kit', 'drum_kit', 0.5, 0.3)
    const added = placing(kit, english([kit]))

    assert.deepEqual(
      added.inputs.map((row) => [row.name, row.microphone, row.stand]),
      [
        ['KICK IN', 'Beta 91A', 'None'],
        ['KICK OUT', 'Beta 52A', 'Short boom stand'],
        ['SNARE TOP', 'SM57', 'Short boom stand'],
        ['HI-HAT', 'SM81', 'Short boom stand'],
        ['TOM 1', 'e604', 'Clamp'],
        ['TOM 2', 'e604', 'Clamp'],
        ['FLOOR TOM', 'e604', 'Clamp'],
        ['OH', 'KM 184', 'Tall boom stand']
      ]
    )
    assert.deepEqual(
      added.backline.map((row) => [row.quantity, row.name]),
      [
        [1, '22" kick drum and pedal'],
        [1, '14" snare drum and stand'],
        [1, 'Hi-hat and stand'],
        [1, '10", 12" and 16" toms'],
        [2, 'Boom cymbal stands'],
        [1, 'Drum rug'],
        [1, 'Drum throne']
      ]
    )
  })

  it('writes a DI, a monitor and its type in English', () => {
    const di = element('di', 'di_box', 0.9, 0.9)
    const wedge = element('w', 'wedge_monitor', 0.5, 0.9, 'Wedge monitor')
    const iem = element('i', 'in_ear_pack', 0.1, 0.9, '')
    const plot = { ...english([di, wedge, iem]), iconsBySlug: ENGLISH_ICONS }

    assert.deepEqual(
      placing(di, plot).inputs.map((row) => [row.name, row.microphone, row.stand]),
      [['DI', 'Active DI', 'None']]
    )
    // Its catalogue name in the rider's language is no label of its own.
    assert.deepEqual(
      placing(wedge, plot).outputs.map((row) => [row.name, row.monitor_type]),
      [['MON', 'Wedge 15"']]
    )
    assert.deepEqual(
      placing(iem, plot).outputs.map((row) => [row.name, row.monitor_type]),
      [['IEM', 'Wireless in-ear, stereo']]
    )
  })

  it('names the gear a neighbour already counts in English', () => {
    const kit = element('kit', 'drum_kit', 0.5, 0.3)
    const stool = element('stool', 'drum_stool', 0.5, 0.4)
    const plot = english([kit, stool], { backline: [linked('kit', 'throne', null)] })

    assert.deepEqual(contextFor(stool, plot).hints, [
      {
        key: 'band_space_tech_rider.patch_suggestions.shared_gear_unchecked',
        params: { neighbours: 'Batterie', rows: 'Drum throne' },
        remove: null
      }
    ])
  })

  it('names a riser from its size with English decimals', () => {
    const riser = { ...element('r', 'riser', 0.5, 0.2, 'Riser'), width: 2.5, depth: 1.5 }
    const plot = { ...english([riser]), iconsBySlug: ENGLISH_ICONS }

    assert.deepEqual(
      placing(riser, plot).backline.map((row) => row.name),
      ['Riser 2.5 × 1.5 m']
    )
  })

  it('follows the resize of a line it named in English, never one written in French', () => {
    const resized = { ...element('r', 'riser', 0.5, 0.2, 'Riser'), width: 2.5, depth: 2 }
    const plotWith = (name) => ({
      rows: { backline: [{ element_id: 'r', suggestion: 'riser', name }] },
      stage: STAGE,
      iconsBySlug: ENGLISH_ICONS,
      language: 'en'
    })

    assert.equal(
      renamedLines(resized, { width: 2, depth: 2 }, plotWith('Riser 2 × 2 m'))[0].name,
      'Riser 2.5 × 2 m'
    )
    assert.deepEqual(
      renamedLines(resized, { width: 2, depth: 2 }, plotWith('Praticable 2 × 2 m')),
      []
    )
  })
})
