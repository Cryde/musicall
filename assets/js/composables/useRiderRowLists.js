import { computed, reactive, ref, watch } from 'vue'
import { patchErrorCount } from '../utils/patchListTabs.js'
import { appendWithinLimit, emptyErrors, rowErrorsFrom } from '../utils/riderGridRows.js'

/**
 * The lists of rows a rider section edits (#1467): the patch list's inputs and outputs, the
 * backline's one list. Holds the rows and their errors, and gives every editor the contract the
 * stage plot's dock drives them through: `rowsByList`, `errorCounts`, `addRows`, `removeRows`.
 *
 * @param {object}   options
 * @param {Object<string, string>} options.paths  the root of the server's violation paths => list
 * @param {function} options.itemId               () => string
 * @param {number}   options.maxRows              the most rows one list holds
 * @param {function} options.gridRowFrom          (apiRow) => a row as the grid edits it
 * @param {function} options.payloadRowFrom       (row) => a row as the PUT takes it
 * @param {function} options.fieldMessage         (field, message) => a cell's message under its row
 */
export function useRiderRowLists({
  paths,
  itemId,
  maxRows,
  gridRowFrom,
  payloadRowFrom,
  fieldMessage
}) {
  const lists = Object.values(paths)
  const rowsByList = Object.fromEntries(lists.map((list) => [list, reactive([])]))
  const errors = reactive(Object.fromEntries(lists.map((list) => [list, emptyErrors()])))
  const globalError = ref(null)
  let keyCounter = 0

  // Server ids are regenerated on every save, so they cannot key a list that survives one.
  const newKey = () => `row-${itemId()}-${keyCounter++}`

  const errorCounts = computed(() =>
    Object.fromEntries(lists.map((list) => [list, patchErrorCount(errors[list])]))
  )

  /** `apiRowsByList` holds each list's rows as the API returns them, a missing one empty. */
  function seed(apiRowsByList) {
    for (const list of lists) {
      const local = (apiRowsByList[list] ?? []).map((row) => ({
        key: newKey(),
        ...gridRowFrom(row)
      }))
      rowsByList[list].splice(0, rowsByList[list].length, ...local)
    }
    clearErrors()
  }

  /** The rows as they would be sent, by list. */
  function serialise() {
    return serialiseRows(rowsByList)
  }

  /** What `serialise` writes, as objects, for a snapshot that holds the plot as well. */
  function payloadRows() {
    return payloadOf(rowsByList)
  }

  /** Rows as the API returns them, in the shape `serialise` produces, to compare without reseeding. */
  function serialiseList(apiRowsByList) {
    return serialiseRows(
      Object.fromEntries(lists.map((list) => [list, (apiRowsByList[list] ?? []).map(gridRowFrom)]))
    )
  }

  function serialiseRows(byList) {
    return JSON.stringify(payloadOf(byList))
  }

  /**
   * Puts back rows `payloadRows` gave, as an edit the autosave sends. Rows already equal are left as
   * they are, so an undo of the plot alone keeps the grid's focus and its messages.
   */
  function restoreRows(byList) {
    if (serialiseList(byList) !== serialise()) seed(byList)
  }

  function payloadOf(byList) {
    return Object.fromEntries(lists.map((list) => [list, byList[list].map(payloadRowFrom)]))
  }

  function clearErrors() {
    for (const list of lists) errors[list] = emptyErrors()
    globalError.value = null
  }

  function applyViolations(violations) {
    const { errors: placed, unplaced } = rowErrorsFrom(violations, paths, fieldMessage)
    Object.assign(errors, placed)
    globalError.value = unplaced.join('. ') || null
  }

  /** Rows the stage plot proposes, by list. Returns how many did not fit under the limit. */
  function addRows(byList) {
    return lists.reduce(
      (skipped, list) =>
        skipped + appendWithinLimit(rowsByList[list], byList[list] ?? [], maxRows, newKey),
      0
    )
  }

  /** Removes the rows `test(row, list)` accepts. */
  function removeRows(test) {
    for (const list of lists) {
      const rows = rowsByList[list]
      for (let index = rows.length - 1; index >= 0; index--) {
        if (test(rows[index], list)) rows.splice(index, 1)
      }
    }
  }

  // A message is addressed by index: adding, deleting or moving a row would leave it on an innocent
  // row. Editing a field cannot, so field edits keep the messages and the rest stay in view.
  watch(
    () => lists.map((list) => rowsByList[list].map((row) => row.key).join()).join('|'),
    clearErrors
  )

  return {
    rowsByList,
    errors,
    globalError,
    errorCounts,
    seed,
    payloadRows,
    restoreRows,
    serialise,
    serialiseList,
    clearErrors,
    applyViolations,
    addRows,
    removeRows
  }
}
