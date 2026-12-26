import assert from 'node:assert/strict'
import { after, before, describe, it } from 'node:test'
import { BAND_SPACE_ROUTES } from '../constants/bandSpace.js'
import {
  announceCriteriaFor,
  announcesToShow,
  dailySentence,
  emptyTile,
  lastChangedSetlist,
  MEMBER_LAYOUT_BAND,
  MEMBER_LAYOUT_SEARCH,
  memberAnnouncesTitle,
  memberLayoutFor,
  openTasks,
  pickBandSpace,
  searchResultAsAnnounce,
  setlistSize,
  taskDetail
} from './memberHome.js'

const ME = 'user-me'
const LEA = { id: 'user-lea', display_name: 'Léa' }
const TOM = { id: 'user-tom', display_name: 'Tom' }

// West of UTC is where a day pinned to midnight UTC would show the day before.
const TIME_ZONES = ['Europe/Paris', 'UTC', 'America/Martinique']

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

function task(title, { status = 'todo', dueDate = null, assignees = [] } = {}) {
  return { title, status, due_date: dueDate, assignees }
}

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
  const titles = (tasks) => openTasks(tasks, ME).map((openTask) => openTask.title)

  it('leaves the done ones out and puts the soonest due first, the undated last', () => {
    assert.deepEqual(
      titles([
        task('Payer la salle', { status: 'done', dueDate: '2026-09-01' }),
        task('Réserver le local'),
        task('Envoyer le tech rider', { status: 'in_progress', dueDate: '2026-10-02' }),
        task('Relancer la salle', { dueDate: '2026-09-30' })
      ]),
      ['Relancer la salle', 'Envoyer le tech rider', 'Réserver le local']
    )
  })

  it("puts the reader's own first, even undated, and one shared with others is theirs", () => {
    assert.deepEqual(
      titles([
        task('En retard, à Léa', { dueDate: '2026-09-01', assignees: [LEA] }),
        task('À moi, sans date', { assignees: [{ id: ME }] }),
        task('À personne', { dueDate: '2026-09-02' }),
        task('À Léa et moi', { dueDate: '2026-12-31', assignees: [LEA, { id: ME }] })
      ]),
      ['À Léa et moi', 'À moi, sans date', 'En retard, à Léa', 'À personne']
    )
  })

  it('sorts the undated by title in French order, accents beside their letter', () => {
    assert.deepEqual(
      titles(['Zoom', 'Écrire le set', 'enregistrer', 'Appeler'].map((title) => task(title))),
      ['Appeler', 'Écrire le set', 'enregistrer', 'Zoom']
    )
  })
})

describe('setlistSize', () => {
  const sizeOf = (songCount, seconds) =>
    setlistSize({ songCount, setlist: { total_duration_seconds: seconds } })

  it('counts the songs and the minutes they last', () => {
    assert.equal(sizeOf(5, 1235), '5 titres · 21 min')
    assert.equal(sizeOf(1, 5850), '1 titre · 98 min')
  })

  it('says nothing of a length nobody entered', () => {
    assert.equal(sizeOf(5, 0), '5 titres')
    assert.equal(sizeOf(0, null), '0 titre')
  })
})

describe('emptyTile', () => {
  const space = { id: 'band', deletion_scheduled_datetime: null }

  it('says what is missing, and opens the form that adds it', () => {
    assert.deepEqual(emptyTile(BAND_SPACE_ROUTES.AGENDA, space), {
      text: 'Rien de prévu ces 30 prochains jours.',
      step: {
        label: 'Ajouter une date',
        to: { name: BAND_SPACE_ROUTES.AGENDA, params: { id: 'band' }, query: { new: 1 } }
      }
    })
    assert.deepEqual(emptyTile(BAND_SPACE_ROUTES.TASKS, space), {
      text: 'Aucune tâche pour le moment.',
      step: {
        label: 'Ajouter une première tâche',
        to: { name: BAND_SPACE_ROUTES.TASKS, params: { id: 'band' }, query: { new: 1 } }
      }
    })
    assert.deepEqual(emptyTile(BAND_SPACE_ROUTES.SETLIST, space), {
      text: 'Pas encore de setlist.',
      step: {
        label: 'Créer une setlist',
        to: { name: BAND_SPACE_ROUTES.SETLIST, params: { id: 'band' }, query: { new: 1 } }
      }
    })
  })

  it('says a band whose tasks are all done is done, rather than asking for a first one', () => {
    assert.deepEqual(emptyTile(BAND_SPACE_ROUTES.TASKS, space, { isAllDone: true }), {
      text: 'Tout est fait.',
      step: null
    })
  })

  it('offers nothing in a space being deleted, where the server refuses every write', () => {
    const leaving = { ...space, deletion_scheduled_datetime: '2027-01-20T10:00:00+00:00' }
    assert.deepEqual(emptyTile(BAND_SPACE_ROUTES.AGENDA, leaving), {
      text: 'Rien de prévu ces 30 prochains jours.',
      step: null
    })
  })
})

