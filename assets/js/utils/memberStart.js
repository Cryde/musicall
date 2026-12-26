import { TYPES_ANNOUNCE_BAND } from '../constants/types.js'
import { intlLocale } from '../i18n/formatLocale.js'
import { i18n } from '../i18n/index.js'
import { LOOKING_FOR_BAND, LOOKING_FOR_MUSICIAN } from './homeSearch.js'
import { announceCriteriaFor } from './memberHome.js'
import { instrumentsPayload, musicianForm } from './musicianProfileForm.js'
import { cityOf } from './teacherSearch.js'

/**
 * The first screen of a member without a band (#1608): what it still asks them, what it saves, and what
 * the search that takes its place starts from.
 */

/**
 * What the home still has to ask, null once the profile has both answers.
 *
 * @param {{ criteria: object | null, city: object | null }} memberProfile
 */
export function startQuestions({ criteria, city }) {
  if (criteria && city) return null
  return { asksInstrument: !criteria, asksCity: !city }
}

export function startTitle({ asksInstrument }) {
  const { t } = i18n.global
  return asksInstrument
    ? t('home.member.start.title_instrument')
    : t('home.member.start.title_city')
}

/** Why the member would answer, naming their city once it is known. */
export function startPromise(city) {
  const { t } = i18n.global
  return city
    ? t('home.member.start.promise_near', { city: cityOf(city.name, intlLocale()) })
    : t('home.member.start.promise')
}

/**
 * The props the search form starts from. A member without a band looks for one, unless they said
 * otherwise by skipping the questions. Nothing is filled in when the profile could not be read.
 *
 * @param {{ criteria: object | null, city: object | null } | null} memberProfile
 * @param {{ isStartSkipped?: boolean }} [options]
 */
export function searchStartFor(memberProfile, { isStartSkipped = false } = {}) {
  return {
    initialLookingFor: isStartSkipped ? LOOKING_FOR_MUSICIAN : LOOKING_FOR_BAND,
    initialInstrumentId: isStartSkipped ? null : (memberProfile?.criteria?.instrumentId ?? null),
    initialCity: memberProfile?.city ?? null
  }
}

/** What « Annonces pour toi » searches for once the member picked this instrument. */
export function criteriaForInstrument(instrument) {
  return announceCriteriaFor({
    instruments: [{ instrument_id: instrument.id, instrument_name: instrument.musician_name }]
  })
}

/**
 * The profile's instruments with the picked one first, as the ads go by the first. The PATCH replaces
 * the whole list, so the ones already there are sent back.
 */
export function instrumentsWithPicked(musicianProfile, { instrument, skillLevel }) {
  const others = musicianForm(musicianProfile).instruments.filter(
    (row) => row.instrumentId !== instrument.id
  )
  return instrumentsPayload([{ instrumentId: instrument.id, skillLevel }, ...others])
}

/** Whether the member already has an ad out looking for a band with this instrument. */
export function hasPostedFor(ownAnnounces, criteria) {
  return ownAnnounces.some(
    (announce) =>
      announce.type === TYPES_ANNOUNCE_BAND && announce.instrument.id === criteria.instrumentId
  )
}
