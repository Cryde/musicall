import assert from 'node:assert/strict'
import { after, before, describe, it } from 'node:test'
import en from '../i18n/en/index.js'
import { i18n } from '../i18n/index.js'
import { LEA, MAX, NINA, slotOption } from './chatPoll.testHelper.js'
import { absentLabel, slotHours, slotLabel, slotTile } from './chatPollSlot.js'

const slotOf = (slot) => slotOption('a', [], slot).slot

const WINTER_EVENING = slotOf()
/** Two hours behind Paris in UTC, not one. */
const SUMMER_EVENING = slotOf({
  start_datetime: '2027-07-09T17:00:00+00:00',
  end_datetime: '2027-07-09T21:00:00+00:00'
})
const ALL_DAY = slotOf({
  start_datetime: '2027-01-08T00:00:00+00:00',
  end_datetime: null,
  is_all_day: true
})
const WEEKEND = slotOf({
  start_datetime: '2027-01-08T00:00:00+00:00',
  end_datetime: '2027-01-10T00:00:00+00:00',
  is_all_day: true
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

describe('a slot of a date poll (#1646)', () => {
  describeInTimeZone('Europe/Paris', () => {
    it('reads 19:00 to 23:00 on its day, winter and summer', () => {
      assert.equal(slotLabel(WINTER_EVENING), 'vendredi 8 janvier, 19:00 → 23:00')
      assert.equal(slotLabel(SUMMER_EVENING), 'vendredi 9 juillet, 19:00 → 23:00')
      assert.deepEqual(slotTile(WINTER_EVENING), { weekday: 'ven.', day: '8', month: 'janv.' })
      assert.equal(slotHours(WINTER_EVENING), '19:00 → 23:00')
    })

    it('reads its start alone when it has no end', () => {
      const open = slotOf({ end_datetime: null })

      assert.equal(slotHours(open), '19:00')
      assert.equal(slotLabel(open), 'vendredi 8 janvier, 19:00')
    })
  })

  for (const timeZone of ['Europe/Paris', 'UTC', 'America/Martinique']) {
    describeInTimeZone(timeZone, () => {
      it('keeps a whole day on the day it was written for', () => {
        assert.deepEqual(slotTile(ALL_DAY), { weekday: 'ven.', day: '8', month: 'janv.' })
        assert.equal(slotHours(ALL_DAY), 'Toute la journée')
        assert.equal(slotLabel(ALL_DAY), 'vendredi 8 janvier, toute la journée')
      })

      it('names both ends of several whole days', () => {
        assert.equal(slotHours(WEEKEND), '8 → 10 janvier')
        assert.equal(slotLabel(WEEKEND), '8 → 10 janvier')
      })
    })
  }

  describeInTimeZone('Europe/Paris', () => {
    before(() => {
      i18n.global.setLocaleMessage('en', en)
      i18n.global.locale.value = 'en'
    })
    after(() => {
      i18n.global.locale.value = 'fr'
    })

    it('follows the language of the reader', () => {
      assert.equal(slotLabel(ALL_DAY), 'Friday 8 January, all day')
    })
  })
})

describe('absentLabel', () => {
  it('names who declared an absence that day', () => {
    assert.equal(absentLabel([NINA]), 'Nina absent')
    assert.equal(absentLabel([NINA, LEA]), 'Nina et Léa absents')
    assert.equal(
      absentLabel([NINA, LEA, MAX, { display_name: 'Thomas' }]),
      'Nina, Léa et 2 autres absents'
    )
  })

  it('is nothing when nobody did', () => {
    assert.equal(absentLabel([]), null)
  })
})
