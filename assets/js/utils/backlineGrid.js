import { DEFAULT_BACKLINE_PROVIDER } from '../constants/techRiderBacklineColumns.js'
import { gridRowOf, payloadRowOf } from './riderGridRows.js'

/**
 * The rules of the backline table (#1467), kept out of the component so they can be tested.
 */

/** Mirrors TechRiderBacklineRows::MIN_QUANTITY and MAX_QUANTITY, pinned by TechRiderBacklineLimitsTest. */
export const MIN_QUANTITY = 1
export const MAX_QUANTITY = 99

/**
 * A backline row with every column at its blank value. The grid's new row, a row read from the API
 * and a row the stage plot proposes all start from it.
 */
export function blankBacklineRow() {
  return {
    quantity: 1,
    name: '',
    provided_by: DEFAULT_BACKLINE_PROVIDER,
    note: '',
    element_id: null,
    suggestion: null
  }
}

/** The provider every one of `rows` names, or null for none at all or for several (#1539). */
export function sharedProvider(rows) {
  const providers = new Set(rows.map((row) => row.provided_by))

  return providers.size === 1 ? [...providers][0] : null
}

/** « Fourni par le groupe » over `rows` (#1539): each of those `matches` accepts provided by `provider`. */
export function setProvider(rows, matches, provider) {
  for (const row of rows) if (matches(row)) row.provided_by = provider
}

export function backlineGridRowFrom(apiRow) {
  return gridRowOf(blankBacklineRow(), apiRow)
}

export function backlinePayloadRowFrom(row) {
  return payloadRowOf(blankBacklineRow(), row)
}

/**
 * The first cell the server would refuse, as `{ index, field }`, or null. Caught before the save,
 * so the message points at the cell rather than at the whole list.
 */
export function firstBacklineProblem(rows) {
  for (const [index, row] of rows.entries()) {
    const { quantity } = row
    if (quantity === null || quantity < MIN_QUANTITY || quantity > MAX_QUANTITY) {
      return { index, field: 'quantity' }
    }
    if (!row.name?.trim()) return { index, field: 'name' }
  }

  return null
}
