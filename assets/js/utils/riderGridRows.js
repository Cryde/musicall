/**
 * A row of the rider's grids, the patch list and the backline (#1467), between the API and the grid.
 * Each grid names its columns with a blank row: the columns are its keys, the blanks its values.
 */

/** A row as the API returns it, as the grid edits it: every column, a missing or null one blank. */
export function gridRowOf(blankRow, apiRow) {
  return Object.fromEntries(
    Object.entries(blankRow).map(([field, blank]) => [field, apiRow[field] ?? blank])
  )
}

/**
 * A grid row as the PUT takes it, every column included since the PUT replaces the row. Text is
 * trimmed and empty text sent as null, as the server stores it, so a field typed into and cleared
 * again does not read as a change forever after.
 */
export function payloadRowOf(blankRow, row) {
  return Object.fromEntries(
    Object.entries(blankRow).map(([field, blank]) => {
      const value = row[field] ?? blank
      return [field, typeof value === 'string' ? value.trim() || null : value]
    })
  )
}

/** What a number cell holds once typed into: digits only, empty is « nothing yet ». */
export function parseDigits(text) {
  const digits = String(text).replace(/\D/g, '')

  return digits === '' ? null : Number(digits)
}

/**
 * The server's violations put back on the rows they name, so a refused save shows where: `inputs`
 * is a whole list, `inputs[3].routing` a cell. `lists` maps a path's root to the list it names; a
 * path under none of them is left for the editor to show above the grid.
 *
 * @param {Array<{ propertyPath?: string, message: string }>} violations
 * @param {Object<string, string>} lists         path root => list
 * @param {function} fieldMessage                (field, message) => the message shown under the row
 * @returns {{ errors: Object<string, { list: string[], rows: Object<number, string[]> }>, unplaced: string[] }}
 */
export function rowErrorsFrom(violations, lists, fieldMessage) {
  const errors = Object.fromEntries(Object.values(lists).map((list) => [list, emptyErrors()]))
  const unplaced = []

  for (const violation of violations) {
    const match = /^(\w+)(?:\[(\d+)])?(?:\.(\w+))?$/.exec(violation.propertyPath ?? '')
    // Own keys only: a path rooted at `constructor` or `toString` names no list.
    const list = match && Object.hasOwn(lists, match[1]) ? lists[match[1]] : undefined
    if (!list) {
      unplaced.push(violation.message)
      continue
    }

    const [, , index, field] = match
    if (index === undefined) {
      errors[list].list.push(violation.message)
      continue
    }

    const rows = errors[list].rows
    rows[index] = [
      ...(rows[index] ?? []),
      field ? fieldMessage(field, violation.message) : violation.message
    ]
  }

  return { errors, unplaced }
}

export function emptyErrors() {
  return { list: [], rows: {} }
}

/** How many of `addedCount` rows a list already holding `count` leaves out under `max`. */
export function rowsLeftOut(count, addedCount, max) {
  return Math.max(0, addedCount - Math.max(0, max - count))
}

/**
 * Inserts `added` into `rows` in place at `at`, the end by default, each with a fresh key, until the
 * list holds `max`. Returns how many were left out, so the caller can say so rather than drop them
 * without a word.
 */
export function insertWithinLimit(rows, added, max, newKey, at = rows.length) {
  const leftOut = rowsLeftOut(rows.length, added.length, max)
  const kept = added.slice(0, added.length - leftOut)
  rows.splice(at, 0, ...kept.map((row) => ({ ...row, key: newKey() })))

  return leftOut
}
