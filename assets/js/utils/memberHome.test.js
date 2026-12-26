import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import {
  announceCriteriaFor,
  announcesToShow,
  lastChangedSetlist,
  MEMBER_LAYOUT_BAND,
  MEMBER_LAYOUT_SEARCH,
  memberAnnouncesTitle,
  memberLayoutFor,
  openTasks,
  pickBandSpace,
  searchResultAsAnnounce
} from './memberHome.js'

describe('memberLayoutFor', () => {
  it('puts the band first for a member with a Band Space, the search first otherwise', () => {
    assert.equal(memberLayoutFor([{ id: 'a' }]), MEMBER_LAYOUT_BAND)
    assert.equal(memberLayoutFor([]), MEMBER_LAYOUT_SEARCH)
  })
})

describe('pickBandSpace', () => {
  const spaces = [{ id: 'a' }, { id: 'b' }]

  it('keeps the space last opened', () => {
    assert.equal(pickBandSpace(spaces, 'b').id, 'b')
  })

  it('falls back on the first when the last one is gone, and on nothing without a space', () => {
    assert.equal(pickBandSpace(spaces, 'left').id, 'a')
    assert.equal(pickBandSpace([], 'a'), null)
  })
})

describe('lastChangedSetlist', () => {
  it('takes the one changed last and counts its songs only', () => {
    const latest = lastChangedSetlist([
      {
        id: 'old',
        creation_datetime: '2026-09-01T10:00:00+00:00',
        update_datetime: null,
        items: []
      },
      {
        id: 'edited',
        creation_datetime: '2026-08-01T10:00:00+00:00',
        update_datetime: '2026-09-20T10:00:00+00:00',
        items: [{ type: 'song' }, { type: 'break' }, { type: 'song' }]
      }
    ])
    assert.equal(latest.setlist.id, 'edited')
    assert.equal(latest.changedAt, '2026-09-20T10:00:00+00:00')
    assert.equal(latest.songCount, 2)
  })

  it('is nothing without a setlist', () => {
    assert.equal(lastChangedSetlist([]), null)
  })
})

describe('openTasks', () => {
  it('leaves the done ones out and puts the soonest due first, the undated last', () => {
    const tasks = [
      { title: 'Payer la salle', status: 'done', due_date: '2026-09-01' },
      { title: 'Réserver le local', status: 'todo', due_date: null },
      { title: 'Envoyer le tech rider', status: 'in_progress', due_date: '2026-10-02' },
      { title: 'Relancer la salle', status: 'todo', due_date: '2026-09-30' }
    ]
    assert.deepEqual(
      openTasks(tasks, 3).map((task) => task.title),
      ['Relancer la salle', 'Envoyer le tech rider', 'Réserver le local']
    )
    assert.equal(openTasks(tasks, 1).length, 1)
  })

  it('sorts the undated by title in French order, accents beside their letter', () => {
    const tasks = ['Zoom', 'Écrire le set', 'enregistrer', 'Appeler'].map((title) => ({
      title,
      status: 'todo',
      due_date: null
    }))
    assert.deepEqual(
      openTasks(tasks, 4).map((task) => task.title),
      ['Appeler', 'Écrire le set', 'enregistrer', 'Zoom']
    )
  })
})

describe('announces for a member', () => {
  it('searches bands looking for the first instrument of the profile', () => {
    assert.deepEqual(
      announceCriteriaFor({
        instruments: [
          { instrument_id: 'drums', instrument_name: 'Batterie' },
          { instrument_id: 'bass' }
        ]
      }),
      { type: 1, instrumentId: 'drums', instrumentName: 'Batterie' }
    )
  })

  it('has nothing to search without a profile or an instrument', () => {
    assert.equal(announceCriteriaFor(null), null)
    assert.equal(announceCriteriaFor({ instruments: [] }), null)
  })

  it('reads a search result the way the announce card does', () => {
    const user = { id: 'u', username: 'lea' }
    assert.deepEqual(
      searchResultAsAnnounce({
        id: 'x',
        type: 1,
        instrument: { name: 'Batteur' },
        styles: [{ name: 'Rock' }],
        location_name: 'Mons',
        note: 'Répète le jeudi soir',
        distance: 12.4,
        user
      }),
      {
        id: 'x',
        type: 1,
        instrument: { musician_name: 'Batteur' },
        styles: [{ name: 'Rock' }],
        location_name: 'Mons',
        note: 'Répète le jeudi soir',
        author: user,
        creation_datetime: null,
        distance: 12.4
      }
    )
  })
})

describe('announcesToShow', () => {
  const result = (id, distance) => ({
    id,
    type: 1,
    instrument: { name: 'Batteur' },
    styles: [],
    location_name: 'Mons',
    user: { id: 'u' },
    distance
  })
  const shownIds = (results) => announcesToShow(results, 3).map(({ id }) => id)

  it('fills the block with the nearest when all are near', () => {
    assert.deepEqual(
      shownIds([result('a', 2), result('b', 30), result('c', 60), result('d', 90)]),
      ['a', 'b', 'c']
    )
  })

  it('shows the nearest of the far ones when all are far', () => {
    assert.deepEqual(
      shownIds([result('a', 640), result('b', 700), result('c', 712), result('d', 800)]),
      ['a', 'b', 'c']
    )
  })

  it('leaves the far ones out as soon as one is near, even when the block is not full', () => {
    assert.deepEqual(shownIds([result('a', 100), result('b', 100.1), result('c', 700)]), ['a'])
  })

  it('shows the first ones without a city', () => {
    assert.deepEqual(shownIds([result('a'), result('b'), result('c'), result('d')]), [
      'a',
      'b',
      'c'
    ])
  })

  it('shows nothing of an empty search', () => {
    assert.deepEqual(shownIds([]), [])
  })
})

describe('memberAnnouncesTitle', () => {
  const criteria = { type: 1, instrumentId: 'drums', instrumentName: 'Batterie' }
  const city = { name: 'Göteborg', latitude: 57.7, longitude: 11.97 }

  it('says the ads are near only when they are', () => {
    assert.equal(
      memberAnnouncesTitle({ criteria: null, city, isNobodyNearby: false }),
      'Annonces près de chez toi'
    )
    assert.equal(
      memberAnnouncesTitle({ criteria: null, city, isNobodyNearby: true }),
      'Annonces pour toi'
    )
  })

  it('is the same near or far for a member with an instrument', () => {
    for (const isNobodyNearby of [false, true]) {
      assert.equal(memberAnnouncesTitle({ criteria, city, isNobodyNearby }), 'Annonces pour toi')
    }
    assert.equal(
      memberAnnouncesTitle({ criteria, city: null, isNobodyNearby: false }),
      'Annonces pour toi'
    )
  })

  it('names the latest ads without a city or an instrument', () => {
    assert.equal(
      memberAnnouncesTitle({ criteria: null, city: null, isNobodyNearby: false }),
      'Dernières annonces'
    )
  })
})
