import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { holdsUnlistedPoll, waitingPollCount, withOpenPollChanged } from './chatOpenPolls.js'
import {
  closedPollWith,
  datePollWith,
  LEA,
  MAX,
  NINA,
  openPollOf,
  pollOption,
  pollWith,
  slotOption
} from './chatPoll.testHelper.js'

const listed = [openPollOf('m1'), openPollOf('m2')]

describe('withOpenPollChanged (#1647)', () => {
  it('follows the counts and the answer of the card, one member with two choices counting once', () => {
    const poll = pollWith([pollOption('a', [LEA, MAX]), pollOption('b', [MAX])])

    assert.deepEqual(withOpenPollChanged(listed, 'm1', poll), [
      { ...listed[0], answered_count: 2, member_count: 3, has_answered: true },
      listed[1]
    ])
  })

  it('waits for the viewer again once they take their answer back', () => {
    const answered = [openPollOf('m1', { answered_count: 2, has_answered: true })]
    const poll = pollWith([pollOption('a', [LEA]), pollOption('b')])

    assert.deepEqual(withOpenPollChanged(answered, 'm1', poll), [
      openPollOf('m1', { answered_count: 1, has_answered: false })
    ])
  })

  it('counts who answered while the results are hidden', () => {
    const hidden = { vote_count: null, voters: null }
    const poll = pollWith(
      [pollOption('a', [], { ...hidden, is_my_vote: true }), pollOption('b', [], hidden)],
      { are_results_hidden: true, answered: [MAX, NINA], not_answered: [LEA] }
    )

    assert.deepEqual(withOpenPollChanged(listed, 'm2', poll)[1], {
      ...listed[1],
      answered_count: 2,
      member_count: 3,
      has_answered: true
    })
  })

  it('drops a poll that was closed, or is gone with its message', () => {
    assert.deepEqual(withOpenPollChanged(listed, 'm1', closedPollWith([pollOption('a')])), [
      listed[1]
    ])
    assert.deepEqual(withOpenPollChanged(listed, 'm2', null), [listed[0]])
  })

  it('leaves the bar alone when the poll is not on it', () => {
    assert.deepEqual(withOpenPollChanged(listed, 'm3', pollWith([pollOption('a')])), listed)
    assert.deepEqual(withOpenPollChanged(listed, 'm3', null), listed)
  })
})

describe('holdsUnlistedPoll (#1647)', () => {
  const open = { id: 'm3', poll: pollWith([pollOption('a')]) }

  it('sees an open poll the bar does not list yet', () => {
    assert.equal(holdsUnlistedPoll([{ id: 'text', poll: null }, open], listed), true)
  })

  it('has nothing to say of a listed poll, a closed one or a text', () => {
    const messages = [
      { id: 'm1', poll: open.poll },
      { id: 'closed', poll: closedPollWith([pollOption('a')]) },
      { id: 'text', poll: null }
    ]

    assert.equal(holdsUnlistedPoll(messages, listed), false)
  })
})

describe('a date poll whose slots go by (#1646)', () => {
  const past = slotOption('a', [], { is_past: true })
  const upcoming = slotOption('b')
  const messageWith = (...slots) => ({ id: 'm3', poll: datePollWith(slots) })

  it('belongs on the bar while one slot is still to come', () => {
    assert.equal(holdsUnlistedPoll([messageWith(past, upcoming)], listed), true)
  })

  it('is not asked for again once they all have, though it is still open', () => {
    assert.equal(holdsUnlistedPoll([messageWith(past, past)], listed), false)
  })
})

describe('waitingPollCount (#1647)', () => {
  it('counts the polls the viewer has not answered, whoever else did', () => {
    const answered = openPollOf('m3', { answered_count: 1, has_answered: true })

    assert.equal(waitingPollCount([...listed, answered]), 2)
    assert.equal(waitingPollCount([answered]), 0)
  })
})
