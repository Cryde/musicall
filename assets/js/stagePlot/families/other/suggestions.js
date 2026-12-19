import { backline, input } from '../../suggestionRows.js'

export const SUGGESTIONS = {
  laptop: {
    group: 'machines',
    items: [
      input('playback', 'PLAYBACK', 'DI stéréo', { stereo: true }),
      input('click', 'CLICK', 'DI active', { phantom: true, checked: false })
    ]
  },
  music_stand: { group: 'other', items: [backline('stand', { fr: 'Pupitre', en: 'Music stand' })] },
  riser: { group: 'other', items: [backline('riser', { fr: 'Praticable', en: 'Riser' })] }
}
