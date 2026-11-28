import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import {
  availabilityByDay,
  cheapestPricing,
  formatLessonPrice,
  lessonContentForm,
  lessonContentPayload,
  levelRange,
  levelsLine,
  listAfterFirst,
  orderedLevels,
  placesSummary,
  pricingByDuration,
  withInstrumentFirst
} from './teacherPage.js'

describe('cheapestPricing', () => {
  it('picks the lowest price, whatever the order', () => {
    const pricing = [
      { duration: '1h', price: 4000 },
      { duration: '30min', price: 2500 },
      { duration: '1h30', price: 5500 }
    ]
    assert.deepEqual(cheapestPricing(pricing), { duration: '30min', price: 2500 })
  })

  it('is null without prices', () => {
    assert.equal(cheapestPricing([]), null)
    assert.equal(cheapestPricing(undefined), null)
  })
})

describe('pricingByDuration', () => {
  it('runs from the shortest lesson to the longest', () => {
    const pricing = [
      { duration: '1h30', price: 5000 },
      { duration: '2h', price: 7000 },
      { duration: '30min', price: 2500 },
      { duration: '1h', price: 4000 }
    ]
    assert.deepEqual(
      pricingByDuration(pricing).map((item) => item.duration),
      ['30min', '1h', '1h30', '2h']
    )
  })

  it('keeps an unknown duration last and leaves the input alone', () => {
    const pricing = [
      { duration: '3h', price: 9000 },
      { duration: '30min', price: 2500 }
    ]
    assert.deepEqual(
      pricingByDuration(pricing).map((item) => item.duration),
      ['30min', '3h']
    )
    assert.equal(pricing[0].duration, '3h')
    assert.deepEqual(pricingByDuration(undefined), [])
  })
})

describe('orderedLevels', () => {
  it('puts the levels in teaching order and drops unknown ones', () => {
    assert.deepEqual(orderedLevels(['advanced', 'expert', 'beginner', 'intermediate']), [
      'beginner',
      'intermediate',
      'advanced'
    ])
    assert.deepEqual(orderedLevels(undefined), [])
  })
})

describe('levelRange', () => {
  it('orders the levels as they are taught', () => {
    assert.deepEqual(levelRange(['advanced', 'beginner']), ['beginner', 'advanced'])
  })

  it('gives the same level twice when there is one', () => {
    assert.deepEqual(levelRange(['intermediate']), ['intermediate', 'intermediate'])
  })

  it('is null without levels, and ignores unknown ones', () => {
    assert.equal(levelRange([]), null)
    assert.equal(levelRange(['expert']), null)
    assert.equal(levelRange(undefined), null)
  })
})

describe('placesSummary', () => {
  it('names the teacher city first and lists the other ways', () => {
    const places = [
      { type: 'student_place', city: 'Uccle', radius: 10 },
      { type: 'teacher_place', city: 'Ixelles' },
      { type: 'online' }
    ]
    assert.deepEqual(placesSummary(places), {
      city: 'Ixelles',
      atTeacher: true,
      atStudent: true,
      online: true
    })
  })

  it('falls back on any place with a city', () => {
    assert.deepEqual(placesSummary([{ type: 'student_place', city: 'Uccle' }]), {
      city: 'Uccle',
      atTeacher: false,
      atStudent: true,
      online: false
    })
  })

  it('has no city for online only lessons, and nothing for no place', () => {
    assert.equal(placesSummary([{ type: 'online' }]).city, null)
    assert.deepEqual(placesSummary(undefined), {
      city: null,
      atTeacher: false,
      atStudent: false,
      online: false
    })
  })
})

describe('availabilityByDay', () => {
  it('gives the seven days from Monday, each with its slots in time order', () => {
    const week = availabilityByDay([
      { day_of_week: 'wednesday', start_time: '18:00', end_time: '20:00' },
      { day_of_week: 'monday', start_time: '17:00', end_time: '21:00' },
      { day_of_week: 'wednesday', start_time: '14:00', end_time: '16:00' }
    ])
    assert.deepEqual(
      week.map((day) => day.day),
      ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday']
    )
    assert.deepEqual(week[0].slots, [{ start: '17:00', end: '21:00' }])
    assert.deepEqual(week[1].slots, [])
    assert.deepEqual(week[2].slots, [
      { start: '14:00', end: '16:00' },
      { start: '18:00', end: '20:00' }
    ])
  })
})

