import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { readUpcomingOccurrences, upcomingOccurrencesOf, windowEndFor } from './chatAgendaDates.js'

/**
 * The dates the chat picker offers for a recurring entry (#1547). The agenda feed is a fake over a
 * fixed list of dates, so what is pinned is which ranges get read and which dates come back.
 * Run with `npm test`.
 */

const ENTRY = '3f2504e0-4f89-41d3-9a0c-0305e82c3301'
const NOW = new Date('2030-07-10T12:00:00Z')

function occurrence(date, entryId = ENTRY) {
  return {
    source: 'manual',
    source_id: entryId,
    datetime: `${date}T18:00:00+00:00`,
    metadata: { occurrence_date: date }
  }
}

/** Tuesdays from 2 July 2030, the 23rd removed, as the agenda feed lists them. */
const TUESDAYS = [
  '2030-07-02',
  '2030-07-09',
  '2030-07-16',
  '2030-07-30',
  '2030-08-06',
  '2030-08-13',
  '2030-08-20',
  '2030-08-27'
]

function fakeAgenda(dates = TUESDAYS) {
  const reads = []
  return {
    reads,
    fetchAgenda: async ({ from, to }) => {
      reads.push({ from, to })
      return dates
        .filter((date) => date >= from && date <= to)
        .map((date) => occurrence(date))
        .concat([
          { source: 'task', source_id: ENTRY, datetime: `${from}T00:00:00+00:00`, metadata: {} }
        ])
    }
  }
}

const WEEKLY = { id: ENTRY, recurrence_frequency: 'weekly', recurrence_until_date: null }

describe('windowEndFor', () => {
  it('spans as many steps of the frequency as dates wanted', () => {
    assert.equal(windowEndFor('2030-07-10', 'daily', 4), '2030-07-14')
    assert.equal(windowEndFor('2030-07-10', 'weekly', 4), '2030-08-07')
    assert.equal(windowEndFor('2030-07-10', 'monthly', 4), '2030-11-10')
    assert.equal(windowEndFor('2030-07-10', 'yearly', 4), '2034-07-10')
  })
})

describe('upcomingOccurrencesOf', () => {
  it('keeps the entry’s own dates still ahead, soonest first', () => {
    const items = [
      occurrence('2030-07-16'),
      occurrence('2030-07-09'),
      occurrence('2030-07-11', 'another-entry'),
      { source: 'task', source_id: ENTRY, datetime: '2030-07-12T00:00:00+00:00', metadata: {} },
      occurrence('2030-07-12')
    ]

    assert.deepEqual(
      upcomingOccurrencesOf(items, ENTRY, NOW).map((item) => item.metadata.occurrence_date),
      ['2030-07-12', '2030-07-16']
    )
  })
})

describe('readUpcomingOccurrences', () => {
  it('reads the next four dates, a removed one left out, and says where to go on', async () => {
    const agenda = fakeAgenda()

    const result = await readUpcomingOccurrences({
      ...agenda,
      entry: WEEKLY,
      from: '2030-07-10',
      count: 4,
      now: NOW
    })

    assert.deepEqual(
      result.occurrences.map((item) => item.metadata.occurrence_date),
      ['2030-07-16', '2030-07-30', '2030-08-06', '2030-08-13']
    )
    assert.deepEqual(agenda.reads, [
      { from: '2030-07-10', to: '2030-08-07' },
      { from: '2030-08-08', to: '2030-09-05' }
    ])
    assert.equal(result.nextFrom, '2030-08-13')
    assert.equal(result.hasMore, true)
  })

  it('goes on after the dates already offered, without repeating one', async () => {
    const agenda = fakeAgenda()

    const result = await readUpcomingOccurrences({
      ...agenda,
      entry: WEEKLY,
      from: '2030-08-13',
      count: 4,
      offered: ['2030-07-16', '2030-07-30', '2030-08-06', '2030-08-13'],
      now: NOW
    })

    assert.deepEqual(
      result.occurrences.map((item) => item.metadata.occurrence_date),
      ['2030-08-20', '2030-08-27']
    )
    assert.equal(result.hasMore, true)
  })

  it('stops at the end of the series and says there is nothing more', async () => {
    const agenda = fakeAgenda()

    const result = await readUpcomingOccurrences({
      ...agenda,
      entry: { ...WEEKLY, recurrence_until_date: '2030-08-06' },
      from: '2030-07-10',
      count: 4,
      now: NOW
    })

    assert.deepEqual(
      result.occurrences.map((item) => item.metadata.occurrence_date),
      ['2030-07-16', '2030-07-30', '2030-08-06']
    )
    assert.deepEqual(agenda.reads, [{ from: '2030-07-10', to: '2030-08-06' }])
    assert.equal(result.hasMore, false)
  })

  it('reads nothing for a series already over', async () => {
    const agenda = fakeAgenda()

    const result = await readUpcomingOccurrences({
      ...agenda,
      entry: { ...WEEKLY, recurrence_until_date: '2030-07-09' },
      from: '2030-07-10',
      count: 4,
      now: NOW
    })

    assert.deepEqual(result.occurrences, [])
    assert.deepEqual(agenda.reads, [])
    assert.equal(result.hasMore, false)
  })

  it('keeps a date beyond the four for the next read rather than losing it', async () => {
    const agenda = fakeAgenda([
      '2030-07-11',
      '2030-07-12',
      '2030-07-13',
      '2030-07-14',
      '2030-07-15'
    ])

    const result = await readUpcomingOccurrences({
      ...agenda,
      entry: { ...WEEKLY, recurrence_frequency: 'daily' },
      from: '2030-07-10',
      count: 3,
      now: NOW
    })

    assert.deepEqual(
      result.occurrences.map((item) => item.metadata.occurrence_date),
      ['2030-07-11', '2030-07-12', '2030-07-13']
    )
    assert.equal(result.nextFrom, '2030-07-13')
  })

  it('gives up after a few reads of nothing, leaving « Plus de dates » to try again', async () => {
    const agenda = fakeAgenda([])

    const result = await readUpcomingOccurrences({
      ...agenda,
      entry: WEEKLY,
      from: '2030-07-10',
      count: 4,
      now: NOW
    })

    assert.deepEqual(result.occurrences, [])
    assert.equal(agenda.reads.length, 3)
    assert.equal(result.hasMore, true)
  })
})
