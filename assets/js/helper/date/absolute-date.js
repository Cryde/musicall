import { format, isThisYear, isToday, parseISO } from 'date-fns'
import { dateFnsLocale, datePattern } from '../../i18n/formatLocale.js'

const TIME_OF_DAY = 'HH:mm'

/** The moment an API date names, or null. */
function parseMoment(value) {
  // `parseISO` throws on anything that is not a string, rather than returning an invalid date, so
  // the type is checked before the value. Its sibling in messageGrouping.js reads the same field
  // through `new Date()`, which never throws; this one has to guard for itself.
  if (typeof value !== 'string') {
    return null
  }

  const parsed = parseISO(value)

  return Number.isNaN(parsed.getTime()) ? null : parsed
}

/** The time alone, under a group of messages: the header above them already gives the day. */
export function timeOfDay(value) {
  const parsed = parseMoment(value)

  return parsed ? format(parsed, TIME_OF_DAY) : ''
}

/**
 * The exact moment a message was sent, for the header above a block and the actions of a message (#1031).
 *
 * Distinct from `relativeDate`, which answers « quand, à peu près » and is what the conversation
 * list wants. Here the point is precision, so the day is dropped only when it is today.
 */
export default function absoluteDate(value) {
  const parsed = parseMoment(value)

  if (!parsed) {
    return ''
  }

  const options = { locale: dateFnsLocale() }

  if (isToday(parsed)) {
    return format(parsed, TIME_OF_DAY, options)
  }

  if (isThisYear(parsed)) {
    return format(parsed, datePattern('dayMonthTime'), options)
  }

  return format(parsed, datePattern('dayMonthYearTime'), options)
}