describe('lessonContentForm', () => {
  it('readies every level with three point fields, keeping what is stored', () => {
    const form = lessonContentForm({
      level_goals: [{ level: 'advanced', title: 'Trouver ton son', points: ['Effets'] }],
      songs: [{ artist: null, title: 'Une berceuse' }]
    })
    assert.deepEqual(form.goals.advanced, { title: 'Trouver ton son', points: ['Effets', '', ''] })
    assert.deepEqual(form.goals.beginner, { title: '', points: ['', '', ''] })
    assert.deepEqual(form.songs, [{ artist: '', title: 'Une berceuse' }])
  })

  it('starts empty without a profile', () => {
    assert.deepEqual(lessonContentForm(undefined).songs, [])
    assert.deepEqual(Object.keys(lessonContentForm(undefined).goals), [
      'beginner',
      'intermediate',
      'advanced'
    ])
  })
})

describe('lessonContentPayload', () => {
  it('sends the ticked levels in teaching order, trimmed, without empty goals or untitled songs', () => {
    const form = lessonContentForm(undefined)
    form.goals.advanced = { title: ' Trouver ton son ', points: ['Effets', ' ', ''] }
    form.goals.beginner = { title: '', points: ['', '', ''] }
    form.goals.intermediate = { title: 'Pas coché', points: ['', '', ''] }
    form.songs = [
      { artist: ' Radiohead ', title: ' Weird Fishes ' },
      { artist: 'Personne', title: '  ' }
    ]
    assert.deepEqual(lessonContentPayload(form, ['advanced', 'beginner']), {
      level_goals: [{ level: 'advanced', title: 'Trouver ton son', points: ['Effets'] }],
      songs: [{ artist: 'Radiohead', title: 'Weird Fishes' }]
    })
  })
})

describe('formatLessonPrice', () => {
  it('writes whole euros with the sign glued on, as the profile always has in French', () => {
    assert.equal(formatLessonPrice(2500), '25€')
  })
})

describe('listAfterFirst', () => {
  it('writes the rest of the list after a first item, the way the locale joins it', () => {
    assert.equal(
      listAfterFirst(['chez toi', 'en ligne'], 'fr', 'disjunction'),
      ', chez toi ou en ligne'
    )
    assert.equal(listAfterFirst(['en ligne'], 'fr', 'disjunction'), ' ou en ligne')
    assert.equal(
      listAfterFirst(['at your place', 'online'], 'en-GB', 'disjunction'),
      ', at your place or online'
    )
  })

  it('is nothing when the first item is alone', () => {
    assert.equal(listAfterFirst([], 'fr', 'disjunction'), '')
  })
})

describe('withInstrumentFirst', () => {
  const guitar = { instrument_id: 'guitar-id', instrument_name: 'Guitare' }
  const bass = { instrument_id: 'bass-id', instrument_name: 'Basse' }
  const piano = { instrument_id: 'piano-id', instrument_name: 'Piano' }

  it('puts the searched instrument first and keeps the others in their order', () => {
    assert.deepEqual(withInstrumentFirst([guitar, piano, bass], 'bass-id'), [bass, guitar, piano])
  })

  it('keeps the order when the instrument is not taught, or none is searched', () => {
    assert.deepEqual(withInstrumentFirst([guitar, bass], 'drums-id'), [guitar, bass])
    assert.deepEqual(withInstrumentFirst([guitar, bass], null), [guitar, bass])
    assert.deepEqual(withInstrumentFirst(undefined, 'bass-id'), [])
  })

  it('leaves the given list as it was', () => {
    const instruments = [guitar, bass]
    withInstrumentFirst(instruments, 'bass-id')
    assert.deepEqual(instruments, [guitar, bass])
  })
})

describe('levelsLine', () => {
  it('says all levels when the three are taught', () => {
    assert.deepEqual(levelsLine(['beginner', 'intermediate', 'advanced']), { key: 'all' })
  })

  it('names a single level', () => {
    assert.deepEqual(levelsLine(['advanced']), { key: 'one', level: 'advanced' })
  })

  it('reads two neighbouring levels as a range, in teaching order', () => {
    assert.deepEqual(levelsLine(['intermediate', 'beginner']), {
      key: 'range',
      from: 'beginner',
      to: 'intermediate'
    })
  })

  it('names two levels apart one after the other, never as a range', () => {
    assert.deepEqual(levelsLine(['advanced', 'beginner']), {
      key: 'pair',
      first: 'beginner',
      second: 'advanced'
    })
  })

  it('says nothing without a known level', () => {
    assert.equal(levelsLine([]), null)
    assert.equal(levelsLine(null), null)
    assert.equal(levelsLine(['expert']), null)
  })
})
