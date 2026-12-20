import { backline, input, onItsStand } from '../../suggestionRows.js'

export const SUGGESTIONS = {
  keyboard: {
    group: 'keys',
    items: [
      input('keys', 'KEYS', 'DI stéréo', { stereo: true }),
      input('keys-2', 'KEYS 2', 'DI stéréo', { stereo: true, checked: false }),
      input('synth', 'SYNTH', 'DI active', { phantom: true, checked: false }),
      backline('pedal', { fr: 'Pédale de sustain', en: 'Sustain pedal' })
    ]
  },
  keyboard_stand: {
    group: 'keys',
    items: [backline('stand', { fr: 'Stand de clavier', en: 'Keyboard stand' })]
  },
  keyboard_double: {
    group: 'keys',
    items: [
      input('keys', 'KEYS', 'DI stéréo', { stereo: true }),
      input('keys-2', 'KEYS 2', 'DI stéréo', { stereo: true }),
      backline('stand', { fr: 'Stand 2 niveaux', en: 'Two-tier keyboard stand' }),
      backline('sustain', { fr: 'Pédale de sustain', en: 'Sustain pedal' }),
      backline(
        'expression',
        { fr: "Pédale d'expression", en: 'Expression pedal' },
        { checked: false }
      )
    ]
  },
  grand_piano: {
    group: 'keys',
    items: [
      input('piano', 'PIANO', 'KM 184', {
        stand: 'Grand pied perche',
        phantom: true,
        stereo: true
      }),
      backline('piano', {
        fr: 'Piano à queue accordé le jour du concert',
        en: 'Grand piano, tuned on the day of the show'
      }),
      backline('bench', { fr: 'Banquette de piano', en: 'Piano bench' })
    ]
  },
  upright_piano: {
    group: 'keys',
    items: [
      input('piano', 'PIANO', 'KM 184', {
        stand: 'Grand pied perche',
        phantom: true,
        stereo: true
      }),
      backline('piano', {
        fr: 'Piano droit accordé le jour du concert',
        en: 'Upright piano, tuned on the day of the show'
      }),
      backline('bench', { fr: 'Banquette de piano', en: 'Piano bench' })
    ]
  },
  organ: {
    group: 'keys',
    items: [
      input('organ-top', 'ORGAN TOP', 'SM57', { stand: 'Grand pied perche', stereo: true }),
      input('organ-bass', 'ORGAN BASS', 'Beta 52A', { stand: 'Petit pied perche' }),
      input('organ-di', 'ORGAN DI', 'DI stéréo', { stereo: true, checked: false }),
      backline('organ', {
        fr: 'Orgue avec sa cabine rotative',
        en: 'Organ with its rotary speaker'
      }),
      backline('bench', { fr: "Banquette d'orgue", en: 'Organ bench' })
    ]
  },
  electric_piano: {
    group: 'keys',
    items: [
      input('ep', 'EP', 'DI stéréo', { stereo: true }),
      backline('sustain', { fr: 'Pédale de sustain', en: 'Sustain pedal' })
    ]
  },
  synth: {
    group: 'keys',
    ...onItsStand(
      [
        input('synth', 'SYNTH', 'DI stéréo', { stereo: true }),
        backline('stand', { fr: 'Stand de clavier', en: 'Keyboard stand' })
      ],
      'stand'
    )
  },
  accordion: {
    group: 'keys',
    items: [
      input('acco-r', 'ACCO R', 'DPA 4099', { stand: 'Pince', phantom: true }),
      input('acco-l', 'ACCO L', 'DPA 4099', { stand: 'Pince', phantom: true }),
      backline('chair', { fr: 'Chaise sans accoudoirs', en: 'Armless chair' })
    ]
  }
}
