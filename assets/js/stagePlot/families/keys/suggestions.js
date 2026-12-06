import { backline, input } from '../../suggestionRows.js'

export const SUGGESTIONS = {
  keyboard: {
    group: 'keys',
    items: [
      input('keys', 'KEYS', 'DI stéréo', { stereo: true }),
      input('keys-2', 'KEYS 2', 'DI stéréo', { stereo: true, checked: false }),
      input('synth', 'SYNTH', 'DI active', { phantom: true, checked: false }),
      backline('pedal', 'Pédale de sustain')
    ]
  },
  keyboard_stand: { group: 'keys', items: [backline('stand', 'Stand de clavier')] },
  keyboard_double: {
    group: 'keys',
    items: [
      input('keys', 'KEYS', 'DI stéréo', { stereo: true }),
      input('keys-2', 'KEYS 2', 'DI stéréo', { stereo: true }),
      backline('stand', 'Stand 2 niveaux'),
      backline('sustain', 'Pédale de sustain'),
      backline('expression', "Pédale d'expression", { checked: false })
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
      backline('piano', 'Piano à queue accordé le jour du concert'),
      backline('bench', 'Banquette de piano')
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
      backline('piano', 'Piano droit accordé le jour du concert'),
      backline('bench', 'Banquette de piano')
    ]
  },
  organ: {
    group: 'keys',
    items: [
      input('organ-top', 'ORGAN TOP', 'SM57', { stand: 'Grand pied perche', stereo: true }),
      input('organ-bass', 'ORGAN BASS', 'Beta 52A', { stand: 'Petit pied perche' }),
      input('organ-di', 'ORGAN DI', 'DI stéréo', { stereo: true, checked: false }),
      backline('organ', 'Orgue avec sa cabine rotative'),
      backline('bench', "Banquette d'orgue")
    ]
  },
  electric_piano: {
    group: 'keys',
    items: [
      input('ep', 'EP', 'DI stéréo', { stereo: true }),
      backline('sustain', 'Pédale de sustain')
    ]
  },
  synth: {
    group: 'keys',
    items: [
      input('synth', 'SYNTH', 'DI stéréo', { stereo: true }),
      backline('stand', 'Stand de clavier')
    ]
  },
  accordion: {
    group: 'keys',
    items: [
      input('acco-r', 'ACCO R', 'DPA 4099', { stand: 'Pince', phantom: true }),
      input('acco-l', 'ACCO L', 'DPA 4099', { stand: 'Pince', phantom: true }),
      backline('chair', 'Chaise sans accoudoirs')
    ]
  }
}
