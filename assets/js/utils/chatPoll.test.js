import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import {
  addedByLabel,
  canAddOption,
  choiceAfterTap,
  chosenOptionIds,
  isDatePoll,
  isPollMessage,
  notAnsweredNames,
  onlyWinner,
  optionsByVotes,
  optionText,
  POLL_MAX_OPTIONS,
  pollMemberCount,
  pollOptionLabel,
  pollResultOf,
  pollShare,
  pollText,
  rankedOptions,
  withMyVotes,
  withPollChanged
} from './chatPoll.js'
import {
  closedPollWith,
  datePollWith,
  LEA,
  MAX,
  NINA,
  noneOption,
  pollOption,
  pollWith,
  slotOption,
  VIEWER_ID
} from './chatPoll.testHelper.js'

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

describe('pollText', () => {
  const NOON = '2026-12-27T12:00:00+00:00'

  it('says the question and how many answered', () => {
    const poll = pollWith([pollOption('a', [MAX]), pollOption('b', [LEA])])
    assert.equal(pollText({ poll }), 'Sondage\u00a0: Quelle chanson ?, 2 réponses sur 3')

    const dates = datePollWith([slotOption('s1')])
    assert.equal(
      pollText({ poll: dates }),
      'Sondage de dates\u00a0: Enregistrement : Nuit blanche, 0 réponse sur 3'
    )
  })

  it('says that it is closed', () => {
    const poll = closedPollWith([pollOption('a', [MAX])])
    assert.equal(pollText({ poll }), 'Sondage\u00a0: Quelle chanson ?, Clôturé, 1 réponse')
  })

  it('says what a result decided: what was kept, else what came first', () => {
    const resultWith = (options) => ({
      poll_result: { question: 'Quand ?', options, closed_datetime: NOON }
    })
    const winner = pollOption('Mardi', [MAX, LEA], { is_winner: true })

    assert.equal(pollText(resultWith([winner])), 'Résultat : Quand ?, En tête\u00a0: Mardi')
    assert.equal(
      pollText(
        resultWith([
          { ...slotOption('s1', [MAX, LEA]), is_winner: true },
          slotOption('s2', [MAX], {
            is_kept: true,
            is_all_day: true,
            start_datetime: '2027-01-09T00:00:00+00:00',
            end_datetime: null
          })
        ])
      ),
      'Résultat : Quand ?, Retenu\u00a0: samedi 9 janvier, toute la journée'
    )
    assert.equal(pollText(resultWith([pollOption('Mardi')])), 'Résultat : Quand ?, Aucune réponse')
  })
})

