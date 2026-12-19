import { backline, input } from '../../suggestionRows.js'

const electricRows = () => [
  input('di', 'GTR DI', 'DI active', { phantom: true }),
  input('stereo', 'GTR', 'DI stéréo', { stereo: true, checked: false }),
  backline('stand', { fr: 'Stand guitare', en: 'Guitar stand' })
]

const bassRows = () => [
  input('di', 'BASS DI', 'DI active', { phantom: true }),
  backline('stand', { fr: 'Stand basse', en: 'Bass stand' })
]

export const SUGGESTIONS = {
  electric_guitar: { group: 'guitars', role: 'electric-guitar', items: electricRows() },
  acoustic_guitar: {
    group: 'guitars',
    items: [
      input('di', 'AC GTR DI', 'DI active', { phantom: true }),
      input('mic', 'AC GTR MIC', 'KM 184', {
        stand: 'Petit pied perche',
        phantom: true,
        checked: false
      }),
      backline('stand', { fr: 'Stand guitare', en: 'Guitar stand' })
    ]
  },
  bass_guitar: { group: 'bass', role: 'bass', items: bassRows() },
  electric_guitar_single_cut: {
    group: 'guitars',
    role: 'electric-guitar',
    items: electricRows()
  },
  electric_guitar_hollow: { group: 'guitars', role: 'electric-guitar', items: electricRows() },
  electric_guitar_slab: { group: 'guitars', role: 'electric-guitar', items: electricRows() },
  classical_guitar: {
    group: 'guitars',
    items: [
      input('di', 'CLASS GTR DI', 'DI active', { phantom: true }),
      input('mic', 'CLASS GTR MIC', 'KM 184', {
        stand: 'Petit pied perche',
        phantom: true,
        checked: false
      }),
      backline('stand', { fr: 'Stand guitare', en: 'Guitar stand' }),
      backline('footstool', { fr: 'Repose-pied', en: 'Footstool' }, { checked: false })
    ]
  },
  bass_guitar_5: { group: 'bass', role: 'bass', items: bassRows() },
  acoustic_bass: {
    group: 'bass',
    role: 'bass',
    items: [
      input('di', 'BASS DI', 'DI active', { phantom: true }),
      input('mic', 'AC BASS MIC', 'C414', {
        stand: 'Petit pied perche',
        phantom: true,
        checked: false
      }),
      backline('stand', { fr: 'Stand basse', en: 'Bass stand' })
    ]
  },
  double_bass: {
    group: 'bass',
    role: 'bass',
    items: [
      input('di', 'DB DI', 'DI active', { phantom: true }),
      input('mic', 'DB MIC', 'C414', {
        stand: 'Petit pied perche',
        phantom: true,
        checked: false
      }),
      backline('stool', { fr: 'Tabouret haut', en: 'High stool' }, { checked: false })
    ]
  },
  pedal_steel: {
    group: 'guitars',
    role: 'electric-guitar',
    items: [
      input('di', 'STEEL DI', 'DI active', { phantom: true }),
      backline('seat', { fr: 'Siège de pedal steel', en: 'Pedal steel seat' })
    ]
  }
}
