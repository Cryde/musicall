/**
 * The stage plot editor's panels a musician can hide (#1487): the catalogue, the properties (the
 * inspector, the suggested rows, the legend) and the patch dock. Remembered on the device.
 */
const STAGE_PLOT_PANELS = Object.freeze(['catalogue', 'properties', 'patch'])

/** The switches as stored: a panel missing, or stored as anything but a boolean, is shown. */
export function parsePanels(stored) {
  let saved = null
  try {
    saved = JSON.parse(stored)
  } catch {
    // Corrupt: every panel shown.
  }

  return Object.fromEntries(
    STAGE_PLOT_PANELS.map((panel) => [
      panel,
      typeof saved?.[panel] === 'boolean' ? saved[panel] : true
    ])
  )
}
