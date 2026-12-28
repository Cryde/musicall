import { format } from 'date-fns'
import { dateFnsLocale } from '../i18n/formatLocale.js'
import { i18n } from '../i18n/index.js'
import { formatAbsenceRange } from './absenceRange.js'
import { toAgendaDate } from './agendaDate.js'
import { agendaItemTimeLabel } from './agendaItem.js'
import { agendaDateTile, agendaHoursLabel } from './chatAgendaCard.js'
import { nameList } from './nameList.js'

/**
 * How a slot of a date poll reads (#1646): in the reader's language and at their hours, as the agenda will
 * show it once it is kept. The `label` the server writes is for the clients that know no slot.
 */

function asAgendaItem(slot) {
  return {
    source: 'manual',
    datetime: slot.start_datetime,
    end_datetime: slot.end_datetime,
    is_all_day: slot.is_all_day
  }
}

const coversSeveralDays = (slot) => slot.is_all_day && slot.end_datetime !== null

export function slotTile(slot) {
  return agendaDateTile(slot.start_datetime, slot.is_all_day)
}

/** What stands beside the tile: « 19:00 → 23:00 », « Toute la journée », or the days when there are several. */
export function slotHours(slot) {
  return coversSeveralDays(slot)
    ? formatAbsenceRange(slot.start_datetime, slot.end_datetime)
    : agendaHoursLabel(asAgendaItem(slot))
}

/** « vendredi 8 janvier, 19:00 → 23:00 », where there is no tile to say the day. */
export function slotLabel(slot) {
  if (coversSeveralDays(slot)) return slotHours(slot)
  const day = format(toAgendaDate(slot.start_datetime, slot.is_all_day), 'EEEE d MMMM', {
    locale: dateFnsLocale()
  })

  return slot.is_all_day
    ? i18n.global.t('band_space_chat.poll.slot_all_day', { day })
    : `${day}, ${agendaItemTimeLabel(asAgendaItem(slot))}`
}

/** « Julien absent », or null when nobody declared an absence that day. */
export function absentLabel(members) {
  return members.length > 0
    ? i18n.global.t(
        'band_space_chat.poll.absent',
        { names: nameList(members.map((member) => member.display_name)) },
        members.length
      )
    : null
}
