import assert from 'node:assert/strict'
import { after, before, describe, it } from 'node:test'
import {
  agendaCardView,
  agendaDayLabel,
  agendaDraftAttachment,
  createAgendaAnswerLedger,
  holdsAgendaCard,
  withAgendaAnswer
} from './chatAgendaCard.js'

/**
 * What an agenda card in the chat shows (#1547), read from the `agenda` object of an attachment.
 * The tile is a calendar day, so it runs east and west of UTC. Run with `npm test`.
 */

const SPACE = 'aaaa2222-3333-4444-8555-666677778888'
const ENTRY = '3f2504e0-4f89-41d3-9a0c-0305e82c3301'
const BEFORE_THE_DATE = new Date('2030-07-10T12:00:00Z')

function card(agenda = {}, attachment = {}) {
  return {
    type: 'agenda',
    target_id: ENTRY,
    label: 'Répète',
    is_available: true,
    agenda: {
      occurrence_date: '2030-07-16',
      starts_at: '2030-07-16T18:00:00+00:00',
      ends_at: '2030-07-16T20:00:00+00:00',
      is_all_day: false,
      location: 'Studio Bleu',
      status: 'upcoming',
      asks_availability: true,
      can_answer: true,
      my_answer: 'yes',
      totals: { yes: 2, no: 1, absent: 0, pending: 1 },
      ...agenda
    },
    ...attachment
  }
}

/** An agenda feed item for a manual entry, the shape the agenda and the picker's date step hold. */
function feedItem(overrides = {}) {
  return {
    source: 'manual',
    source_id: ENTRY,
    title: 'Répète',
    datetime: '2030-07-16T18:00:00+00:00',
    end_datetime: null,
    is_all_day: false,
    metadata: {},
    ...overrides
  }
}

function describeInTimeZone(timeZone, defineTests) {
  describe(`in ${timeZone}`, () => {
    const original = process.env.TZ
    before(() => {
      process.env.TZ = timeZone
    })
    after(() => {
      process.env.TZ = original
    })

    defineTests()
  })
}

for (const timeZone of ['Europe/Paris', 'America/Martinique']) {
  describeInTimeZone(timeZone, () => {
    describe('agendaDayLabel', () => {
      it('names a bare date on its own day', () => {
        assert.equal(agendaDayLabel('2030-07-16', true, BEFORE_THE_DATE), 'mar. 16 juil.')
      })

      it('adds the year of a date in another year', () => {
        assert.equal(agendaDayLabel('2031-07-16', true, BEFORE_THE_DATE), 'mer. 16 juil. 2031')
      })
    })

    describe('agendaDraftAttachment', () => {
      it('names the date of a series and shows it on the chip', () => {
        const occurrence = feedItem({
          is_all_day: true,
          datetime: '2030-07-16T00:00:00+00:00',
          metadata: { is_recurring_occurrence: true, occurrence_date: '2030-07-16' }
        })

        assert.deepEqual(agendaDraftAttachment(occurrence, BEFORE_THE_DATE), {
          id: `agenda-${ENTRY}@2030-07-16`,
          type: 'agenda',
          title: 'Répète',
          when: 'mar. 16 juil.'
        })
      })
    })

    describe('agendaCardView tile', () => {
      it('shows the day of a timed date where the reader lives it', () => {
        assert.deepEqual(agendaCardView(card(), SPACE, BEFORE_THE_DATE).tile, {
          weekday: 'mar.',
          day: '16',
          month: 'juil.'
        })
      })

      it('shows an all day date on the day it was written for', () => {
        const view = agendaCardView(
          card({ starts_at: '2030-07-06T00:00:00+00:00', ends_at: null, is_all_day: true }),
          SPACE,
          BEFORE_THE_DATE
        )

        assert.deepEqual(view.tile, { weekday: 'sam.', day: '6', month: 'juil.' })
        assert.equal(view.time, 'Toute la journée')
      })
    })
  })
}

