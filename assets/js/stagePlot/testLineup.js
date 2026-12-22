// A line-up placed as the editor places it, with the rows its elements propose. Node only, for the tests.
import { DEFAULT_ASPECT_RATIO, DEFAULT_STAGE_WIDTH } from '../constants/stagePlot.js'
import { placedEntries, ROW_LISTS, suggestedRows } from '../utils/stagePlotPatch.js'
import { tilePlacement } from './kits.js'
import { lineupPlacements } from './lineups.js'
import { ICONS } from './testCatalogue.js'

export const STAGE = { width: DEFAULT_STAGE_WIDTH, aspect_ratio: DEFAULT_ASPECT_RATIO }

/** What a line-up's element places, as the editor places it: a kit tile its pieces (#1538). */
export const tileOf = ({ icon, x, y, rotation, label }, language, iconsBySlug = ICONS) =>
  tilePlacement(icon, { x, y }, { rotation, label }, { stage: STAGE, iconsBySlug, language })

/**
 * The line-up placed on an empty plot as the editor does, its kit as grouped pieces with the inputs
 * it ticks, with the rows of a patch list already typed.
 */
export function placedLineup(lineup, language, { rows = {}, iconsBySlug = ICONS } = {}) {
  const tickedInputs = new Map()
  const groups = []
  const elements = lineupPlacements(lineup, language).flatMap((placement, index) => {
    const tile = tileOf(placement, language, iconsBySlug)
    const group = tile.group === null ? {} : { group: `g${index}` }
    if (tile.group !== null) groups.push({ id: `g${index}`, label: tile.group })

    return tile.elements.map(({ ticked, ...element }, part) => {
      const id = `e${index}.${part}`
      if (ticked) tickedInputs.set(id, ticked)

      return { ...element, id, ...group }
    })
  })
  const plot = {
    elements,
    stage: STAGE,
    rows: { inputs: [], outputs: [], backline: [], ...rows },
    iconsBySlug,
    language
  }

  return {
    elements,
    groups,
    rows: suggestedRows(placedEntries(elements, plot, ROW_LISTS, tickedInputs), plot)
  }
}
