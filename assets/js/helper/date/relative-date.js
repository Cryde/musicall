import { format, isThisYear, parseISO } from 'date-fns'
import differenceInDays from 'date-fns/differenceInDays'
import distanceInWordsToNow from 'date-fns/formatDistanceToNow'
import { dateFnsLocale } from '../../i18n/formatLocale.js'

export default relativeDate

const DEFAULT_DIFFERENCE_LIMIT = 2

/** Whether `relativeDate` names the day rather than says how long ago it was: « 5 mai », « il y a 2 jours ». */
export function isToldAsDay(value, differenceLimit = DEFAULT_DIFFERENCE_LIMIT) {
  return differenceInDays(new Date(), parseISO(value)) > differenceLimit
}

function relativeDate(value, options = {}) {
  const { differenceLimit = DEFAULT_DIFFERENCE_LIMIT, showHours = true } = options
  const parsedDate = parseISO(value)
  const locale = dateFnsLocale()

  if (isToldAsDay(value, differenceLimit)) {
    if (isThisYear(parsedDate)) {
      return format(parsedDate, `d MMMM${showHours ? ' HH:mm' : ''}`, { locale })
    }
    return format(parsedDate, `d MMMM yyyy${showHours ? ', HH:mm' : ''}`, { locale })
  }

  return distanceInWordsToNow(parsedDate, { locale, addSuffix: true })
}
