/** Between an overlay and what it opens from. */
const GAP = 6
/** What it keeps from the sides of the window. */
const MARGIN = 8

/**
 * Where an overlay goes to open above what it was opened from, centred on it: its `left`, and the `bottom`
 * it grows up from. Null when there is no room for it up there.
 *
 * @param {object} options in pixels of the window
 * @param {{top: number, left: number, width: number}} options.anchor
 * @param {number} options.width
 * @param {number} options.height
 * @param {number} options.windowWidth
 * @param {number} options.windowHeight
 * @returns {{left: number, bottom: number}|null}
 */
export function overlayAbove({ anchor, width, height, windowWidth, windowHeight }) {
  if (anchor.top - GAP - height < MARGIN) return null

  const centred = anchor.left + (anchor.width - width) / 2
  const rightmost = windowWidth - MARGIN - width

  return {
    left: Math.max(MARGIN, Math.min(centred, rightmost)),
    bottom: windowHeight - anchor.top + GAP
  }
}
