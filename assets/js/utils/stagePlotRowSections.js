import { rowMatcher } from './stagePlotPatch.js'

/**
 * An element's rows across every patch list and backline of the rider (#1486), each section read
 * as `{ title, rows }`, its rows by list (`inputs`, `outputs`, `backline`).
 */

/**
 * The rider's patch lists and backlines in the order they are named: by type as `types` lists
 * them, then by position.
 *
 * @param {object[]} items the rider's sections, as the API returns them
 * @param {string[]} types
 */
export function rowSectionItems(items, types) {
  return items
    .filter((item) => types.includes(item.type))
    .sort((a, b) => types.indexOf(a.type) - types.indexOf(b.type) || a.position - b.position)
}

/**
 * The sections holding rows of `elementId`, each with how many, in the order given.
 *
 * @param {Array<{ rows: Object<string, object[]> }>} sections
 * @returns {Array<{ section: object, count: number }>}
 */
export function linkedRowsBySection(sections, elementId) {
  const linked = rowMatcher(elementId)

  return sections
    .map((section) => ({
      section,
      count: Object.values(section.rows).reduce((sum, rows) => sum + rows.filter(linked).length, 0)
    }))
    .filter(({ count }) => count > 0)
}

/**
 * The rows of each list but those `test(row, list)` accepts, or null when it accepts none, so a
 * section left as it was is not saved again.
 *
 * @param {Object<string, object[]>} rowsByList
 * @returns {Object<string, object[]> | null}
 */
export function rowsWithout(rowsByList, test) {
  const kept = Object.fromEntries(
    Object.entries(rowsByList).map(([list, rows]) => [list, rows.filter((row) => !test(row, list))])
  )
  const removedAny = Object.entries(kept).some(
    ([list, rows]) => rows.length < rowsByList[list].length
  )

  return removedAny ? kept : null
}
