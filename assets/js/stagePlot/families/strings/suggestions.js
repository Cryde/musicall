import { backline, input } from '../../suggestionRows.js'

export const SUGGESTIONS = {
  violin: {
    group: 'brass_strings',
    items: [
      input('vln', 'VLN', 'DPA 4099', { stand: 'Pince', phantom: true }),
      input('di', 'VLN DI', 'DI active', { phantom: true, checked: false })
    ]
  },
  viola: {
    group: 'brass_strings',
    items: [
      input('vla', 'VLA', 'DPA 4099', { stand: 'Pince', phantom: true }),
      input('di', 'VLA DI', 'DI active', { phantom: true, checked: false }),
      backline('stand', { fr: 'Stand alto', en: 'Viola stand' })
    ]
  },
  cello: {
    group: 'brass_strings',
    items: [
      input('vc', 'VC', 'DPA 4099', { stand: 'Pince', phantom: true }),
      input('di', 'VC DI', 'DI active', { phantom: true, checked: false }),
      backline('chair', { fr: 'Chaise sans accoudoirs', en: 'Armless chair' })
    ]
  },
  harp: {
    group: 'brass_strings',
    items: [
      input('harp', 'HARP', 'C414', { stand: 'Grand pied perche', phantom: true }),
      input('di', 'HARP DI', 'DI active', { phantom: true, checked: false }),
      backline('bench', { fr: 'Banquette de harpe', en: 'Harp bench' })
    ]
  },
  banjo: {
    group: 'guitars',
    items: [
      input('banjo', 'BANJO', 'KM 184', { stand: 'Petit pied perche', phantom: true }),
      input('di', 'BANJO DI', 'DI active', { phantom: true, checked: false }),
      backline('stand', { fr: 'Stand guitare', en: 'Guitar stand' })
    ]
  },
  mandolin: {
    group: 'guitars',
    items: [
      input('mando', 'MANDO', 'KM 184', { stand: 'Petit pied perche', phantom: true }),
      input('di', 'MANDO DI', 'DI active', { phantom: true, checked: false }),
      backline('stand', { fr: 'Stand mandoline', en: 'Mandolin stand' })
    ]
  },
  ukulele: {
    group: 'guitars',
    items: [
      input('di', 'UKE DI', 'DI active', { phantom: true }),
      input('mic', 'UKE MIC', 'KM 184', {
        stand: 'Petit pied perche',
        phantom: true,
        checked: false
      }),
      backline('stand', { fr: 'Stand ukulélé', en: 'Ukulele stand' })
    ]
  },
  bouzouki: {
    group: 'guitars',
    items: [
      input('di', 'BOUZOUKI DI', 'DI active', { phantom: true }),
      input('mic', 'BOUZOUKI MIC', 'KM 184', {
        stand: 'Petit pied perche',
        phantom: true,
        checked: false
      }),
      backline('stand', { fr: 'Stand guitare', en: 'Guitar stand' })
    ]
  },
  oud: {
    group: 'guitars',
    items: [
      input('oud', 'OUD', 'KM 184', { stand: 'Petit pied perche', phantom: true }),
      input('di', 'OUD DI', 'DI active', { phantom: true, checked: false }),
      backline('stand', { fr: 'Stand oud', en: 'Oud stand' })
    ]
  },
  sitar: {
    group: 'guitars',
    items: [
      input('sitar', 'SITAR', 'KM 184', { stand: 'Petit pied perche', phantom: true }),
      backline('rug', { fr: 'Tapis et coussin', en: 'Rug and cushion' })
    ]
  }
}
