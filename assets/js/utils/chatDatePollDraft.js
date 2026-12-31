import { addDays, isSameDay, set } from 'date-fns'
import { i18n } from '../i18n/index.js'
import { agendaDateForApi } from './agendaDate.js'
import { POLL_MIN_OPTIONS } from './chatPoll.js'
import { parseTimeText } from './timeText.js'

/**
 * What « Proposer des dates » is filled with (#1646): the name of the event, and one row per day tapped on
 * the calendar, each with its hours. A `day` is a local midnight, as the calendar hands it.
 */

/** An evening, when a band usually plays. */
const FIRST_ROW_HOURS = { start: '19:00', end: '23:00', isAllDay: false }

/** @param {string} title what the poll before it decided, which becomes the name of the event */
export function emptyDatePollDraft(title = '') {
  return { title, rows: [], settings: { allows_member_options: false, hides_results: false } }
}

/**
 * The rows for these days, in order: a day already there keeps its hours, a new one takes those of the last
 * row, so an evening is typed once.
 */
export function rowsForDays(rows, days) {
  const hours = rows.at(-1) ?? FIRST_ROW_HOURS

  return days
    .toSorted((a, b) => a - b)
    .map((day) => rows.find((row) => isSameDay(row.day, day)) ?? { ...hours, day })
}

/** When a row starts and ends. An end at or before its start is the next day's, as after a concert. */
function datesOf({ day, start, end, isAllDay }) {
  if (isAllDay) return { startsAt: day, endsAt: null }
  const startTime = parseTimeText(start)
  const endTime = parseTimeText(end)
  // No end is fine, one that is no time of the day is not.
  if (!startTime || (end && !endTime)) return null
  const startsAt = set(day, startTime)
  if (!endTime) return { startsAt, endsAt: null }
  const endsAt = set(day, endTime)

  return { startsAt, endsAt: endsAt > startsAt ? endsAt : set(addDays(day, 1), endTime) }
}

export function endsNextDay(row) {
  const dates = datesOf(row)

  return Boolean(dates?.endsAt && !isSameDay(dates.startsAt, dates.endsAt))
}

/**
 * What keeps the hours of a row from making a slot, to be told beside them (#1683). Nothing of an hour half
 * typed, where the field shows a `_` for each digit to come.
 *
 * @param {object} row from rowsForDays()
 * @param {{isTypingStart?: boolean}} [state]
 * @returns {string|null}
 */
export function rowProblem({ start, end, isAllDay }, { isTypingStart = false } = {}) {
  if (isAllDay) return null
  const isUnknown = (hour) => Boolean(hour) && !hour.includes('_') && !parseTimeText(hour)
  if (isUnknown(start) || isUnknown(end))
    return i18n.global.t('band_space_chat.poll_slots.unknown_hour')

  return start || isTypingStart ? null : i18n.global.t('band_space_chat.poll_slots.start_missing')
}

/** A row as the API takes it, or null while its hours are not ones. */
export function slotFromRow(row) {
  const dates = datesOf(row)

  return (
    dates && {
      start_datetime: agendaDateForApi(dates.startsAt, row.isAllDay),
      end_datetime: agendaDateForApi(dates.endsAt, row.isAllDay),
      is_all_day: row.isAllDay
    }
  )
}

/**
 * The draft as the API takes it, or null while it lacks a name, a second slot or an hour.
 *
 * @returns {{question: string, poll: object}|null}
 */
export function datePollFromDraft(draft) {
  const question = draft.title.trim()
  const slots = draft.rows.map(slotFromRow)
  if (!question || slots.length < POLL_MIN_OPTIONS || slots.includes(null)) return null

  return { question, poll: { kind: 'dates', slots, ...draft.settings } }
}
