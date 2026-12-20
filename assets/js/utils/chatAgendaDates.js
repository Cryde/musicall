import { addDays, addMonths, addWeeks, addYears, format, parseISO } from 'date-fns'
import { isOccurrencePast } from './agendaAvailability.js'

/**
 * The dates the chat picker offers for a recurring entry (#1547), read from the agenda feed so a
 * removed date is already left out. The window is sized from the series' frequency so a read
 * usually brings enough dates at once; a few removed dates cost one more read, never a gap.
 */

const STEP_BY_FREQUENCY = {
  daily: addDays,
  weekly: addWeeks,
  monthly: addMonths,
  yearly: addYears
}

/** A busy run of removed dates must not turn one click into a dozen requests. */
const MAX_READS = 3

const DAY = 'yyyy-MM-dd'

/** The last day of a window from `from` that holds `count` dates of a series, removals aside. */
export function windowEndFor(from, frequency, count) {
  const step = STEP_BY_FREQUENCY[frequency] ?? addDays
  return format(step(parseISO(from), count), DAY)
}

/** The entry's dates still ahead among agenda feed items, soonest first. */
export function upcomingOccurrencesOf(items, entryId, now = new Date()) {
  return items
    .filter(
      (item) =>
        item.source === 'manual' &&
        item.source_id === entryId &&
        typeof item.metadata?.occurrence_date === 'string' &&
        !isOccurrencePast(item.metadata.occurrence_date, now)
    )
    .sort((a, b) => a.datetime.localeCompare(b.datetime))
}

/**
 * Up to `count` dates of a series from `from` on, skipping those already offered.
 *
 * @param {{
 *   fetchAgenda: (range: {from: string, to: string}) => Promise<object[]>,
 *   entry: {id: string, recurrence_frequency: string, recurrence_until_date: ?string},
 *   from: string,
 *   count: number,
 *   offered?: string[],
 *   now?: Date
 * }} options
 * @returns {Promise<{occurrences: object[], nextFrom: string, hasMore: boolean}>} agenda items,
 *   where the next read starts, and whether the series goes on past them
 */
export async function readUpcomingOccurrences({
  fetchAgenda,
  entry,
  from,
  count,
  offered = [],
  now = new Date()
}) {
  const until = entry.recurrence_until_date ?? null
  const seen = new Set(offered)
  const occurrences = []
  let windowFrom = from

  for (let read = 0; read < MAX_READS; read += 1) {
    if (until !== null && until < windowFrom) {
      return { occurrences, nextFrom: windowFrom, hasMore: false }
    }
    const end = windowEndFor(windowFrom, entry.recurrence_frequency, count)
    const reachesTheEnd = until !== null && end >= until
    const to = reachesTheEnd ? until : end

    const items = await fetchAgenda({ from: windowFrom, to })
    for (const item of upcomingOccurrencesOf(items, entry.id, now)) {
      if (!seen.has(item.metadata.occurrence_date)) {
        seen.add(item.metadata.occurrence_date)
        occurrences.push(item)
      }
    }

    // The next read starts on the last date kept: the ones offered are skipped, and a date this
    // window brought beyond `count` is read again rather than lost.
    if (occurrences.length >= count) {
      const kept = occurrences.slice(0, count)
      return {
        occurrences: kept,
        nextFrom: kept.at(-1).metadata.occurrence_date,
        hasMore: !reachesTheEnd || occurrences.length > count
      }
    }

    windowFrom = format(addDays(parseISO(to), 1), DAY)
    if (reachesTheEnd) {
      return { occurrences, nextFrom: windowFrom, hasMore: false }
    }
  }

  return { occurrences, nextFrom: windowFrom, hasMore: true }
}
