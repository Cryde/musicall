import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import {
  addedByLabel,
  choiceAfterTap,
  chosenOptionIds,
  optionsByVotes,
  pollMemberCount,
  pollOptionLabel,
  pollShare,
  withMyVotes,
  withPollChanged
} from './chatPoll.js'
import { LEA, MAX, NINA, pollOption, pollWith, VIEWER_ID } from './chatPoll.testHelper.js'

const hidden = (id, isMyVote = false) =>
  pollOption(id, [], { is_my_vote: isMyVote, vote_count: null, voters: null })

describe('pollShare', () => {
  it('fills a row by the members who chose it, not by the votes cast', () => {
    const poll = pollWith([pollOption('a', [MAX, LEA]), pollOption('b', [LEA])])

    assert.equal(pollMemberCount(poll), 3)
    assert.equal(Math.round(pollShare(poll, poll.options[0])), 67)
    assert.equal(Math.round(pollShare(poll, poll.options[1])), 33)
  })

  it('leaves the row empty while the results are hidden', () => {
    const poll = pollWith([hidden('a')], { are_results_hidden: true })
    assert.equal(pollShare(poll, poll.options[0]), 0)
  })
})

describe('optionsByVotes', () => {
  it('puts the most chosen first, ties in the order of the poll', () => {
    const poll = pollWith([
      pollOption('a', [LEA]),
      pollOption('b'),
      pollOption('c', [LEA, NINA]),
      pollOption('d', [NINA])
    ])

    assert.deepEqual(
      optionsByVotes(poll).map((option) => option.id),
      ['c', 'a', 'd', 'b']
    )
  })
})

describe('what an answer says', () => {
  it('names who added it, the viewer as « toi », and nobody for the creator own ones', () => {
    assert.equal(addedByLabel(pollOption('a', [], { added_by: LEA }), VIEWER_ID), 'Ajouté par Léa')
    assert.equal(addedByLabel(pollOption('a', [], { added_by: MAX }), VIEWER_ID), 'Ajouté par toi')
    assert.equal(addedByLabel(pollOption('a'), VIEWER_ID), null)
  })

  it('reads out the count and the names', () => {
    assert.equal(
      pollOptionLabel(pollOption('Nuit blanche', [LEA, MAX], { added_by: LEA }), VIEWER_ID),
      'Nuit blanche, Ajouté par Léa, 2 voix : Léa et toi'
    )
    assert.equal(pollOptionLabel(pollOption('Nuit blanche'), VIEWER_ID), 'Nuit blanche, 0 voix')
  })

  it('says nothing of the votes while they are hidden', () => {
    assert.equal(pollOptionLabel(hidden('Nuit blanche', true), VIEWER_ID), 'Nuit blanche')
  })
})

describe('choiceAfterTap', () => {
  it('adds an answer to the others when several are allowed', () => {
    const poll = pollWith([pollOption('a', [MAX]), pollOption('b')])

    assert.deepEqual(choiceAfterTap(poll, 'b'), ['a', 'b'])
  })

  it('moves the vote when only one is', () => {
    const poll = pollWith([pollOption('a', [MAX]), pollOption('b')], { allows_multiple: false })

    assert.deepEqual(choiceAfterTap(poll, 'b'), ['b'])
  })

  it('takes back an answer already chosen, in either kind', () => {
    for (const allowsMultiple of [true, false]) {
      const poll = pollWith([pollOption('a', [MAX]), pollOption('b')], {
        allows_multiple: allowsMultiple
      })
      assert.deepEqual(choiceAfterTap(poll, 'a'), [])
    }
  })
})

describe('withMyVotes', () => {
  it('moves the viewer from one answer to another and leaves the others where they are', () => {
    const poll = pollWith([pollOption('a', [MAX, LEA]), pollOption('b', [NINA])])

    assert.deepEqual(
      withMyVotes(poll, ['b'], VIEWER_ID),
      pollWith([pollOption('a', [LEA]), pollOption('b', [NINA, MAX])])
    )
  })

  it('counts the viewer among those who answered, then not any more', () => {
    const poll = pollWith([pollOption('a', [LEA])])

    const voted = withMyVotes(poll, ['a'], VIEWER_ID)
    assert.deepEqual(voted.answered, [LEA, MAX])
    assert.deepEqual(voted.not_answered, [NINA])

    const withdrawn = withMyVotes(voted, [], VIEWER_ID)
    assert.deepEqual(withdrawn.answered, [LEA])
    assert.deepEqual(withdrawn.not_answered, [NINA, MAX])
  })

  it('changes nothing for the answer the poll already holds, so it can be applied twice', () => {
    const poll = pollWith([pollOption('a', [MAX, LEA]), pollOption('b')])

    assert.deepEqual(withMyVotes(poll, chosenOptionIds(poll), VIEWER_ID), poll)
  })

  it('ticks the answer without giving away a count while the results are hidden', () => {
    const poll = pollWith([hidden('a'), hidden('b')], { are_results_hidden: true })

    const voted = withMyVotes(poll, ['a'], VIEWER_ID)

    assert.deepEqual(voted.options, [hidden('a', true), hidden('b')])
    assert.deepEqual(voted.answered, [MAX])
  })

  it('still moves the count when the profile has not loaded, without a name', () => {
    const poll = pollWith([pollOption('a', [LEA])])

    const voted = withMyVotes(poll, ['a'], undefined)

    assert.deepEqual(voted.options, [pollOption('a', [LEA], { is_my_vote: true, vote_count: 2 })])
    assert.deepEqual(voted.answered, poll.answered)
    assert.deepEqual(voted.not_answered, poll.not_answered)
  })

  it('does not mutate the poll it was given', () => {
    const poll = pollWith([pollOption('a', [LEA])])
    withMyVotes(poll, ['a'], VIEWER_ID)
    assert.deepEqual(poll, pollWith([pollOption('a', [LEA])]))
  })
})

describe('withPollChanged', () => {
  const close = (poll) => ({ ...poll, closed_datetime: '2026-12-27T10:00:00+00:00' })

  it('changes the poll of one message and keeps the others as they are', () => {
    const asked = { id: 'm1', poll: pollWith([pollOption('a')]) }
    const text = { id: 'm2', poll: null }

    const changed = withPollChanged([asked, text], 'm1', close)

    assert.deepEqual(changed[0], { ...asked, poll: close(asked.poll) })
    assert.equal(changed[1], text)
  })

  it('leaves alone a message whose poll is gone', () => {
    const deleted = { id: 'm1', poll: null, is_deleted: true }

    assert.deepEqual(withPollChanged([deleted], 'm1', close), [deleted])
  })
})
