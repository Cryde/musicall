/**
 * What a search card's place line says (#1456): how far the member is when a city is searched, else the city of one
 * of their places, else that they work online. The distance stands alone: it is to the nearest place, which is not
 * always the city the card would name.
 */
export function resultPlace({ distance, city, online }) {
  if (distance != null) return { type: 'distance', distance }
  if (city) return { type: 'city', city, online: !!online }
  if (online) return { type: 'online' }
  return null
}
