import { format } from 'date-fns'
import { dateFnsLocale } from '../i18n/formatLocale.js'
import { i18n } from '../i18n/index.js'
import { availabilitySummary, isOccurrencePast } from './agendaAvailability.js'
import { toAgendaDate } from './agendaDate.js'
import { agendaItemLink, agendaItemTimeLabel } from './agendaItem.js'
import { attachmentIdentifier } from './chatAttachmentIdentifier.js'
import { formatDateWithWeekday, formatDayWithWeekday } from './date.js'

/**
 * What an agenda card in the chat shows (#1547), from the `agenda` object the API adds to an
 * attachment that points at an agenda entry.
 */

/**
 * « mar. 16 juil. »: how the picker and the composer chip name one date of a series, with its year
 * when it is not this one, so the dates of a yearly series do not read alike. A bare `Y-m-d` reads
 * as that day, like an all day entry.
 */
export function agendaDayLabel(value, isAllDay = true, now = new Date()) {
  const date = toAgendaDate(value, isAllDay)
  if (!date) return ''
  return date.getFullYear() === now.getFullYear()
    ? formatDayWithWeekday(date)
    : formatDateWithWeekday(date)
}

/** « 20:00 → 22:00 », or « Toute la journée » for a date that covers the day. */
export function agendaHoursLabel(item) {
  return agendaItemTimeLabel(item) ?? i18n.global.t('band_space_agenda.common.all_day')
}

/**
 * The composer chip for one agenda feed item, from the picker's date step or « Envoyer dans la
 * discussion » (#1548): a date of a series names it, a one-off is read live.
 */
export function agendaDraftAttachment(item, now = new Date()) {
  const occurrenceDate = item.metadata?.is_recurring_occurrence
    ? item.metadata.occurrence_date
    : null
  const attachment = {
    id: attachmentIdentifier('agenda', item.source_id, occurrenceDate),
    type: 'agenda',
    title: item.title
  }
  if (occurrenceDate) {
    attachment.when = agendaDayLabel(item.datetime, item.is_all_day, now)
  }
  return attachment
}

/**
 * The card as an agenda feed item, which is what the agenda's own helpers and the availability
 * buttons read: one shape, so the card cannot word a time or a link differently from the agenda.
 */
function asAgendaItem(attachment) {
  const { agenda } = attachment
  return {
    source: 'manual',
    source_id: attachment.target_id,
    title: attachment.label,
    datetime: agenda.starts_at,
    end_datetime: agenda.ends_at,
    is_all_day: agenda.is_all_day,
    metadata: { occurrence_date: agenda.occurrence_date, my_availability: agenda.my_answer }
  }
}

/**
 * What one agenda card shows. A date that went by while the chat stayed open reads as past at once,
 * on the server's rule, rather than offering buttons the server would refuse.
 *
 * @param {object} attachment a ChatMessage attachment carrying `agenda`
 * @param {string} bandSpaceId
 * @param {Date} now
 */
export function agendaCardView(attachment, bandSpaceId, now = new Date()) {
  const { agenda } = attachment
  const item = asAgendaItem(attachment)
  const start = toAgendaDate(agenda.starts_at, agenda.is_all_day)
  const locale = dateFnsLocale()
  const isCancelled = agenda.status === 'cancelled'
  const isPast =
    !isCancelled && (agenda.status === 'past' || isOccurrencePast(agenda.occurrence_date, now))
  const showsAvailability = agenda.asks_availability && !isCancelled

  return {
    item,
    tile: start
      ? {
          weekday: format(start, 'EEE', { locale }),
          day: format(start, 'd', { locale }),
          month: format(start, 'MMM', { locale })
        }
      : null,
    time: agendaHoursLabel(item),
    location: agenda.location,
    link: agendaItemLink(item, bandSpaceId),
    isPast,
    isCancelled,
    showsAvailability,
    summary: showsAvailability ? availabilitySummary(agenda.totals) : null,
    canAnswer: agenda.can_answer && !isPast
  }
}

/** Whether a message carries an agenda card, which is what an agenda change has to re-read. */
export function holdsAgendaCard(message) {
  return (message.attachments ?? []).some((attachment) => attachment.agenda)
}

function answeredCard(attachment, entryId, occurrenceDate, availability) {
  if (
    !attachment.agenda ||
    attachment.target_id !== entryId ||
    attachment.agenda.occurrence_date !== occurrenceDate
  ) {
    return attachment
  }

  return {
    ...attachment,
    agenda: { ...attachment.agenda, my_answer: availability.my_answer, totals: availability.totals }
  }
}

/**
 * The messages with every card of one date showing what an answer returned. A message without that
 * card keeps its identity, so the list does not redraw it.
 */
export function withAgendaAnswer(messages, entryId, occurrenceDate, availability) {
  return messages.map((message) => {
    if (!holdsAgendaCard(message)) return message
    const attachments = message.attachments.map((attachment) =>
      answeredCard(attachment, entryId, occurrenceDate, availability)
    )
    return attachments.some((attachment, index) => attachment !== message.attachments[index])
      ? { ...message, attachments }
      : message
  })
}

/**
 * The answers given from the chat, so a read that left before one of them landed does not put the
 * old tally back: `mark()` before the read, `apply(messages, mark)` on what it brought.
 */
export function createAgendaAnswerLedger() {
  let clock = 0
  let answers = []

  return {
    mark() {
      return clock
    },
    record(entryId, occurrenceDate, availability) {
      clock += 1
      answers = [
        ...answers.filter(
          (answer) => answer.entryId !== entryId || answer.occurrenceDate !== occurrenceDate
        ),
        { entryId, occurrenceDate, availability, at: clock }
      ]
    },
    apply(messages, mark) {
      return answers
        .filter((answer) => answer.at > mark)
        .reduce(
          (current, answer) =>
            withAgendaAnswer(current, answer.entryId, answer.occurrenceDate, answer.availability),
          messages
        )
    },
    // The clock keeps running, so a read marked before the clear cannot claim a later answer.
    clear() {
      answers = []
    }
  }
}
