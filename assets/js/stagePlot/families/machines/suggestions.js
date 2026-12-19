import { backline, input, output } from '../../suggestionRows.js'

const djRows = () => [
  input('dj', 'DJ', 'DI stéréo', { stereo: true }),
  output('monitor', { fr: 'RETOUR DJ', en: 'DJ MON' }, 'Wedge 15"'),
  backline('table', { fr: 'Table DJ', en: 'DJ table' })
]

export const SUGGESTIONS = {
  dj_decks: { group: 'machines', items: djRows() },
  dj_controller: { group: 'machines', items: djRows() },
  sampler: {
    group: 'machines',
    items: [
      input('sampler', 'SAMPLER', 'DI stéréo', { stereo: true }),
      backline('stand', { fr: 'Pied de sampler', en: 'Sampler stand' })
    ]
  },
  drum_machine: {
    group: 'machines',
    items: [
      input('drum-machine', 'DRUM MACHINE', 'DI stéréo', { stereo: true }),
      backline('stand', { fr: 'Pied ou table', en: 'Stand or table' })
    ]
  }
}
