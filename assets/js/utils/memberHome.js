import { differenceInCalendarDays, format } from 'date-fns'
import { BAND_SPACE_ROUTES } from '../constants/bandSpace.js'
import { TYPES_ANNOUNCE_MUSICIAN } from '../constants/types.js'
import { intlLocale, separator } from '../i18n/formatLocale.js'
import { i18n } from '../i18n/index.js'
import { isAllDayItem } from './agendaItem.js'
import { splitByDistance } from './announceDistance.js'
import { shownDate, whenLabel } from './bandHomeStatus.js'
import { isTaskOverdue } from './chatTaskCard.js'
import { formatDateCompactInYear } from './date.js'
import { nameList } from './nameList.js'

/**
 * The logged in home's rules (#1078), apart from its components so they are tested without a browser.
 */

export const MEMBER_LAYOUT_BAND = 'band'
export const MEMBER_LAYOUT_SEARCH = 'search'

/** The page's own heading, which takes the focus when the block that held it goes away. */
export const MEMBER_HOME_TITLE_ID = 'home-member-title'

/** The rows of a popup menu as tall as a finger needs on a phone, over PrimeVue's own padding. */
export const PHONE_MENU_PT = { itemLink: { class: 'max-sm:!py-3' } }

/** The heading of the ads, which takes it when the questions they answer go away. */
export const MEMBER_ANNOUNCES_TITLE_ID = 'home-member-announces-title'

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

/** « 5 titres · 21 min », without the minutes when no song says how long it lasts. */
export function setlistSize({ setlist, songCount }) {
  const songs = i18n.global.t('home.member.band_space.setlist_songs', songCount)
  const minutes = Math.round((setlist.total_duration_seconds ?? 0) / 60)
  if (minutes === 0) return songs
  return `${songs} ${separator()} ${i18n.global.t('home.member.band_space.setlist_minutes', { minutes })}`
}

function isAssignedTo(task, userId) {
  return task.assignees.some((assignee) => assignee.id === userId)
}

/**
 * The tasks still to do: the reader's own before the others', and in each group the ones due soonest
 * first, the undated after them.
 */
export function openTasks(tasks, userId) {
  return tasks
    .filter((task) => task.status !== 'done')
    .sort((a, b) => {
      const ownFirst = isAssignedTo(b, userId) - isAssignedTo(a, userId)
      if (ownFirst !== 0) return ownFirst
      if (a.due_date && b.due_date) return a.due_date.localeCompare(b.due_date)
      if (a.due_date) return -1
      if (b.due_date) return 1
      return a.title.localeCompare(b.title, intlLocale())
    })
}

/** What is said of a task under its title: when it is due, null for an undated one, and who it is for. */
export function taskDetail(task, userId, now = new Date()) {
  const { t } = i18n.global
  const isOverdue = isTaskOverdue(task, now)
  const dueDate = task.due_date ? formatDateCompactInYear(task.due_date, now) : null

  let owner = t('home.member.band_space.task_for_nobody')
  if (isAssignedTo(task, userId)) owner = t('home.member.band_space.task_for_you')
  else if (task.assignees.length > 0) {
    owner = t('home.member.band_space.task_for', {
      names: nameList(task.assignees.map((assignee) => assignee.display_name))
    })
  }

  return { due: isOverdue ? t('home.member.band_space.late') : dueDate, isOverdue, owner }
}

/**
 * The one sentence under « Accueil »: the first of these that is true for the band on screen, null
 * when none is. An agenda entry has no type, so its own title says what the band meets for.
 *
 * @param {object} state
 * @param {{ name: string }} state.space
 * @param {object[]} state.dates the band's dates to come, soonest first (`upcomingDates`)
 * @param {object[]} state.tasks
 * @param {string | null} state.userId
 * @param {number} state.unreadMessages
 * @param {Date} [state.now]
 */
export function dailySentence({ space, dates, tasks, userId, unreadMessages, now = new Date() }) {
  const { t } = i18n.global
  const [nextDate] = dates
  const daysToNextDate = nextDate ? differenceInCalendarDays(shownDate(nextDate), now) : null

  if (nextDate && daysToNextDate <= 1) {
    const words = {
      day: whenLabel(shownDate(nextDate), now),
      band: space.name,
      title: nextDate.title
    }
    return isAllDayItem(nextDate)
      ? t('home.member.today.near_date', words)
      : t('home.member.today.near_date_at', {
          ...words,
          time: format(shownDate(nextDate), 'HH:mm')
        })
  }

  const lateTask = openTasks(tasks, userId).find(
    (task) => isAssignedTo(task, userId) && isTaskOverdue(task, now)
  )
  if (lateTask) return t('home.member.today.late_task', { title: lateTask.title })
  if (unreadMessages > 0) return t('home.member.today.unread_messages', unreadMessages)
  if (nextDate) {
    return t('home.member.today.next_date', { count: daysToNextDate, title: nextDate.title })
  }
  return null
}

/** How far ahead the home looks for the band's dates. */
export const HOME_AGENDA_DAYS = 30

const EMPTY_TILES = {
  [BAND_SPACE_ROUTES.AGENDA]: {
    text: 'home.member.band_space.nothing_planned',
    step: 'home.member.band_space.add_event'
  },
  [BAND_SPACE_ROUTES.TASKS]: {
    text: 'home.member.band_space.no_task',
    step: 'home.member.band_space.add_first_task'
  },
  [BAND_SPACE_ROUTES.SETLIST]: {
    text: 'home.member.band_space.no_setlist',
    step: 'home.member.band_space.create_setlist'
  }
}

/**
 * What a tile with nothing to show says, and the one action that fills it, on the screen that opens
 * its form (`?new=1`). No action once every task is done, nor in a space pending deletion, where the
 * server refuses every write.
 *
 * @param {string} routeName the tile's module, one of BAND_SPACE_ROUTES
 * @param {{ id: string, deletion_scheduled_datetime: string | null }} space
 * @param {{ isAllDone?: boolean }} [options]
 * @returns {{ text: string, step: { label: string, to: object } | null }}
 */
export function emptyTile(routeName, space, { isAllDone = false } = {}) {
  const { t } = i18n.global
  if (isAllDone) return { text: t('home.member.band_space.all_done'), step: null }

  const { text, step } = EMPTY_TILES[routeName]
  return {
    text: t(text, { days: HOME_AGENDA_DAYS }),
    step: space.deletion_scheduled_datetime
      ? null
      : {
          label: t(step),
          to: { name: routeName, params: { id: space.id }, query: { new: 1 } }
        }
  }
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
