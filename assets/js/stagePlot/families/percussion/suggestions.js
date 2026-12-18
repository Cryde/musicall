import { backline, input } from '../../suggestionRows.js'

export const SUGGESTIONS = {
  congas: {
    group: 'percussion',
    items: [
      input('conga-1', 'CONGA 1', 'Beta 98', { stand: 'Pince', phantom: true }),
      input('conga-2', 'CONGA 2', 'Beta 98', { stand: 'Pince', phantom: true }),
      input('perc-oh', 'PERC OH', 'KM 184', {
        stand: 'Grand pied perche',
        phantom: true,
        checked: false
      }),
      backline('congas', { fr: 'Congas et leurs stands', en: 'Congas and their stands' })
    ]
  },
  cajon: {
    group: 'percussion',
    items: [
      input('cajon-in', 'CAJON IN', 'Beta 91A', { phantom: true }),
      input('cajon-front', 'CAJON FRONT', 'e604', { stand: 'Petit pied perche', checked: false }),
      backline('cajon', { fr: 'Cajón', en: 'Cajon' })
    ]
  },
  bongos: {
    group: 'percussion',
    items: [
      input('bongos', 'BONGOS', 'Beta 56A', { stand: 'Petit pied perche' }),
      backline('stand', { fr: 'Stand de bongos', en: 'Bongo stand' })
    ]
  },
  djembe: {
    group: 'percussion',
    items: [
      input('top', 'DJEMBE TOP', 'Beta 56A', { stand: 'Petit pied perche' }),
      input('bottom', 'DJEMBE BOTTOM', 'Beta 91A', { phantom: true, checked: false }),
      backline('djembe', { fr: 'Djembé', en: 'Djembe' })
    ]
  },
  darbuka: {
    group: 'percussion',
    items: [
      input('darbuka', 'DARBUKA', 'SM57', { stand: 'Petit pied perche' }),
      backline('chair', { fr: 'Chaise sans accoudoirs', en: 'Armless chair' })
    ]
  },
  timbales: {
    group: 'percussion',
    items: [
      input('timbales', 'TIMBALES', 'MD 421', { stand: 'Petit pied perche' }),
      backline('timbales', {
        fr: 'Timbales et leur stand, avec cloche',
        en: 'Timbales and their stand, with a cowbell'
      })
    ]
  },
  timpani: {
    group: 'percussion',
    items: [
      input('timp', 'TIMP', 'C414', { stand: 'Grand pied perche', phantom: true, stereo: true }),
      backline('timpani', { fr: "Paire de timbales d'orchestre", en: 'Pair of timpani' }),
      backline('stool', { fr: 'Tabouret haut', en: 'High stool' }, { checked: false })
    ]
  },
  tambourine: {
    group: 'percussion',
    items: [
      input('tamb', 'TAMB', 'KM 184', {
        stand: 'Grand pied perche',
        phantom: true,
        checked: false
      }),
      backline('stand', { fr: 'Pied pour tambourin', en: 'Tambourine stand' })
    ]
  },
  frame_drum: {
    group: 'percussion',
    items: [
      input('frame-drum', 'FRAME DRUM', 'KM 184', { stand: 'Petit pied perche', phantom: true }),
      backline('stand', { fr: 'Pied pour tambour sur cadre', en: 'Frame drum stand' })
    ]
  },
  percussion_table: {
    group: 'percussion',
    items: [
      input('perc-oh', 'PERC OH', 'KM 184', {
        stand: 'Grand pied perche',
        phantom: true,
        stereo: true
      }),
      backline('table', {
        fr: "Table de percussions couverte d'un tissu",
        en: 'Percussion table covered with a cloth'
      })
    ]
  },
  cowbell: {
    group: 'percussion',
    items: [
      input('cowbell', 'COWBELL', 'SM57', { stand: 'Petit pied perche' }),
      backline('stand', { fr: 'Pied avec support de cloche', en: 'Stand with a cowbell mount' })
    ]
  },
  mark_tree: {
    group: 'percussion',
    items: [
      input('chimes', 'CHIMES', 'KM 184', {
        stand: 'Grand pied perche',
        phantom: true,
        checked: false
      }),
      backline('stand', { fr: 'Pied de carillon', en: 'Mark tree stand' })
    ]
  },
  gong: {
    group: 'percussion',
    items: [
      input('gong', 'GONG', 'C414', { stand: 'Grand pied perche', phantom: true }),
      backline('gong', { fr: 'Gong et son support', en: 'Gong and its stand' })
    ]
  },
  xylophone: {
    group: 'percussion',
    items: [
      input('xylo', 'XYLO', 'KM 184', {
        stand: 'Grand pied perche',
        phantom: true,
        stereo: true
      }),
      backline('xylophone', { fr: 'Xylophone', en: 'Xylophone' })
    ]
  },
  vibraphone: {
    group: 'percussion',
    items: [
      input('vibes', 'VIBES', 'KM 184', {
        stand: 'Grand pied perche',
        phantom: true,
        stereo: true
      }),
      backline('vibraphone', {
        fr: 'Vibraphone avec moteur et pédale',
        en: 'Vibraphone with motor and pedal'
      })
    ]
  }
}
