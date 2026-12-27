import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { emptyPollDraft, pollFromDraft } from './chatPollDraft.js'

const draft = (question, ...options) => ({ ...emptyPollDraft(), question, options })

describe('pollFromDraft', () => {
  it('is what the API takes, trimmed and without the rows left blank', () => {
    assert.deepEqual(
      pollFromDraft(draft(' Quelle chanson ? ', ' Nuit blanche', '', ' ', 'Aube ')),
      {
        question: 'Quelle chanson ?',
        poll: {
          kind: 'question',
          options: ['Nuit blanche', 'Aube'],
          allows_multiple: true,
          allows_member_options: false,
          hides_results: false
        }
      }
    )
  })

  it('carries each setting', () => {
    const { poll } = pollFromDraft({
      ...draft('Quelle chanson ?', 'Nuit blanche', 'Aube'),
      settings: { allows_multiple: false, allows_member_options: true, hides_results: true }
    })

    assert.equal(poll.allows_multiple, false)
    assert.equal(poll.allows_member_options, true)
    assert.equal(poll.hides_results, true)
  })

  it('is nothing to send without a question or with fewer than two answers', () => {
    assert.equal(pollFromDraft(emptyPollDraft()), null)
    assert.equal(pollFromDraft(draft('  ', 'Nuit blanche', 'Aube')), null)
    assert.equal(pollFromDraft(draft('Quelle chanson ?', 'Nuit blanche', '  ')), null)
  })
})

describe('emptyPollDraft', () => {
  it('starts fresh each time', () => {
    emptyPollDraft().options[0] = 'Nuit blanche'

    assert.deepEqual(emptyPollDraft().options, ['', ''])
  })
})
