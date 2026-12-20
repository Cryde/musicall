import { backline, input } from '../../suggestionRows.js'
import { choicesIn, variantsOf } from '../../variants.js'
import { VARIANTS } from './catalogue.js'

// A drum's line names its sizes (#1537), each `{property}` of its element written in inches, and keeps
// the name it had before as `former`.

/** A kick's line, by its pedal. */
const KICK_LINES = {
  single_pedal: backline(
    'kick',
    {
      fr: 'Grosse caisse {diameter} × {depth} et sa pédale',
      en: '{diameter} × {depth} kick drum and pedal'
    },
    { former: { fr: 'Grosse caisse 22" et sa pédale', en: '22" kick drum and pedal' } }
  ),
  double_pedal: backline(
    'kick',
    {
      fr: 'Grosse caisse {diameter} × {depth} et sa double pédale',
      en: '{diameter} × {depth} kick drum and double pedal'
    },
    {
      former: {
        fr: 'Grosse caisse 22" et sa double pédale',
        en: '22" kick drum and double pedal'
      }
    }
  )
}

/** The rack toms a kick carries, with the kit's mics and keys. */
const KICK_TOMS = {
  no_tom: [],
  one_tom: [
    input('tom-1', 'TOM 1', 'e604', { stand: 'Pince' }),
    backline(
      'toms',
      {
        fr: 'Tom {tom_1_diameter} × {tom_1_depth}',
        en: '{tom_1_diameter} × {tom_1_depth} rack tom'
      },
      { former: { fr: 'Tom 12"', en: '12" rack tom' } }
    )
  ],
  two_toms: [
    input('tom-1', 'TOM 1', 'e604', { stand: 'Pince' }),
    input('tom-2', 'TOM 2', 'e604', { stand: 'Pince' }),
    backline(
      'toms',
      {
        fr: 'Toms {tom_1_diameter} × {tom_1_depth} et {tom_2_diameter} × {tom_2_depth}',
        en: '{tom_1_diameter} × {tom_1_depth} and {tom_2_diameter} × {tom_2_depth} rack toms'
      },
      { former: { fr: 'Toms 10" et 12"', en: '10" and 12" rack toms' } }
    )
  ]
}

/** A ride's mic, unchecked: the kits' own, and a stand's when its cymbal is a ride (#1538). */
const RIDE_MIC = input('ride', 'RIDE', 'SM81', {
  stand: 'Petit pied perche',
  phantom: true,
  checked: false
})

/** A stand's rows by its cymbal's type, beside its own: a ride brings its mic. */
const BY_CYMBAL_TYPE = { type: { ride: [RIDE_MIC] } }

/** A kick's rows for its pedal and its toms: the inputs first, then the lines of backline. */
function kickItems({ pedal, toms }) {
  const tomRows = KICK_TOMS[toms]

  return [
    input('kick-in', 'KICK IN', 'Beta 91A', { phantom: true }),
    input('kick-out', 'KICK OUT', 'Beta 52A', { stand: 'Petit pied perche' }),
    ...tomRows.filter((row) => row.list === 'inputs'),
    KICK_LINES[pedal],
    ...tomRows.filter((row) => row.list === 'backline')
  ]
}

