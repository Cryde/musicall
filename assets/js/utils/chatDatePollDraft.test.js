import assert from 'node:assert/strict'
import { after, before, describe, it } from 'node:test'
import {
  datePollFromDraft,
  emptyDatePollDraft,
  endsNextDay,
  rowProblem,
  rowsForDays,
  slotFromRow
} from './chatDatePollDraft.js'

const day = (month, date) => new Date(2027, month - 1, date)
const rowOf = (overrides = {}) => ({
  day: day(1, 8),
  start: '19:00',
  end: '23:00',
  isAllDay: false,
  ...overrides
})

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

describe('rowsForDays', () => {
  it('starts on an evening', () => {
    assert.deepEqual(rowsForDays([], [day(1, 8)]), [rowOf()])
  })

  it('gives a new day the hours of the last row, and leaves the others theirs', () => {
    const friday = rowOf()
    const saturday = rowOf({ day: day(1, 9), start: '14:00', end: '18:00' })

    assert.deepEqual(rowsForDays([friday, saturday], [day(1, 8), day(1, 9), day(1, 10)]), [
      friday,
      saturday,
      { ...saturday, day: day(1, 10) }
    ])
  })

  it('lists the days in order, whichever was tapped first, and drops the one untapped', () => {
    const rows = rowsForDays([], [day(1, 10), day(1, 8), day(1, 9)])
    assert.deepEqual(
      rows.map((row) => row.day.getDate()),
      [8, 9, 10]
    )

    assert.deepEqual(
      rowsForDays(rows, [day(1, 10), day(1, 9)]).map((row) => row.day.getDate()),
      [9, 10]
    )
  })
})

describe('slotFromRow', () => {
  describeInTimeZone('Europe/Paris', () => {
    it('sends the instants of the hours typed, winter and summer', () => {
      assert.deepEqual(slotFromRow(rowOf({ day: day(1, 8) })), {
        start_datetime: '2027-01-08T18:00:00.000Z',
        end_datetime: '2027-01-08T22:00:00.000Z',
        is_all_day: false
      })
      assert.deepEqual(slotFromRow(rowOf({ day: day(7, 9) })), {
        start_datetime: '2027-07-09T17:00:00.000Z',
        end_datetime: '2027-07-09T21:00:00.000Z',
        is_all_day: false
      })
    })

    it('ends the next day when the end comes before the start', () => {
      const overnight = rowOf({ start: '21:00', end: '01:30' })

      assert.equal(slotFromRow(overnight).end_datetime, '2027-01-09T00:30:00.000Z')
      assert.equal(endsNextDay(overnight), true)
      assert.equal(endsNextDay(rowOf()), false)
      assert.equal(endsNextDay({ ...overnight, isAllDay: true }), false)
    })

    it('keeps the hours of a night the clocks change', () => {
      const overnight = rowOf({ day: day(3, 27), start: '22:00', end: '04:00' })

      assert.equal(slotFromRow(overnight).start_datetime, '2027-03-27T21:00:00.000Z')
      assert.equal(slotFromRow(overnight).end_datetime, '2027-03-28T02:00:00.000Z')
    })
  })

  for (const timeZone of ['Europe/Paris', 'UTC', 'America/Martinique']) {
    describeInTimeZone(timeZone, () => {
      it('sends a whole day as its date alone', () => {
        assert.deepEqual(slotFromRow(rowOf({ day: day(1, 8), isAllDay: true, start: '' })), {
          start_datetime: '2027-01-08',
          end_datetime: null,
          is_all_day: true
        })
      })
    })
  }

  it('needs no end, but a start, and hours that are ones', () => {
    assert.equal(slotFromRow(rowOf({ end: '' })).end_datetime, null)
    assert.equal(slotFromRow(rowOf({ start: '' })), null)
    assert.equal(slotFromRow(rowOf({ start: '25:00' })), null)
    assert.equal(slotFromRow(rowOf({ end: '19:75' })), null)
  })
})

describe('rowProblem (#1683)', () => {
  const UNKNOWN_HOUR = "Cette heure n'existe pas. Indique une heure entre 00:00 et 23:59."
  const START_MISSING = "Indique l'heure de début, ou coche « Toute la journée »."

  it('has nothing to say of hours that make a slot', () => {
    assert.equal(rowProblem(rowOf()), null)
    assert.equal(rowProblem(rowOf({ end: '' })), null)
    assert.equal(rowProblem(rowOf({ start: '', isAllDay: true })), null)
    assert.equal(rowProblem(rowOf({ start: '25:00', isAllDay: true })), null)
  })

  it('tells of an hour that does not exist, at either end', () => {
    assert.equal(rowProblem(rowOf({ start: '25:00' })), UNKNOWN_HOUR)
    assert.equal(rowProblem(rowOf({ end: '19:75' })), UNKNOWN_HOUR)
    assert.equal(rowProblem(rowOf({ start: '', end: '24:00' })), UNKNOWN_HOUR)
    assert.equal(rowProblem(rowOf({ start: '25:00' }), { isTypingStart: true }), UNKNOWN_HOUR)
  })

  it('asks for the start left empty, not while it is being typed', () => {
    assert.equal(rowProblem(rowOf({ start: '' })), START_MISSING)
    assert.equal(rowProblem(rowOf({ start: '' }), { isTypingStart: true }), null)
  })

  it('says nothing of an hour half typed', () => {
    for (const hour of ['2_:__', '25:__', '25:0_']) {
      assert.equal(rowProblem(rowOf({ start: hour }), { isTypingStart: true }), null)
      assert.equal(rowProblem(rowOf({ end: hour })), null)
    }
  })
})

describe('datePollFromDraft', () => {
  // Built in each test: a day made while the suite is collected would be read in another timezone.
  const wholeDays = () => [rowOf({ isAllDay: true }), rowOf({ day: day(1, 9), isAllDay: true })]

  it('is what the API takes', () => {
    assert.deepEqual(
      datePollFromDraft({
        title: ' Enregistrement : Nuit blanche ',
        rows: wholeDays(),
        settings: { allows_member_options: true, hides_results: true }
      }),
      {
        question: 'Enregistrement : Nuit blanche',
        poll: {
          kind: 'dates',
          slots: [
            { start_datetime: '2027-01-08', end_datetime: null, is_all_day: true },
            { start_datetime: '2027-01-09', end_datetime: null, is_all_day: true }
          ],
          allows_member_options: true,
          hides_results: true
        }
      }
    )
  })

  it('is nothing to send without a name, a second slot or an hour', () => {
    const rows = wholeDays()
    const draft = { ...emptyDatePollDraft('Répétition'), rows }

    assert.notEqual(datePollFromDraft(draft), null)
    assert.equal(datePollFromDraft({ ...draft, title: '  ' }), null)
    assert.equal(datePollFromDraft({ ...draft, rows: rows.slice(0, 1) }), null)
    assert.equal(datePollFromDraft({ ...draft, rows: [...rows, rowOf({ start: '' })] }), null)
  })
})
