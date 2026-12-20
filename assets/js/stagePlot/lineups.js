import { inRiderLanguage } from '../utils/riderLanguage.js'

/**
 * Starter line-ups (#798): a whole band placed on an empty plot in one click, our own editorial
 * content. Positions are fractions of the stage, like a stored plot's, laid out for the default 8 m
 * width. A label is written in each rider language, or null for the catalogue's name. The order is
 * the order placed: a bass before its amp keeps the shared DI, and the rows of one group follow it.
 * A kit is placed as its tile places it, its pieces grouped around its point (#1538).
 */

const at = (icon, x, y, label = null, rotation = 0) => ({ icon, x, y, rotation, label })

// The vocal naming rule reads « lead » and « chœurs » or « back » (NAMING_RULES in stagePlotPatch.js).
const LEAD_VOCAL = { fr: 'Chant lead', en: 'Lead vocal' }
const BACKING_VOCAL = { fr: 'Chœurs', en: 'Backing vocal' }
const BASS_BACKING_VOCAL = { fr: 'Chœurs basse', en: 'Bass backing vocal' }
const GUITAR_BACKING_VOCAL = { fr: 'Chœurs guitare', en: 'Guitar backing vocal' }

/** A wedge named after its monitor mix, which names its row: « Retour 2 » makes « RETOUR 2 ». */
const wedge = (mix) => ({ fr: `Retour ${mix}`, en: `Mon ${mix}` })

export const LINEUPS = [
  {
    key: 'rock_four_piece',
    nameKey: 'band_space_tech_rider.lineups.rock_four_piece',
    elements: [
      at('drum_kit', 0.5, 0.225),
      at('bass_guitar', 0.2, 0.5),
      at('bass_amp', 0.2, 0.225),
      at('electric_guitar', 0.8, 0.5),
      at('guitar_amp', 0.8, 0.225),
      at('vocal_mic', 0.5, 0.675, LEAD_VOCAL),
      at('vocal_mic', 0.2, 0.675, BASS_BACKING_VOCAL),
      at('vocal_mic', 0.8, 0.675, GUITAR_BACKING_VOCAL),
      at('wedge_monitor', 0.2, 0.85, wedge(1)),
      at('wedge_monitor', 0.5, 0.85, wedge(2)),
      at('wedge_monitor', 0.8, 0.85, wedge(3))
    ]
  },
  {
    key: 'rock_five_piece_keys',
    nameKey: 'band_space_tech_rider.lineups.rock_five_piece_keys',
    elements: [
      at('drum_kit', 0.5, 0.225),
      at('bass_guitar', 0.3, 0.5),
      at('bass_amp', 0.3, 0.225),
      at('electric_guitar', 0.8, 0.5),
      at('guitar_amp', 0.8, 0.225),
      at('keyboard', 0.1, 0.5),
      at('vocal_mic', 0.5, 0.675, LEAD_VOCAL),
      at('vocal_mic', 0.3, 0.675, BASS_BACKING_VOCAL),
      at('vocal_mic', 0.8, 0.675, GUITAR_BACKING_VOCAL),
      at('wedge_monitor', 0.3, 0.85, wedge(1)),
      at('wedge_monitor', 0.5, 0.85, wedge(2)),
      at('wedge_monitor', 0.8, 0.85, wedge(3))
    ]
  },
  {
    key: 'acoustic_trio',
    nameKey: 'band_space_tech_rider.lineups.acoustic_trio',
    elements: [
      at('cajon', 0.5, 0.4),
      at('double_bass', 0.65, 0.5),
      at('acoustic_guitar', 0.35, 0.5),
      at('vocal_mic', 0.35, 0.675, LEAD_VOCAL),
      at('vocal_mic', 0.65, 0.675, BACKING_VOCAL),
      at('wedge_monitor', 0.35, 0.85, wedge(1)),
      at('wedge_monitor', 0.65, 0.85, wedge(2))
    ]
  },
  {
    key: 'solo_voice_guitar',
    nameKey: 'band_space_tech_rider.lineups.solo_voice_guitar',
    elements: [
      at('acoustic_guitar', 0.5, 0.5),
      at('vocal_mic', 0.5, 0.675),
      at('wedge_monitor', 0.5, 0.85)
    ]
  }
]

/** The elements of `lineup` as the editor places them, each label in the rider's `language`. */
export function lineupPlacements(lineup, language) {
  return lineup.elements.map((element) => ({
    ...element,
    label: element.label === null ? null : inRiderLanguage(element.label, language)
  }))
}
