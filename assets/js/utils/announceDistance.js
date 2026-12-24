/** Past this many km an ad is « far » (#1562): the distance `SearchWidening::WIDER_RADIUS` widens to. */
export const FAR_DISTANCE_KM = 100

function isFar(announce) {
  return announce.distance > FAR_DISTANCE_KM
}

/**
 * The ads near the city they were searched around, and the far ones, each in the order given. Ads
 * searched without a city carry no `distance`, so none of them is far.
 */
export function splitByDistance(announces) {
  return {
    near: announces.filter((announce) => !isFar(announce)),
    far: announces.filter(isFar)
  }
}

/** Whether a search found ads but none near its city, which its page then says. */
export function areAllFar(announces) {
  return announces.length > 0 && announces.every(isFar)
}

/** « 4.2 km », « 712 km », or nothing for an ad with no distance or posted from the very same point. */
export function announceDistanceLabel(distance) {
  if (!distance) return ''
  const km = Number(distance)
  return km < 10 ? `${km.toFixed(1)} km` : `${Math.round(km)} km`
}
