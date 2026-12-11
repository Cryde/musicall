import { backline, input } from '../../suggestionRows.js'

export const SUGGESTIONS = {
  brass: {
    group: 'brass_strings',
    items: [
      input('trp', 'TRP', 'MD 421', { stand: 'Grand pied perche' }),
      input('sax', 'SAX', 'Beta 98', { stand: 'Pince', phantom: true, checked: false }),
      input('tbn', 'TBN', 'MD 421', { stand: 'Grand pied perche', checked: false })
    ]
  },
  trumpet: {
    group: 'brass_strings',
    items: [
      input('trp', 'TRP', 'MD 421', { stand: 'Grand pied perche' }),
      backline('stand', 'Stand trompette')
    ]
  },
  trombone: {
    group: 'brass_strings',
    items: [
      input('tbn', 'TBN', 'MD 421', { stand: 'Grand pied perche' }),
      backline('stand', 'Stand trombone')
    ]
  },
  saxophone_alto: {
    group: 'brass_strings',
    items: [
      input('sax', 'ALTO SAX', 'Beta 98', { stand: 'Pince', phantom: true }),
      input('mic', 'ALTO SAX MIC', 'MD 421', { stand: 'Grand pied perche', checked: false }),
      backline('stand', 'Stand saxophone')
    ]
  },
  saxophone_tenor: {
    group: 'brass_strings',
    items: [
      input('sax', 'TENOR SAX', 'Beta 98', { stand: 'Pince', phantom: true }),
      input('mic', 'TENOR SAX MIC', 'MD 421', { stand: 'Grand pied perche', checked: false }),
      backline('stand', 'Stand saxophone')
    ]
  },
  saxophone_baritone: {
    group: 'brass_strings',
    items: [
      input('sax', 'BARI SAX', 'MD 421', { stand: 'Grand pied perche' }),
      backline('stand', 'Stand saxophone baryton')
    ]
  },
  clarinet: {
    group: 'brass_strings',
    items: [
      input('cla', 'CLA', 'KM 184', { stand: 'Grand pied perche', phantom: true }),
      backline('stand', 'Stand clarinette')
    ]
  },
  flute: {
    group: 'brass_strings',
    items: [
      input('flute', 'FLUTE', 'KM 184', { stand: 'Grand pied perche', phantom: true }),
      backline('stand', 'Stand flûte')
    ]
  },
  oboe: {
    group: 'brass_strings',
    items: [
      input('oboe', 'OBOE', 'KM 184', { stand: 'Grand pied perche', phantom: true }),
      backline('stand', 'Stand hautbois')
    ]
  },
  bassoon: {
    group: 'brass_strings',
    items: [
      input('bsn', 'BSN', 'KM 184', { stand: 'Grand pied perche', phantom: true }),
      backline('stand', 'Stand basson')
    ]
  },
  french_horn: {
    group: 'brass_strings',
    items: [
      input('horn', 'HORN', 'MD 421', { stand: 'Grand pied perche' }),
      backline('stand', 'Stand cor')
    ]
  },
  tuba: {
    group: 'brass_strings',
    items: [
      input('tuba', 'TUBA', 'MD 421', { stand: 'Grand pied perche' }),
      backline('chair', 'Chaise sans accoudoirs')
    ]
  },
  harmonica: {
    group: 'brass_strings',
    items: [
      input('harmo', 'HARMO', 'SM58', { stand: 'Pied droit' }),
      backline('tray', 'Tablette pour harmonicas', { checked: false })
    ]
  }
}
