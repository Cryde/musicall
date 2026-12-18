import { backline, input } from '../../suggestionRows.js'

/** A guitar amp's rows, with this amp's own backline line. */
function guitarAmpRows(backlineName) {
  return [
    input('amp', 'GTR AMP', 'SM57', { stand: 'Petit pied perche' }),
    input('amp-2', 'GTR AMP 2', 'e906', { stand: 'Suspendu', checked: false }),
    backline('amp', backlineName)
  ]
}

/** A bass amp's rows: its DI, a mic on its cabinet, and its own backline line. */
function bassAmpRows(backlineName) {
  return [
    input('di', 'BASS DI', 'DI active', { phantom: true }),
    input('amp', 'BASS AMP', 'Beta 52A', { stand: 'Petit pied perche', checked: false }),
    backline('amp', backlineName)
  ]
}

export const SUGGESTIONS = {
  guitar_amp: {
    group: 'guitars',
    role: 'guitar-amp',
    items: guitarAmpRows({ fr: 'Ampli guitare', en: 'Guitar amp' })
  },
  bass_amp: {
    group: 'bass',
    role: 'bass-amp',
    items: bassAmpRows({ fr: 'Ampli basse, tête et baffle', en: 'Bass amp, head and cab' })
  },
  guitar_combo: {
    group: 'guitars',
    role: 'guitar-amp',
    items: guitarAmpRows({
      fr: 'Combo guitare 2\u00a0×\u00a012',
      en: 'Guitar combo 2\u00a0×\u00a012'
    })
  },
  guitar_combo_small: {
    group: 'guitars',
    role: 'guitar-amp',
    items: guitarAmpRows({
      fr: 'Combo guitare 1\u00a0×\u00a012',
      en: 'Guitar combo 1\u00a0×\u00a012'
    })
  },
  guitar_stack: {
    group: 'guitars',
    role: 'guitar-amp',
    items: guitarAmpRows({
      fr: 'Ampli guitare, tête et deux baffles 4\u00a0×\u00a012',
      en: 'Guitar amp, head and two 4\u00a0×\u00a012 cabs'
    })
  },
  bass_combo: {
    group: 'bass',
    role: 'bass-amp',
    items: bassAmpRows({ fr: 'Combo basse', en: 'Bass combo' })
  },
  bass_cab: {
    group: 'bass',
    items: [
      input('amp', 'BASS AMP', 'Beta 52A', { stand: 'Petit pied perche', checked: false }),
      backline('cab', { fr: 'Baffle basse 4\u00a0×\u00a010', en: 'Bass cab 4\u00a0×\u00a010' })
    ]
  },
  acoustic_amp: {
    group: 'guitars',
    items: [
      input('di', 'AC AMP DI', 'Sortie DI ampli', { checked: false }),
      backline('amp', { fr: 'Ampli acoustique', en: 'Acoustic amp' })
    ]
  },
  keyboard_amp: {
    group: 'keys',
    items: [backline('amp', { fr: 'Ampli clavier', en: 'Keyboard amp' })]
  },
  pedalboard: {
    group: 'guitars',
    items: [backline('board', { fr: "Pédalier d'effets", en: 'Effects pedalboard' })]
  }
}