export const SUGGESTIONS = {
  drum_kit: {
    group: 'drums',
    role: 'kit',
    items: [
      input('kick-in', 'KICK IN', 'Beta 91A', { phantom: true }),
      input('kick-out', 'KICK OUT', 'Beta 52A', { stand: 'Petit pied perche' }),
      input('snare-top', 'SNARE TOP', 'SM57', { stand: 'Petit pied perche' }),
      input('snare-bottom', 'SNARE BOTTOM', 'e604', { stand: 'Pince', checked: false }),
      input('hi-hat', 'HI-HAT', 'SM81', { stand: 'Petit pied perche', phantom: true }),
      input('tom-1', 'TOM 1', 'e604', { stand: 'Pince' }),
      input('tom-2', 'TOM 2', 'e604', { stand: 'Pince' }),
      input('floor-tom', 'FLOOR TOM', 'e604', { stand: 'Pince' }),
      RIDE_MIC,
      input('oh', 'OH', 'KM 184', { stand: 'Grand pied perche', phantom: true, stereo: true }),
      backline('kick', { fr: 'Grosse caisse 22" et sa pédale', en: '22" kick drum and pedal' }),
      backline('snare', { fr: 'Caisse claire 14" et son pied', en: '14" snare drum and stand' }),
      backline('hi-hat', { fr: 'Charleston et son pied', en: 'Hi-hat and stand' }),
      backline('toms', { fr: 'Toms 10", 12" et 16"', en: '10", 12" and 16" toms' }),
      backline('cymbals', { fr: 'Pieds de cymbale perche', en: 'Boom cymbal stands' }, { qty: 2 }),
      backline('rug', { fr: 'Tapis de batterie', en: 'Drum rug' }),
      backline('throne', { fr: 'Siège de batterie', en: 'Drum throne' })
    ]
  },
  // A part of a kit shares the kit's keys for the same gear, so beside a kit it starts unchecked.
  drum_stool: {
    group: 'drums',
    role: 'kit-part',
    items: [backline('throne', { fr: 'Siège de batterie', en: 'Drum throne' })]
  },
  drum_kit_jazz: {
    group: 'drums',
    role: 'kit',
    items: [
      input('kick', 'KICK', 'Beta 52A', { stand: 'Petit pied perche' }),
      input('snare', 'SNARE', 'SM57', { stand: 'Petit pied perche' }),
      input('hi-hat', 'HI-HAT', 'SM81', {
        stand: 'Petit pied perche',
        phantom: true,
        checked: false
      }),
      input('tom', 'TOM', 'e604', { stand: 'Pince', checked: false }),
      input('floor-tom', 'FLOOR TOM', 'e604', { stand: 'Pince', checked: false }),
      input('oh', 'OH', 'KM 184', { stand: 'Grand pied perche', phantom: true, stereo: true }),
      backline('kick', { fr: 'Grosse caisse 18" et sa pédale', en: '18" kick drum and pedal' }),
      backline('snare', { fr: 'Caisse claire 14" et son pied', en: '14" snare drum and stand' }),
      backline('toms', { fr: 'Tom 12" et tom basse 14"', en: '12" rack tom and 14" floor tom' }),
      backline('hi-hat', { fr: 'Charleston et son pied', en: 'Hi-hat and stand' }),
      backline('cymbals', { fr: 'Pieds de cymbale perche', en: 'Boom cymbal stands' }, { qty: 2 }),
      backline('rug', { fr: 'Tapis de batterie', en: 'Drum rug' }),
      backline('throne', { fr: 'Siège de batterie', en: 'Drum throne' })
    ]
  },
  drum_kit_double: {
    group: 'drums',
    role: 'kit',
    items: [
      input('kick-l', 'KICK L', 'Beta 91A', { phantom: true }),
      input('kick-r', 'KICK R', 'Beta 91A', { phantom: true }),
      input('snare-top', 'SNARE TOP', 'SM57', { stand: 'Petit pied perche' }),
      input('snare-bottom', 'SNARE BOTTOM', 'e604', { stand: 'Pince', checked: false }),
      input('hi-hat', 'HI-HAT', 'SM81', { stand: 'Petit pied perche', phantom: true }),
      input('tom-1', 'TOM 1', 'e604', { stand: 'Pince' }),
      input('tom-2', 'TOM 2', 'e604', { stand: 'Pince' }),
      input('floor-tom-1', 'FLOOR TOM 1', 'e604', { stand: 'Pince' }),
      input('floor-tom-2', 'FLOOR TOM 2', 'e604', { stand: 'Pince' }),
      RIDE_MIC,
      input('oh', 'OH', 'KM 184', { stand: 'Grand pied perche', phantom: true, stereo: true }),
      backline(
        'kicks',
        { fr: 'Grosse caisse 22" et sa pédale', en: '22" kick drum and pedal' },
        { qty: 2 }
      ),
      backline('snare', { fr: 'Caisse claire 14" et son pied', en: '14" snare drum and stand' }),
      backline('hi-hat', { fr: 'Charleston et son pied', en: 'Hi-hat and stand' }),
      backline('toms', { fr: 'Toms 12" et 13"', en: '12" and 13" rack toms' }),
      backline('floor-toms', { fr: 'Toms basses 16" et 18"', en: '16" and 18" floor toms' }),
      backline('cymbals', { fr: 'Pieds de cymbale perche', en: 'Boom cymbal stands' }, { qty: 4 }),
      backline('rug', { fr: 'Grand tapis de batterie', en: 'Large drum rug' }),
      backline('throne', { fr: 'Siège de batterie', en: 'Drum throne' })
    ]
  },
  drum_kit_electronic: {
    group: 'drums',
    role: 'kit',
    items: [
      input('drums', 'DRUMS', 'DI stéréo', { stereo: true }),
      backline('kit', {
        fr: 'Rack et pads de batterie électronique',
        en: 'Electronic drum rack and pads'
      }),
      backline('module', { fr: 'Module de batterie électronique', en: 'Electronic drum module' }),
      backline('pedals', {
        fr: 'Pédales de grosse caisse et de charleston',
        en: 'Kick and hi-hat pedals'
      }),
      backline('rug', { fr: 'Tapis de batterie', en: 'Drum rug' }, { checked: false }),
      backline('throne', { fr: 'Siège de batterie', en: 'Drum throne' })
    ]
  },
  kick_drum: {
    group: 'drums',
    role: 'kit-part',
    items: kickItems(choicesIn(VARIANTS.kick_drum, null)),
    // Each version's own rows (#1528), under the kit's keys like the default's.
    variants: Object.fromEntries(
      variantsOf(VARIANTS.kick_drum).map((variant) => [
        variant,
        kickItems(choicesIn(VARIANTS.kick_drum, variant))
      ])
    )
  },
  snare_drum: {
    group: 'drums',
    role: 'kit-part',
    items: [
      input('snare-top', 'SNARE TOP', 'SM57', { stand: 'Petit pied perche' }),
      input('snare-bottom', 'SNARE BOTTOM', 'e604', { stand: 'Pince', checked: false }),
      backline(
        'snare',
        {
          fr: 'Caisse claire {diameter} × {depth} et son pied',
          en: '{diameter} × {depth} snare drum and stand'
        },
        { former: { fr: 'Caisse claire 14" et son pied', en: '14" snare drum and stand' } }
      )
    ]
  },
  floor_tom: {
    group: 'drums',
    role: 'kit-part',
    items: [
      input('floor-tom', 'FLOOR TOM', 'e604', { stand: 'Pince' }),
      backline(
        'toms',
        { fr: 'Tom basse {diameter} × {depth}', en: '{diameter} × {depth} floor tom' },
        { former: { fr: 'Tom basse 16"', en: '16" floor tom' } }
      )
    ]
  },
  // A tom more than the kit's own: its keys are not the kit's, so beside a kit it starts checked.
  tom_stand: {
    group: 'drums',
    items: [
      input('tom', 'TOM', 'e604', { stand: 'Pince' }),
      backline(
        'tom-stand',
        {
          fr: 'Tom {diameter} × {depth} et son pied de caisse claire',
          en: '{diameter} × {depth} tom and snare stand'
        },
        { former: { fr: 'Tom 12" et son pied de caisse claire', en: '12" tom and snare stand' } }
      )
    ]
  },
  hi_hat: {
    group: 'drums',
    role: 'kit-part',
    items: [
      input('hi-hat', 'HI-HAT', 'SM81', { stand: 'Petit pied perche', phantom: true }),
      backline(
        'hi-hat',
        { fr: 'Charleston {diameter} et son pied', en: '{diameter} hi-hat and stand' },
        { former: { fr: 'Charleston 14" et son pied', en: '14" hi-hat and stand' } }
      )
    ]
  },
  // A cymbal's line asks the venue for its stand alone: drummers usually bring their cymbals.
  cymbal_straight: {
    group: 'drums',
    role: 'kit-part',
    items: [backline('cymbals', { fr: 'Pied de cymbale droit', en: 'Straight cymbal stand' })],
    byProperty: BY_CYMBAL_TYPE
  },
  cymbal_boom: {
    group: 'drums',
    role: 'kit-part',
    items: [backline('cymbals', { fr: 'Pied de cymbale perche', en: 'Boom cymbal stand' })],
    byProperty: BY_CYMBAL_TYPE
  },
  // One side of a kit's stereo OH: OH L or OH R beside another overhead of its group.
  overhead_mic: {
    group: 'drums',
    role: 'kit-part',
    items: [input('oh', 'OH', 'KM 184', { stand: 'Grand pied perche', phantom: true })]
  },
  drum_rug: {
    group: 'drums',
    role: 'kit-part',
    // Its size follows, the rug's own (#1527).
    items: [backline('rug', { fr: 'Tapis de batterie', en: 'Drum rug' })]
  },
  drum_shield: {
    group: 'drums',
    items: [
      backline('shield', { fr: 'Paravent de batterie, 5 panneaux', en: 'Drum shield, 5 panels' })
    ]
  },
  drum_pad: {
    group: 'drums',
    items: [
      input('pad', 'PAD', 'DI stéréo', { stereo: true }),
      backline('stand', { fr: 'Pied de caisse claire pour le pad', en: 'Snare stand for the pad' })
    ]
  },
  double_pedal: {
    group: 'drums',
    role: 'kit-part',
    items: [backline('pedal', { fr: 'Double pédale de grosse caisse', en: 'Double kick pedal' })]
  }
}

/**
 * The drums' inputs in a kit's order (#1538), as the rows of one group come: kick, snare, hi-hat, rack
 * toms, floor toms, ride, overheads. Several of one series in a group are told apart, a pair `sides`
 * by side as the audience sees it, else numbered as the drummer counts them, from their left.
 */
export const KIT_SERIES = [
  { name: 'KICK IN', keys: ['kick-in'], sides: true },
  { name: 'KICK OUT', keys: ['kick-out'], sides: true },
  { name: 'KICK', keys: ['kick', 'kick-l', 'kick-r'], sides: true },
  { name: 'SNARE TOP', keys: ['snare-top'] },
  { name: 'SNARE BOTTOM', keys: ['snare-bottom'] },
  { name: 'SNARE', keys: ['snare'] },
  { name: 'HI-HAT', keys: ['hi-hat'] },
  { name: 'TOM', keys: ['tom-1', 'tom-2', 'tom'] },
  { name: 'FLOOR TOM', keys: ['floor-tom', 'floor-tom-1', 'floor-tom-2'] },
  { name: 'RIDE', keys: ['ride'] },
  { name: 'OH', keys: ['oh'], sides: true }
]
