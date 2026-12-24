import assert from 'node:assert/strict'
import { after, before, describe, it } from 'node:test'
import en from '../i18n/en/index.js'
import { i18n } from '../i18n/index.js'
import { noAnnounceNearbyText, nobodyNearbyTitle } from './nobodyNearby.js'

function titleFor(musicianName, city) {
  return nobodyNearbyTitle({
    lookingForBand: false,
    instrument: { musician_name: musicianName },
    city
  })
}

describe('nobodyNearbyTitle in French', () => {
  it('names the players of every instrument', () => {
    const players = {
      Bassiste: 'de bassistes',
      'Batteur / Batteuse': 'de batteurs / batteuses',
      'Chanteur / Chanteuse': 'de chanteurs / chanteuses',
      Choriste: 'de choristes',
      Claviériste: 'de claviéristes',
      'Contre-Bassiste': 'de contre-bassistes',
      DJ: 'de DJs',
      Flûtiste: 'de flûtistes',
      Guitariste: 'de guitaristes',
      Harmoniciste: "d'harmonicistes",
      'Joueur / Joueuse de Banjo': 'de joueurs / joueuses de banjo',
      'Joueur / Joueuse de Didjeridoo': 'de joueurs / joueuses de didjeridoo',
      'Joueur / Joueuse de Djembé': 'de joueurs / joueuses de djembé',
      'Joueur / Joueuse de Ukulélé': 'de joueurs / joueuses de ukulélé',
      Percussionniste: 'de percussionnistes',
      Pianiste: 'de pianistes',
      Saxophoniste: 'de saxophonistes',
      Trompettiste: 'de trompettistes',
      Violoncelliste: 'de violoncellistes',
      Violoniste: 'de violonistes'
    }

    for (const [name, sought] of Object.entries(players)) {
      assert.equal(titleFor(name, 'Göteborg'), `Pas encore ${sought} à moins de 100 km de Göteborg`)
    }
  })

  it('elides « de » before a vowel, but not before the h of a harp', () => {
    assert.equal(
      titleFor('Accordéoniste', 'Örebro'),
      "Pas encore d'accordéonistes à moins de 100 km d'Örebro"
    )
    assert.equal(
      titleFor('Harpiste', 'Malmö'),
      'Pas encore de harpistes à moins de 100 km de Malmö'
    )
  })

  it('names bands whatever the instrument, and musicians when none is picked', () => {
    assert.equal(
      nobodyNearbyTitle({
        lookingForBand: true,
        instrument: { musician_name: 'Batteur / Batteuse' },
        city: 'Göteborg'
      }),
      'Pas encore de groupes à moins de 100 km de Göteborg'
    )
    assert.equal(
      nobodyNearbyTitle({ lookingForBand: false, instrument: null, city: 'Göteborg' }),
      'Pas encore de musiciens à moins de 100 km de Göteborg'
    )
  })

  it('names ads on the member home', () => {
    assert.equal(
      noAnnounceNearbyText('Göteborg'),
      "Pas encore d'annonce à moins de 100 km de Göteborg"
    )
    assert.equal(noAnnounceNearbyText('Örebro'), "Pas encore d'annonce à moins de 100 km d'Örebro")
  })
})

describe('nobodyNearbyTitle in English', () => {
  before(() => {
    i18n.global.setLocaleMessage('en', en)
    i18n.global.locale.value = 'en'
  })

  after(() => {
    i18n.global.locale.value = 'fr'
  })

  it('names the players of every instrument', () => {
    const players = {
      'Banjo player': 'banjo players',
      Bassist: 'bassists',
      Drummer: 'drummers',
      Singer: 'singers',
      'Backing vocalist': 'backing vocalists',
      'Keyboard player': 'keyboard players',
      'Double bassist': 'double bassists',
      'Didgeridoo player': 'didgeridoo players',
      DJ: 'DJs',
      'Djembe player': 'djembe players',
      Flautist: 'flautists',
      Guitarist: 'guitarists',
      'Harmonica player': 'harmonica players',
      Percussionist: 'percussionists',
      Pianist: 'pianists',
      Saxophonist: 'saxophonists',
      Trumpeter: 'trumpeters',
      'Ukulele player': 'ukulele players',
      Violinist: 'violinists',
      Cellist: 'cellists'
    }

    for (const [name, sought] of Object.entries(players)) {
      assert.equal(titleFor(name, 'Örebro'), `No ${sought} within 100 km of Örebro yet`)
    }
  })

  it('names bands, and musicians when no instrument is picked', () => {
    assert.equal(
      nobodyNearbyTitle({ lookingForBand: true, instrument: null, city: 'Gothenburg' }),
      'No bands within 100 km of Gothenburg yet'
    )
    assert.equal(
      nobodyNearbyTitle({ lookingForBand: false, instrument: undefined, city: 'Gothenburg' }),
      'No musicians within 100 km of Gothenburg yet'
    )
  })

  it('names ads on the member home', () => {
    assert.equal(noAnnounceNearbyText('Gothenburg'), 'No ads within 100 km of Gothenburg yet')
  })
})
