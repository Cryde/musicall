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
