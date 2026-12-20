import { choicesOf } from '../../variantChoices.js'

export const TAGS = {
  vocal_mic: {
    fr: 'chant voix micro sm58 pied lead choeurs',
    en: 'vocal mic microphone voice sm58 stand boom lead backing vocals'
  },
  instrument_mic: {
    fr: 'micro instrument ampli sm57 prise de son',
    en: 'instrument mic microphone amp sm57 miking'
  },
  di_box: {
    fr: 'di boitier de direct ligne',
    en: 'di box direct input injection line'
  },
  wedge_monitor: {
    fr: 'retour de scene wedge enceinte bain de pied',
    en: 'wedge monitor floor monitor speaker foldback'
  },
  pa_speaker: {
    fr: 'enceinte sur pied sono facade diffusion haut-parleur',
    en: 'pa speaker on stand loudspeaker front of house tripod'
  },
  subwoofer: {
    fr: 'caisson de basse sub subwoofer basses sono',
    en: 'subwoofer sub bass bin pa'
  },
  in_ear_pack: {
    fr: 'in-ear iem oreillettes retour hf',
    en: 'in-ear iem in ear monitors earpieces beltpack wireless rf'
  },
  mixing_desk: {
    fr: 'console table de mixage regie facade',
    en: 'mixing desk console mixer foh front of house'
  },
  io_rack: {
    fr: 'stagebox rack boitier de scene multipaire',
    en: 'stagebox stage box io rack multicore snake'
  }
}

/** The choices an entry's element offers in « Propriétés »: a rack's height in units (#1539). */
export const VARIANTS = choicesOf({ io_rack: ['rack_size'] })
