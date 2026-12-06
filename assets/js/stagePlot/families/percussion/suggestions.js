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
      backline('congas', 'Congas et leurs stands')
    ]
  },
  cajon: {
    group: 'percussion',
    items: [
      input('cajon-in', 'CAJON IN', 'Beta 91A', { phantom: true }),
      input('cajon-front', 'CAJON FRONT', 'e604', { stand: 'Petit pied perche', checked: false }),
      backline('cajon', 'Cajón')
    ]
  },
  bongos: {
    group: 'percussion',
    items: [
      input('bongos', 'BONGOS', 'Beta 56A', { stand: 'Petit pied perche' }),
      backline('stand', 'Stand de bongos')
    ]
  },
  djembe: {
    group: 'percussion',
    items: [
      input('top', 'DJEMBE TOP', 'Beta 56A', { stand: 'Petit pied perche' }),
      input('bottom', 'DJEMBE BOTTOM', 'Beta 91A', { phantom: true, checked: false }),
      backline('djembe', 'Djembé')
    ]
  },
  darbuka: {
    group: 'percussion',
    items: [
      input('darbuka', 'DARBUKA', 'SM57', { stand: 'Petit pied perche' }),
      backline('chair', 'Chaise sans accoudoirs')
    ]
  },
  timbales: {
    group: 'percussion',
    items: [
      input('timbales', 'TIMBALES', 'MD 421', { stand: 'Petit pied perche' }),
      backline('timbales', 'Timbales et leur stand, avec cloche')
    ]
  },
  timpani: {
    group: 'percussion',
    items: [
      input('timp', 'TIMP', 'C414', { stand: 'Grand pied perche', phantom: true, stereo: true }),
      backline('timpani', "Paire de timbales d'orchestre"),
      backline('stool', 'Tabouret haut', { checked: false })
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
      backline('stand', 'Pied pour tambourin')
    ]
  },
  frame_drum: {
    group: 'percussion',
    items: [
      input('frame-drum', 'FRAME DRUM', 'KM 184', { stand: 'Petit pied perche', phantom: true }),
      backline('stand', 'Pied pour tambour sur cadre')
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
      backline('table', "Table de percussions couverte d'un tissu")
    ]
  },
  cowbell: {
    group: 'percussion',
    items: [
      input('cowbell', 'COWBELL', 'SM57', { stand: 'Petit pied perche' }),
      backline('stand', 'Pied avec support de cloche')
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
      backline('stand', 'Pied de carillon')
    ]
  },
  gong: {
    group: 'percussion',
    items: [
      input('gong', 'GONG', 'C414', { stand: 'Grand pied perche', phantom: true }),
      backline('gong', 'Gong et son support')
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
      backline('xylophone', 'Xylophone')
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
      backline('vibraphone', 'Vibraphone avec moteur et pédale')
    ]
  }
}
