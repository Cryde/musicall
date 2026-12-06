import { nextTick, ref } from 'vue'

/**
 * A rider grid typed into like a spreadsheet (#1099, #1467): Entrée goes down a column, Échap puts a
 * cell back, the first keystroke in the empty last row makes it an entry, and leaving the table says
 * the edit is done. Shared by the patch list and the backline.
 *
 * A cell is a `<td :data-cell="`${index}:${field}`" v-bind="cellHandlers(index, field)">` around an
 * input, `index` being `'blank'` on the empty row; the table box takes `ref="tableBoxRef"` and
 * `@focusout="handleTableFocusOut"`.
 *
 * @param {object}   options
 * @param {function} options.rows        () => the rows, mutated in place
 * @param {function} options.isReadOnly  () => boolean
 * @param {function} options.isFull      () => boolean, whether a row can still be added
 * @param {function} options.newRow      (values) => a row to add, with its key
 * @param {function} options.onLeave     () => void, focus left the table
 */
export function useRiderGridCells({ rows, isReadOnly, isFull, newRow, onLeave }) {
  const tableBoxRef = ref(null)
  // What a cell held when it took focus, for Échap.
  let focusedCell = null

  function cellHandlers(index, field) {
    return {
      onFocusin: () => rememberCell(index, field),
      onKeydown: (event) => handleCellKeydown(event, index, field),
      // Caught on the way down: a suggestion list cancels every Échap before it bubbles here.
      onKeydownCapture: (event) => handleCellEscape(event, index, field)
    }
  }

  /**
   * Saves as soon as focus leaves the table, which says the editing is over. Moving between cells
   * leaves it to the autosave's debounce: a save replaces the whole list, one per cell is churn. A
   * suggestion list lives outside the table, so picking from one is not leaving it.
   */
  function handleTableFocusOut(event) {
    const next = event.relatedTarget
    if (next && (tableBoxRef.value?.contains(next) || next.closest?.('.p-autocomplete-overlay')))
      return
    onLeave()
  }

  /** An Entrée that confirms an input method's composition is not one of ours. */
  function isComposing(event) {
    return event.isComposing || event.keyCode === 229
  }

  function rememberCell(index, field) {
    const row = index === 'blank' ? null : rows()[index]
    focusedCell = row ? { key: row.key, field, value: row[field] } : null
  }

  async function focusCell(index, field) {
    await nextTick()
    const input = tableBoxRef.value?.querySelector(`[data-cell="${index}:${field}"] input`)
    if (!input) return
    input.focus()
    input.setSelectionRange?.(input.value.length, input.value.length)
  }

  /**
   * Entrée goes down a row in the same column, onto the empty row after the last. Échap puts back
   * what the cell held when it was entered. Both step aside when a suggestion list used the key.
   */
  function handleCellKeydown(event, index, field) {
    if (event.defaultPrevented || isReadOnly() || event.key !== 'Enter' || isComposing(event))
      return

    event.preventDefault()
    const below = index === 'blank' ? 'blank' : index + 1 < rows().length ? index + 1 : 'blank'
    focusCell(below, field)
  }

  function handleCellEscape(event, index, field) {
    if (event.key !== 'Escape' || isReadOnly() || !focusedCell || index === 'blank') return
    const row = rows()[index]
    if (row?.key !== focusedCell.key) return
    row[field] = focusedCell.value
  }

  /**
   * The first keystroke in the empty row makes it a real entry, and the cursor moves with it. The
   * empty row is never bound to anything, so its input is cleared by hand for the next one.
   */
  function promote(event, field, value) {
    // Mid-composition the text is not final, and clearing it would break the word being typed.
    if (event.isComposing) return
    event.target.value = ''
    if (isFull() || value === null || value === '') return
    rows().push(newRow({ [field]: value }))
    focusCell(rows().length - 1, field)
  }

  return { tableBoxRef, cellHandlers, handleTableFocusOut, focusCell, promote }
}