describeInTimeZone('Europe/Paris', () => {
  describe('agendaCardView', () => {
    it('reads an upcoming date that asks, with its tally and the buttons', () => {
      const view = agendaCardView(card(), SPACE, BEFORE_THE_DATE)

      assert.equal(view.time, '20:00 → 22:00')
      assert.equal(view.location, 'Studio Bleu')
      assert.deepEqual(view.link, {
        name: 'app_band_agenda',
        params: { id: SPACE },
        query: { entry: ENTRY, occurrence: '2030-07-16' }
      })
      assert.equal(view.isPast, false)
      assert.equal(view.isCancelled, false)
      assert.equal(view.showsAvailability, true)
      assert.equal(view.summary, '2 dispos · 1 indispo · 1 sans réponse')
      assert.equal(view.canAnswer, true)
    })

    it('hands the buttons the date and the reader’s answer, as an agenda row would', () => {
      const { item } = agendaCardView(card({ my_answer: 'absent' }), SPACE, BEFORE_THE_DATE)

      assert.equal(item.source_id, ENTRY)
      assert.equal(item.title, 'Répète')
      assert.deepEqual(item.metadata, { occurrence_date: '2030-07-16', my_availability: 'absent' })
    })

    it('keeps the final tally of a past date and offers no answer', () => {
      const view = agendaCardView(
        card({ status: 'past', can_answer: false }),
        SPACE,
        new Date('2030-07-20T12:00:00Z')
      )

      assert.equal(view.isPast, true)
      assert.equal(view.summary, '2 dispos · 1 indispo · 1 sans réponse')
      assert.equal(view.canAnswer, false)
    })

    it('turns past while the chat stays open, on the UTC day', () => {
      const view = agendaCardView(card(), SPACE, new Date('2030-07-17T00:30:00Z'))

      assert.equal(view.isPast, true)
      assert.equal(view.canAnswer, false)
    })

    it('shows a removed date without a tally or buttons', () => {
      const view = agendaCardView(
        card({ status: 'cancelled', can_answer: false, my_answer: null, totals: null }),
        SPACE,
        new Date('2030-07-20T12:00:00Z')
      )

      assert.equal(view.isCancelled, true)
      assert.equal(view.isPast, false)
      assert.equal(view.showsAvailability, false)
      assert.equal(view.summary, null)
      assert.equal(view.canAnswer, false)
    })

    it('shows only the top of an entry that does not ask', () => {
      const view = agendaCardView(
        card({ asks_availability: false, can_answer: false, my_answer: null, totals: null }),
        SPACE,
        BEFORE_THE_DATE
      )

      assert.equal(view.showsAvailability, false)
      assert.equal(view.summary, null)
      assert.equal(view.canAnswer, false)
    })

    it('offers no buttons when the server says no, a space being deleted for one', () => {
      assert.equal(
        agendaCardView(card({ can_answer: false }), SPACE, BEFORE_THE_DATE).canAnswer,
        false
      )
    })

    it('shows the start alone for a timed date without an end', () => {
      assert.equal(agendaCardView(card({ ends_at: null }), SPACE, BEFORE_THE_DATE).time, '20:00')
    })
  })
})

describe('holdsAgendaCard', () => {
  it('tells a message carrying an agenda card from one that does not', () => {
    assert.equal(holdsAgendaCard({ attachments: [card()] }), true)
    assert.equal(
      holdsAgendaCard({ attachments: [{ type: 'agenda', target_id: ENTRY, is_available: false }] }),
      false
    )
    assert.equal(holdsAgendaCard({ attachments: [] }), false)
    assert.equal(holdsAgendaCard({}), false)
  })
})

const ANSWER = { my_answer: 'no', totals: { yes: 1, no: 2, absent: 0, pending: 1 } }

describe('withAgendaAnswer', () => {
  it('updates every card of that date and leaves the rest alone', () => {
    const otherDate = card({ occurrence_date: '2030-07-23' })
    const text = { id: 'm3', attachments: [] }
    const messages = [
      { id: 'm1', attachments: [card()] },
      { id: 'm2', attachments: [otherDate] },
      text
    ]

    const updated = withAgendaAnswer(messages, ENTRY, '2030-07-16', ANSWER)

    assert.equal(updated[0].attachments[0].agenda.my_answer, 'no')
    assert.deepEqual(updated[0].attachments[0].agenda.totals, ANSWER.totals)
    assert.equal(updated[1], messages[1])
    assert.equal(updated[2], text)
  })
})

describe('agendaDraftAttachment', () => {
  it('leaves the date out of a one-off, whose date the card reads live', () => {
    const oneOff = feedItem({
      metadata: { is_recurring_occurrence: false, occurrence_date: '2030-07-16' }
    })

    assert.deepEqual(agendaDraftAttachment(oneOff, BEFORE_THE_DATE), {
      id: `agenda-${ENTRY}`,
      type: 'agenda',
      title: 'Répète'
    })
  })
})

describe('createAgendaAnswerLedger', () => {
  const stale = [{ id: 'm1', attachments: [card()] }]

  it('puts an answer back on a read that left before it landed', () => {
    const ledger = createAgendaAnswerLedger()
    const mark = ledger.mark()
    ledger.record(ENTRY, '2030-07-16', ANSWER)

    assert.equal(ledger.apply(stale, mark)[0].attachments[0].agenda.my_answer, 'no')
  })

  it('trusts a read that left after the answer', () => {
    const ledger = createAgendaAnswerLedger()
    ledger.record(ENTRY, '2030-07-16', ANSWER)
    const mark = ledger.mark()

    assert.equal(ledger.apply(stale, mark), stale)
  })

  it('forgets its answers once cleared, without reusing a mark', () => {
    const ledger = createAgendaAnswerLedger()
    const mark = ledger.mark()
    ledger.record(ENTRY, '2030-07-16', ANSWER)
    ledger.clear()
    ledger.record(ENTRY, '2030-07-23', ANSWER)

    assert.equal(ledger.apply(stale, mark)[0].attachments[0].agenda.my_answer, 'yes')
    assert.ok(ledger.mark() > mark)
  })
})
