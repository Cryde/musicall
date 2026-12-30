/** Mirrors ChatImagePreviewStreamer::MAX_EDGE_PX: see ChatImagePreviewClientMirrorTest. */
const PREVIEW_EDGE_PX = 640

/**
 * Whether what the bubble shows is smaller than the photo stored, so the viewer has more to load. The server makes
 * every reduced photo exactly this long, and gives a GIF or a photo already small as it is. One that happens to be
 * this long passes for reduced: it is loaded twice, never shown small.
 *
 * @param {{naturalWidth: number, naturalHeight: number}} preview the loaded image
 */
export function isReducedPhoto({ naturalWidth, naturalHeight }) {
  return Math.max(naturalWidth, naturalHeight) === PREVIEW_EDGE_PX
}
