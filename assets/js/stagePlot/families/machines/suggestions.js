import { backline, input, onItsStand, output } from '../../suggestionRows.js'

const djRows = () => [
  input('dj', 'DJ', 'DI stéréo', { stereo: true }),
  output('monitor', { fr: 'RETOUR DJ', en: 'DJ MON' }, 'Wedge 15"'),
  backline('table', { fr: 'Table DJ', en: 'DJ table' })
]

export const SUGGESTIONS = {
  dj_decks: { group: 'machines', items: djRows() },
  dj_controller: { group: 'machines', ...onItsStand(djRows(), 'table') },
  sampler: {
    group: 'machines',
    ...onItsStand(
      [
        input('sampler', 'SAMPLER', 'DI stéréo', { stereo: true }),
        backline('stand', { fr: 'Pied de sampler', en: 'Sampler stand' })
      ],
      'stand'
    )
  },
  drum_machine: {
    group: 'machines',
    ...onItsStand(
      [
        input('drum-machine', 'DRUM MACHINE', 'DI stéréo', { stereo: true }),
        backline('stand', { fr: 'Pied ou table', en: 'Stand or table' })
      ],
      'stand'
    )
  }
}
