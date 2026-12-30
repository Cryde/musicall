import { format, isSameYear } from 'date-fns'
import { dateFnsLocale } from '../i18n/formatLocale.js'
import { i18n } from '../i18n/index.js'
import { availabilitySummary, isOccurrencePast } from './agendaAvailability.js'
import { toAgendaDate } from './agendaDate.js'
import { agendaItemLink, agendaItemTimeLabel } from './agendaItem.js'
import { attachmentIdentifier } from './chatAttachmentIdentifier.js'
import { withCardsChanged } from './chatCardChanges.js'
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

/** « mardi 16 juillet », with its year when it is not this one: whole words, for a screen reader. */
function agendaDayInWords(value, isAllDay, now) {
  const date = toAgendaDate(value, isAllDay)
  if (!date) return ''
  const pattern = isSameYear(date, now) ? 'EEEE d MMMM' : 'EEEE d MMMM yyyy'

  return format(date, pattern, { locale: dateFnsLocale() })
}

/** The leaf of a calendar a date is shown as, « ven. », « 8 », « janv. », or null without a usable date. */
export function agendaDateTile(value, isAllDay) {
  const date = toAgendaDate(value, isAllDay)
  if (!date) return null
  const locale = dateFnsLocale()

  return {
    weekday: format(date, 'EEE', { locale }),
    day: format(date, 'd', { locale }),
    month: format(date, 'MMM', { locale })
  }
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

/** A date that went by while the chat stayed open is past at once, on the server's rule. */
function cardStatus(agenda, now) {
  const isCancelled = agenda.status === 'cancelled'

  return {
    isCancelled,
    isPast:
      !isCancelled && (agenda.status === 'past' || isOccurrencePast(agenda.occurrence_date, now))
  }
}

/** The card in words, for whoever hears it: « Concert, samedi 16 janvier, 20:00 → 22:00, Le Bikini, Passé ». */
export function agendaCardText(attachment, now = new Date()) {
  const { agenda } = attachment
  const { isCancelled, isPast } = cardStatus(agenda, now)

  return [
    attachment.label,
    agendaDayInWords(agenda.starts_at, agenda.is_all_day, now),
    agendaHoursLabel(asAgendaItem(attachment)),
    agenda.location,
    isCancelled && i18n.global.t('band_space_chat.message_attachments.agenda.cancelled'),
    isPast && i18n.global.t('band_space_chat.message_attachments.agenda.past')
  ]
    .filter(Boolean)
    .join(', ')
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
  const { isCancelled, isPast } = cardStatus(agenda, now)
  const showsAvailability = agenda.asks_availability && !isCancelled

  return {
    item,
    tile: agendaDateTile(agenda.starts_at, agenda.is_all_day),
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

/** The messages with every card of one date showing what an answer returned. */
export function withAgendaAnswer(messages, entryId, occurrenceDate, availability) {
  return withCardsChanged(messages, (attachment) =>
    answeredCard(attachment, entryId, occurrenceDate, availability)
  )
}
