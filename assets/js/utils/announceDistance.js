/** Past this many km an ad is « far » (#1562): the distance `SearchWidening::WIDER_RADIUS` widens to. */
export const FAR_DISTANCE_KM = 100

/**
 * The ads near the city they were searched around, and the far ones, each in the order given. Ads
 * searched without a city carry no `distance`, so none of them is far.
 */
export function splitByDistance(announces) {
  const isFar = (announce) => announce.distance > FAR_DISTANCE_KM

  return {
    near: announces.filter((announce) => !isFar(announce)),
    far: announces.filter(isFar)
  }
}
