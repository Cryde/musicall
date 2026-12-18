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
      backline('stand', { fr: 'Stand trompette', en: 'Trumpet stand' })
    ]
  },
  trombone: {
    group: 'brass_strings',
    items: [
      input('tbn', 'TBN', 'MD 421', { stand: 'Grand pied perche' }),
      backline('stand', { fr: 'Stand trombone', en: 'Trombone stand' })
    ]
  },
  saxophone_alto: {
    group: 'brass_strings',
    items: [
      input('sax', 'ALTO SAX', 'Beta 98', { stand: 'Pince', phantom: true }),
      input('mic', 'ALTO SAX MIC', 'MD 421', { stand: 'Grand pied perche', checked: false }),
      backline('stand', { fr: 'Stand saxophone', en: 'Saxophone stand' })
    ]
  },
  saxophone_tenor: {
    group: 'brass_strings',
    items: [
      input('sax', 'TENOR SAX', 'Beta 98', { stand: 'Pince', phantom: true }),
      input('mic', 'TENOR SAX MIC', 'MD 421', { stand: 'Grand pied perche', checked: false }),
      backline('stand', { fr: 'Stand saxophone', en: 'Saxophone stand' })
    ]
  },
  saxophone_baritone: {
    group: 'brass_strings',
    items: [
      input('sax', 'BARI SAX', 'MD 421', { stand: 'Grand pied perche' }),
      backline('stand', { fr: 'Stand saxophone baryton', en: 'Baritone saxophone stand' })
    ]
  },
  clarinet: {
    group: 'brass_strings',
    items: [
      input('cla', 'CLA', 'KM 184', { stand: 'Grand pied perche', phantom: true }),
      backline('stand', { fr: 'Stand clarinette', en: 'Clarinet stand' })
    ]
  },
  flute: {
    group: 'brass_strings',
    items: [
      input('flute', 'FLUTE', 'KM 184', { stand: 'Grand pied perche', phantom: true }),
      backline('stand', { fr: 'Stand flûte', en: 'Flute stand' })
    ]
  },
  oboe: {
    group: 'brass_strings',
    items: [
      input('oboe', 'OBOE', 'KM 184', { stand: 'Grand pied perche', phantom: true }),
      backline('stand', { fr: 'Stand hautbois', en: 'Oboe stand' })
    ]
  },
  bassoon: {
    group: 'brass_strings',
    items: [
      input('bsn', 'BSN', 'KM 184', { stand: 'Grand pied perche', phantom: true }),
      backline('stand', { fr: 'Stand basson', en: 'Bassoon stand' })
    ]
  },
  french_horn: {
    group: 'brass_strings',
    items: [
      input('horn', 'HORN', 'MD 421', { stand: 'Grand pied perche' }),
      backline('stand', { fr: 'Stand cor', en: 'French horn stand' })
    ]
  },
  tuba: {
    group: 'brass_strings',
    items: [
      input('tuba', 'TUBA', 'MD 421', { stand: 'Grand pied perche' }),
      backline('chair', { fr: 'Chaise sans accoudoirs', en: 'Armless chair' })
    ]
  },
  harmonica: {
    group: 'brass_strings',
    items: [
      input('harmo', 'HARMO', 'SM58', { stand: 'Pied droit' }),
      backline('tray', { fr: 'Tablette pour harmonicas', en: 'Harmonica tray' }, { checked: false })
    ]
  }
}
