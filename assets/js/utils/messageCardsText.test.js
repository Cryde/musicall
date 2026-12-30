import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { pollOption, pollWith } from './chatPoll.testHelper.js'
import { messageCardsText } from './messageCardsText.js'

const NOW = new Date('2026-12-20T12:00:00Z')
const task = {
  type: 'task',
  label: 'Louer la salle',
  is_available: true,
  task: { status: 'todo', due_date: null, assignees: [], is_archived: false }
}
const file = { type: 'file', label: 'maquette.mp3', is_available: true, file: {} }
const note = { type: 'note', label: 'Setlist du 9', is_available: false }

describe('messageCardsText', () => {
  it('says each card of a message, one after the other', () => {
    assert.equal(
      messageCardsText({ attachments: [task, file, note] }, NOW),
      'Louer la salle, À faire. maquette.mp3. Setlist du 9 (supprimé)'
    )
  })

  it('says a poll', () => {
    assert.equal(
      messageCardsText({ poll: pollWith([pollOption('a')]), attachments: [] }, NOW),
      'Sondage\u00a0: Quelle chanson ?, 0 réponse sur 3'
    )
  })

  it('is empty for a message without a card', () => {
    assert.equal(messageCardsText({ content: 'Salut' }, NOW), '')
  })
})
