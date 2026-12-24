import { intlLocale } from '../i18n/formatLocale.js'
import { i18n } from '../i18n/index.js'
import { FAR_DISTANCE_KM } from './announceDistance.js'
import { soughtLabel } from './guidedSearch.js'
import { afterDe, cityOf } from './teacherSearch.js'

// `afterDe` leaves an h alone, but this one is mute: « d'harmonicistes », when « de harpistes » keeps its « de ».
const MUTE_H = /^harmoni/i

function soughtOf(sought, locale) {
  return locale.startsWith('fr') && MUTE_H.test(sought) ? `d'${sought}` : afterDe(sought, locale)
}

/**
 * What the musician search says when every ad it found is far (#1562): « Pas encore de batteurs /
 * batteuses à moins de 100 km de Göteborg ».
 */
export function nobodyNearbyTitle({ lookingForBand, instrument, city }) {
  const locale = intlLocale()

  return i18n.global.t('search.musician.nobody_nearby', {
    sought: soughtOf(soughtLabel({ lookingForBand, instrument }), locale),
    km: FAR_DISTANCE_KM,
    city: cityOf(city, locale)
  })
}

/** The same on the member home (#1568): « Pas encore d'annonce à moins de 100 km de Göteborg ». */
export function noAnnounceNearbyText(city) {
  return i18n.global.t('home.member.announces.none_nearby', {
    km: FAR_DISTANCE_KM,
    city: cityOf(city, intlLocale())
  })
}
