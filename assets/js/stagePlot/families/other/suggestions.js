import { backline, input } from '../../suggestionRows.js'

// The laptop on its own plays the same: only its stand differs.
const LAPTOP = {
  group: 'machines',
  items: [
    input('playback', 'PLAYBACK', 'DI stéréo', { stereo: true }),
    input('click', 'CLICK', 'DI active', { phantom: true, checked: false })
  ]
}

export const SUGGESTIONS = {
  laptop: LAPTOP,
  laptop_alone: LAPTOP,
  music_stand: { group: 'other', items: [backline('stand', { fr: 'Pupitre', en: 'Music stand' })] },
  riser: { group: 'other', items: [backline('riser', { fr: 'Praticable', en: 'Riser' })] }
}
