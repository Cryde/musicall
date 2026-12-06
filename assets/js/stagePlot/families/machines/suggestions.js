import { backline, input, output } from '../../suggestionRows.js'

const djRows = () => [
  input('dj', 'DJ', 'DI stéréo', { stereo: true }),
  output('monitor', 'RETOUR DJ', 'Wedge 15"'),
  backline('table', 'Table DJ')
]

export const SUGGESTIONS = {
  dj_decks: { group: 'machines', items: djRows() },
  dj_controller: { group: 'machines', items: djRows() },
  sampler: {
    group: 'machines',
    items: [
      input('sampler', 'SAMPLER', 'DI stéréo', { stereo: true }),
      backline('stand', 'Pied de sampler')
    ]
  },
  drum_machine: {
    group: 'machines',
    items: [
      input('drum-machine', 'DRUM MACHINE', 'DI stéréo', { stereo: true }),
      backline('stand', 'Pied ou table')
    ]
  }
}