describe('notAnsweredNames', () => {
  it('names everybody still awaited, the viewer as themselves', () => {
    const poll = pollWith([pollOption('a', [LEA])])

    assert.equal(notAnsweredNames(poll, VIEWER_ID), 'toi, Nina')
    assert.equal(notAnsweredNames(poll, LEA.id), 'Max, Nina')
  })

  it('is empty once everybody has answered', () => {
    assert.equal(notAnsweredNames(pollWith([pollOption('a', [MAX, LEA, NINA])]), VIEWER_ID), '')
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

describe('rankedOptions', () => {
  const places = (poll) => rankedOptions(poll).map(({ id, rank }) => [id, rank])

  it('gives one place to the answers level on votes, and skips the ones they took', () => {
    const poll = closedPollWith([
      pollOption('a', [LEA]),
      pollOption('b'),
      pollOption('c', [LEA, NINA]),
      pollOption('d', [MAX, NINA])
    ])

    assert.deepEqual(places(poll), [
      ['c', 1],
      ['d', 1],
      ['a', 3],
      ['b', 4]
    ])
  })

  it('ranks nothing when nobody voted', () => {
    assert.deepEqual(places(closedPollWith([pollOption('a'), pollOption('b')])), [
      ['a', null],
      ['b', null]
    ])
  })
})

describe('a date poll (#1646)', () => {
  it('is told from a question by its answers, a result having no kind of its own', () => {
    const { kind: _, ...result } = datePollWith([slotOption('a')])

    assert.equal(isDatePoll(result), true)
    assert.equal(isDatePoll(pollWith([pollOption('a')])), false)
  })

  it('says its answers in the words of the reader, not in those the server wrote', () => {
    assert.equal(optionText(noneOption()), 'Aucune ne me va')
    assert.equal(
      optionText(
        slotOption('Friday 8 January, all day', [], { is_all_day: true, end_datetime: null })
      ),
      'vendredi 8 janvier, toute la journée'
    )
    assert.equal(optionText(pollOption('Nuit blanche')), 'Nuit blanche')
  })

  it('leaves « Aucune ne me va » last and without a place, whatever its votes', () => {
    const poll = closedPollWith([
      noneOption([MAX, LEA, NINA]),
      slotOption('a'),
      slotOption('b', [LEA]),
      slotOption('c', [LEA])
    ])

    assert.deepEqual(
      rankedOptions(poll).map(({ id, rank }) => [id, rank]),
      [
        ['b', 1],
        ['c', 1],
        ['a', 3],
        ['none', null]
      ]
    )
  })

  it('gives a slot kept no place, whether or not it came first', () => {
    const poll = closedPollWith([
      slotOption('a', [LEA, MAX]),
      slotOption('b', [LEA], { is_kept: true })
    ])

    assert.deepEqual(
      rankedOptions(poll).map(({ id, rank }) => [id, rank]),
      [
        ['a', 1],
        ['b', null]
      ]
    )
  })

  it('drops « Aucune ne me va » from the ranking when nobody chose it', () => {
    const poll = closedPollWith([slotOption('a', [LEA]), slotOption('b'), noneOption()])

    assert.deepEqual(
      rankedOptions(poll).map((option) => option.id),
      ['a', 'b']
    )
  })

  it('ranks no slot when nobody can make any', () => {
    const poll = closedPollWith([slotOption('a'), slotOption('b'), noneOption([LEA])])

    assert.deepEqual(
      rankedOptions(poll).map(({ rank }) => rank),
      [null, null, null]
    )
  })

  it('swaps « Aucune ne me va » and the slots, which cannot go together', () => {
    const available = pollWith([slotOption('a', [MAX]), slotOption('b', [MAX]), noneOption()])
    const unavailable = pollWith([slotOption('a'), slotOption('b'), noneOption([MAX])])

    assert.deepEqual(choiceAfterTap(available, 'none'), ['none'])
    assert.deepEqual(choiceAfterTap(unavailable, 'a'), ['a'])
    assert.deepEqual(choiceAfterTap(unavailable, 'none'), [])
  })

  it('reads out who is absent and which slot was kept', () => {
    const kept = slotOption('a', [LEA], { is_kept: true, absent: [NINA], is_all_day: true })

    assert.equal(
      pollOptionLabel({ ...kept, slot: { ...kept.slot, end_datetime: null } }, VIEWER_ID),
      'vendredi 8 janvier, toute la journée, Nina absent, Retenu, 1 voix : Léa'
    )
  })
})

describe('canAddOption', () => {
  const slots = (count) => Array.from({ length: count }, (_, index) => slotOption(`s${index}`))

  it('follows the setting of the poll', () => {
    assert.equal(canAddOption(pollWith([pollOption('a')])), false)
    assert.equal(canAddOption(pollWith([pollOption('a')], { allows_member_options: true })), true)
  })

  it('stops at the most a poll takes, « Aucune ne me va » not counted (#1646)', () => {
    const adding = { allows_member_options: true }

    assert.equal(canAddOption(datePollWith(slots(POLL_MAX_OPTIONS - 1), adding)), true)
    assert.equal(canAddOption(datePollWith(slots(POLL_MAX_OPTIONS), adding)), false)
  })
})

describe('onlyWinner (#1646)', () => {
  const winner = (id) => pollOption(id, [LEA], { is_winner: true })
  const loser = pollOption('z', [], { is_winner: false })

  it('is the answer that came first alone', () => {
    assert.equal(onlyWinner(pollWith([loser, winner('Nuit blanche')])).label, 'Nuit blanche')
  })

  it('is nothing on a tie, or when nobody voted', () => {
    assert.equal(onlyWinner(pollWith([winner('a'), winner('b'), loser])), null)
    assert.equal(onlyWinner(pollWith([loser])), null)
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

  it('says which answers of a result came first (#1645)', () => {
    assert.equal(
      pollOptionLabel(pollOption('Nuit blanche', [LEA], { is_winner: true }), VIEWER_ID),
      'Nuit blanche, En tête, 1 voix : Léa'
    )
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

  it('leaves a closed poll alone, whatever lands after (#1645)', () => {
    const closed = { id: 'm1', poll: closedPollWith([pollOption('a', [LEA])]) }
    const vote = (poll) => withMyVotes(poll, ['a'], VIEWER_ID)

    assert.deepEqual(withPollChanged([closed], 'm1', vote), [closed])
  })
})

describe('pollResultOf', () => {
  const result = { poll: null, poll_result: { message_id: 'm1' }, reply_to: { id: 'm1' } }

  it('is what the message gives, until its poll is deleted', () => {
    assert.equal(pollResultOf(result), result.poll_result)
    assert.equal(isPollMessage(result), true)

    const orphan = { ...result, reply_to: { id: 'm1', is_deleted: true } }
    assert.equal(pollResultOf(orphan), null)
    assert.equal(isPollMessage(orphan), false)
  })

  it('is nothing on any other message, a direct one included, which has no such field', () => {
    assert.equal(pollResultOf({ content: 'ok', reply_to: null }), null)
    assert.equal(isPollMessage({ content: 'ok' }), false)
  })
})
