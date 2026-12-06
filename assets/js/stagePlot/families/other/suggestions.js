import { backline, input } from '../../suggestionRows.js'

export const SUGGESTIONS = {
  laptop: {
    group: 'machines',
    items: [
      input('playback', 'PLAYBACK', 'DI stéréo', { stereo: true }),
      input('click', 'CLICK', 'DI active', { phantom: true, checked: false })
    ]
  },
  music_stand: { group: 'other', items: [backline('stand', 'Pupitre')] },
  riser: { group: 'other', items: [backline('riser', 'Praticable')] }
}