for (const timeZone of TIME_ZONES) {
  describeInTimeZone(timeZone, () => {
    // Local times, so the day is the reader's own whatever the zone.
    const now = () => new Date(2026, 11, 26, 9, 0)
    const at = (title, day, hour) => ({
      source: 'manual',
      title,
      datetime: new Date(2026, 11, day, hour, 0).toISOString(),
      is_all_day: false
    })
    const allDay = (title, day) => ({
      source: 'manual',
      title,
      datetime: `2026-12-${day}T00:00:00+00:00`,
      is_all_day: true
    })

    describe('taskDetail', () => {
      const detail = (dueDate, assignees) =>
        taskDetail(task('T', { dueDate, assignees }), ME, now())

      it('says a task due before today is late, one due today is not', () => {
        assert.deepEqual(detail('2026-12-25', [{ id: ME }]), {
          due: 'En retard',
          isOverdue: true,
          owner: 'Pour toi'
        })
        assert.deepEqual(detail('2026-12-26', [{ id: ME }]), {
          due: '26 déc.',
          isOverdue: false,
          owner: 'Pour toi'
        })
      })

      it('names who it is for, dates it with its year when it is another one, and has no date without one', () => {
        assert.equal(detail(null, [LEA, TOM]).owner, 'Pour Léa et Tom')
        assert.equal(detail('2027-01-04', [LEA]).due, '4 janv. 2027')
        assert.deepEqual(detail(null, []), {
          due: null,
          isOverdue: false,
          owner: 'Sans responsable'
        })
      })
    })

    describe('dailySentence', () => {
      const mine = { assignees: [{ id: ME }] }
      const sentence = (state) =>
        dailySentence({
          space: { name: 'The Collaborators' },
          dates: [],
          tasks: [],
          userId: ME,
          unreadMessages: 0,
          now: now(),
          ...state
        })

      it('says a date today or tomorrow before anything else', () => {
        const rest = {
          tasks: [task('Mixer', { ...mine, dueDate: '2026-12-01' })],
          unreadMessages: 4
        }
        assert.equal(
          sentence({ ...rest, dates: [at('Répète', 26, 15), at('Concert', 27, 20)] }),
          "Aujourd'hui à 15:00 avec The Collaborators : Répète"
        )
        assert.equal(
          sentence({ ...rest, dates: [at('Concert', 27, 20)] }),
          'Demain à 20:00 avec The Collaborators : Concert'
        )
      })

      it('gives an all day date no hour, on the day it was written for', () => {
        assert.equal(
          sentence({ dates: [allDay('Studio', 26)] }),
          "Aujourd'hui avec The Collaborators : Studio"
        )
        assert.equal(
          sentence({ dates: [allDay('Studio', 27)] }),
          'Demain avec The Collaborators : Studio'
        )
      })

      it('says a date already under way is today', () => {
        const residency = { ...allDay('Résidence', 25), end_datetime: '2026-12-28T00:00:00+00:00' }
        assert.equal(
          sentence({ dates: [residency] }),
          "Aujourd'hui avec The Collaborators : Résidence"
        )
      })

      it("then the reader's own late task, the one late for longest", () => {
        assert.equal(
          sentence({
            dates: [at('Petit Bain', 28, 20)],
            tasks: [
              task('Payer la salle', { ...mine, dueDate: '2026-12-20' }),
              task('Mixer la maquette', { ...mine, dueDate: '2026-12-10' })
            ],
            unreadMessages: 4
          }),
          '« Mixer la maquette » est en retard'
        )
      })

      it("leaves out the late tasks of others, done ones, and the reader's own still on time", () => {
        assert.equal(
          sentence({
            tasks: [
              task('À Léa', { assignees: [LEA], dueDate: '2026-12-10' }),
              task('À personne', { dueDate: '2026-12-10' }),
              task('Finie', { ...mine, status: 'done', dueDate: '2026-12-10' }),
              task("Pour aujourd'hui", { ...mine, dueDate: '2026-12-26' })
            ]
          }),
          null
        )
      })

      it('then the unread messages, then the next date', () => {
        const dates = [allDay('Petit Bain', 28)]
        assert.equal(sentence({ dates, unreadMessages: 4 }), '4 messages non lus')
        assert.equal(sentence({ dates, unreadMessages: 1 }), '1 message non lu')
        assert.equal(sentence({ dates }), 'Prochaine date dans 2 jours : Petit Bain')
      })

      it('says nothing when nothing is true', () => {
        assert.equal(sentence({}), null)
      })
    })
  })
}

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
