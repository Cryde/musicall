import assert from 'node:assert/strict'
import { after, afterEach, before, describe, it } from 'node:test'
import { i18n } from '../../i18n/index.js'
import absoluteDate, { timeOfDay } from './absolute-date.js'

/** The output names a calendar day, so the runner's timezone decides which one. Pin it. */
const original = process.env.TZ
before(() => {
  process.env.TZ = 'Europe/Paris'
})
after(() => {
  process.env.TZ = original
})

describe('absoluteDate', () => {
  it('says the day even today, and names yesterday', () => {
    const now = new Date('2026-12-30T00:20:00+01:00')

    assert.equal(absoluteDate('2026-12-30T00:05:00+01:00', now), "Aujourd'hui à 00:05")
    assert.equal(absoluteDate('2026-12-29T23:58:00+01:00', now), 'Hier à 23:58')
    assert.equal(absoluteDate('2026-12-28T23:58:00+01:00', now), '28 décembre à 23:58')
  })

  it('names yesterday across a new year', () => {
    const now = new Date('2027-01-01T10:00:00+01:00')

    assert.equal(absoluteDate('2026-12-31T22:13:00+01:00', now), 'Hier à 22:13')
    assert.equal(absoluteDate('2026-12-30T22:13:00+01:00', now), '30 décembre 2026 à 22:13')
  })

  it('reads the clock when it is not given one', () => {
    const earlierToday = new Date()
    earlierToday.setHours(9, 5, 0, 0)

    assert.equal(absoluteDate(earlierToday.toISOString()), "Aujourd'hui à 09:05")
  })

  it('names the day for an older moment in the same year', () => {
    const now = new Date('2026-12-30T10:00:00+01:00')

    assert.equal(absoluteDate('2026-01-08T22:13:00+01:00', now), '8 janvier à 22:13')
  })

  it('carries the year once the moment is not in this one', () => {
    assert.equal(absoluteDate('2019-05-08T22:13:00+02:00'), '8 mai 2019 à 22:13')
  })

  describe('in English', () => {
    afterEach(() => {
      i18n.global.locale.value = 'fr'
    })

    it('names the day and the time with its own word', () => {
      i18n.global.locale.value = 'en'
      const now = new Date('2026-12-30T10:00:00+01:00')

      assert.equal(absoluteDate('2026-12-30T09:05:00+01:00', now), 'Today at 09:05')
      assert.equal(absoluteDate('2026-12-29T09:05:00+01:00', now), 'Yesterday at 09:05')
      assert.equal(absoluteDate('2026-01-08T22:13:00+01:00', now), '8 January at 22:13')
      assert.equal(absoluteDate('2019-05-08T22:13:00+02:00'), '8 May 2019 at 22:13')
    })
  })

  /**
   * `parseISO` throws rather than returning an invalid date when handed something that is not a
   * string, so these would take the whole conversation down with them.
   */
  it('returns nothing rather than throwing on a value it cannot read', () => {
    assert.equal(absoluteDate(undefined), '')
    assert.equal(absoluteDate(null), '')
    assert.equal(absoluteDate(''), '')
    assert.equal(absoluteDate('not-a-date'), '')
  })
})

describe('timeOfDay', () => {
  it('gives the time alone, whatever the day', () => {
    assert.equal(timeOfDay('2019-05-08T22:13:00+02:00'), '22:13')
    assert.equal(timeOfDay('2019-05-08T22:13:00+00:00'), '00:13')
  })

  it('returns nothing rather than throwing on a value it cannot read', () => {
    assert.equal(timeOfDay(undefined), '')
    assert.equal(timeOfDay('not-a-date'), '')
  })
})
