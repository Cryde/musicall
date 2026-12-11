import { backline, input } from '../../suggestionRows.js'

/** The existing guitar amp's rows, with this amp's own backline line. */
function guitarAmpRows(backlineName) {
  return [
    input('amp', 'GTR AMP', 'SM57', { stand: 'Petit pied perche' }),
    input('amp-2', 'GTR AMP 2', 'e906', { stand: 'Suspendu', checked: false }),
    backline('amp', backlineName)
  ]
}

export const SUGGESTIONS = {
  guitar_combo: {
    group: 'guitars',
    role: 'guitar-amp',
    items: guitarAmpRows('Combo guitare 2\u00a0×\u00a012')
  },
  guitar_combo_small: {
    group: 'guitars',
    role: 'guitar-amp',
    items: guitarAmpRows('Combo guitare 1\u00a0×\u00a012')
  },
  guitar_stack: {
    group: 'guitars',
    role: 'guitar-amp',
    items: guitarAmpRows('Ampli guitare, tête et deux baffles 4\u00a0×\u00a012')
  },
  bass_combo: {
    group: 'bass',
    role: 'bass-amp',
    items: [
      input('di', 'BASS DI', 'DI active', { phantom: true }),
      input('amp', 'BASS AMP', 'Beta 52A', { stand: 'Petit pied perche', checked: false }),
      backline('amp', 'Combo basse')
    ]
  },
  bass_cab: {
    group: 'bass',
    items: [
      input('amp', 'BASS AMP', 'Beta 52A', { stand: 'Petit pied perche', checked: false }),
      backline('cab', 'Baffle basse 4\u00a0×\u00a010')
    ]
  },
  acoustic_amp: {
    group: 'guitars',
    items: [
      input('di', 'AC AMP DI', 'Sortie DI ampli', { checked: false }),
      backline('amp', 'Ampli acoustique')
    ]
  },
  keyboard_amp: { group: 'keys', items: [backline('amp', 'Ampli clavier')] },
  pedalboard: { group: 'guitars', items: [backline('board', "Pédalier d'effets")] }
}
