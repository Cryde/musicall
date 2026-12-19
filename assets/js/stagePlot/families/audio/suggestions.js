import { input, output } from '../../suggestionRows.js'

// `naming`: how the element's own label names its rows, read by NAMING_RULES in utils/stagePlotPatch.js.
export const SUGGESTIONS = {
  vocal_mic: {
    group: 'vocals',
    naming: 'vocal',
    items: [input('vox', 'VOX', 'SM58', { stand: 'Grand pied perche' })]
  },
  // No group of their own: they join the source they stand next to.
  instrument_mic: {
    group: null,
    role: 'extra-input',
    naming: 'label',
    items: [input('line', 'MIC', 'SM57', { stand: 'Petit pied perche' })]
  },
  di_box: {
    group: null,
    role: 'extra-input',
    naming: 'label',
    items: [input('line', 'DI', 'DI active', { phantom: true })]
  },
  wedge_monitor: {
    group: 'monitors',
    naming: 'label',
    items: [output('monitor', { fr: 'RETOUR', en: 'MON' }, 'Wedge 15"')]
  },
  in_ear_pack: {
    group: 'monitors',
    naming: 'in-ear',
    items: [output('iem', 'IEM', 'In-ear HF stéréo', { stereo: true })]
  }
}
