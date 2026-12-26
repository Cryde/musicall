import { TYPES_ANNOUNCE_MUSICIAN } from '../constants/types.js'
import { intlLocale } from '../i18n/formatLocale.js'
import { i18n } from '../i18n/index.js'
import { splitByDistance } from './announceDistance.js'

/**
 * The logged in home's rules (#1078), apart from its components so they are tested without a browser.
 */

export const MEMBER_LAYOUT_BAND = 'band'
export const MEMBER_LAYOUT_SEARCH = 'search'

/** The page's own heading, which takes the focus when the block that held it goes away. */
export const MEMBER_HOME_TITLE_ID = 'home-member-title'

/**
 * Which home a member gets: a member with a Band Space gets their band first, one without is most
 * likely still looking for musicians or a band, and gets the search first.
 */
export function memberLayoutFor(spaces) {
  return spaces.length > 0 ? MEMBER_LAYOUT_BAND : MEMBER_LAYOUT_SEARCH
}

/** The space the member last opened, while it is still one of theirs, otherwise their first. */
export function pickBandSpace(spaces, preferredId) {
  return spaces.find((space) => space.id === preferredId) ?? spaces[0] ?? null
}

/**
 * The setlist changed last, with its number of songs: the API lists them by creation, and an item
 * may be a break or a note rather than a song.
 */
export function lastChangedSetlist(setlists) {
  const changedAt = (setlist) => setlist.update_datetime ?? setlist.creation_datetime
  const [latest] = [...setlists].sort((a, b) => changedAt(b).localeCompare(changedAt(a)))
  if (!latest) return null
  return {
    setlist: latest,
    changedAt: changedAt(latest),
    songCount: (latest.items ?? []).filter((item) => item.type === 'song').length
  }
}

/** The tasks still to do, the ones due soonest first and the undated after them. */
export function openTasks(tasks, limit) {
  return tasks
    .filter((task) => task.status !== 'done')
    .sort((a, b) => {
      if (a.due_date && b.due_date) return a.due_date.localeCompare(b.due_date)
      if (a.due_date) return -1
      if (b.due_date) return 1
      return a.title.localeCompare(b.title, intlLocale())
    })
    .slice(0, limit)
}

/**
 * A search result in the shape the homepage announce card reads: the search names the author
 * `user` and the instrument `name`, and gives no date.
 */
export function searchResultAsAnnounce(result) {
  return {
    id: result.id,
    type: result.type,
    instrument: { musician_name: result.instrument.name },
    styles: result.styles,
    location_name: result.location_name,
    note: result.note ?? null,
    author: result.user,
    creation_datetime: null,
    distance: result.distance ?? null
  }
}

/**
 * What the block shows of a search, nearest first (#1568): the near ads alone, even when they do not
 * fill it, or the far ones when there is no other.
 */
export function announcesToShow(results, limit) {
  const { near, far } = splitByDistance(results)

  return (near.length > 0 ? near : far).slice(0, limit).map(searchResultAsAnnounce)
}

/** The block's title, which only says « près de chez toi » of ads that are. */
export function memberAnnouncesTitle({ criteria, city, isNobodyNearby }) {
  if (criteria || isNobodyNearby) return i18n.global.t('home.member.announces.title_for_you')
  return city
    ? i18n.global.t('home.member.announces.title_near')
    : i18n.global.t('home.member.announces.title_latest')
}

/**
 * What « Annonces pour toi » searches for: bands looking for the first instrument of the member's
 * musician profile. None without a profile or an instrument.
 */
export function announceCriteriaFor(musicianProfile) {
  const instrument = musicianProfile?.instruments?.[0]
  if (!instrument) return null
  return {
    type: TYPES_ANNOUNCE_MUSICIAN,
    instrumentId: instrument.instrument_id,
    instrumentName: instrument.instrument_name
  }
}
