// How large a model is drawn on its catalogue tile. The tiles share one scale, so a snare reads
// smaller than a drum kit, with a floor that keeps the smallest legible. No three.js here, so the
// rule is tested with `npm test`.

/** The bounding radius, in metres, that fills a tile: a drum kit's. A larger model fills it too. */
export const TILE_FULL_RADIUS = 1.5

/** The least share of a tile a model is drawn across: a DI box or a mic still reads at it. */
export const TILE_FLOOR = 0.6

/**
 * The share of the tile's width a model of bounding radius `radius` is drawn across, from
 * TILE_FLOOR to 1. It grows with the cube root of the size, so sizes still read against each other
 * while a guitar is not lost beside a drum kit: half a drum kit's size is drawn 0.8 as wide.
 */
export function tileShare(radius) {
  return Math.min(1, Math.max(TILE_FLOOR, Math.cbrt(radius / TILE_FULL_RADIUS)))
}
