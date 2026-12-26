export const MIN_CITY_QUERY_LENGTH = 2

/**
 * The city a search should use. A picked suggestion is an object and stands; text typed without
 * picking one used to be dropped silently, so the search ran with no location at all. It now takes
 * the first suggestion, which is what somebody typing « Lyon » and pressing Rechercher meant.
 */
export function resolveTypedCity(value, suggestions) {
  if (typeof value !== 'string' || value.trim().length < MIN_CITY_QUERY_LENGTH) return value
  return suggestions[0] ?? value
}

/** Text left in the field that names no city we know: a search must say so rather than run without it. */
export function isUnresolvedCity(value) {
  return typeof value === 'string' && value.trim() !== ''
}

// About 5 km: the geocoder may move a city's point a little between two answers.
const SAME_PLACE_DEGREES = 0.05

/** The suggestion that is this very city, or null: a name alone is shared by towns far apart. */
export function sameCity(suggestions, { latitude, longitude }) {
  return (
    suggestions.find(
      (city) =>
        Math.abs(city.latitude - latitude) < SAME_PLACE_DEGREES &&
        Math.abs(city.longitude - longitude) < SAME_PLACE_DEGREES
    ) ?? null
  )
}
