import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { rowMatcher } from '../utils/stagePlotRowSections.js'
import { useRiderGridCells } from './useRiderGridCells.js'

/**
 * The rows of a rider grid, the patch list and the backline (#1099, #1467): which are linked to the
 * plot, tinted or in error, and the row menu's insert, duplicate, move and delete. A grid adds only
 * its own items, the patch list its stereo and its colour. Typing into the cells is useRiderGridCells.
 *
 * @param {object}   options
 * @param {object}   options.props          the grid's: rows, maxRows, errors, readOnly, elementNames, highlightedElementIds
 * @param {function} options.newRow         (values) => a row to add, with its key
 * @param {string[]} [options.renewedFields] what a copy takes from a new row rather than its original
 * @param {function} options.deleteLabel    () => the menu's delete item
 * @param {function} [options.ownMenuItems] (row) => the grid's own items, after « Dupliquer »
 * @param {function} options.onLeave        () => void, focus left the table
 */
export function useRiderGridRows({
  props,
  newRow,
  renewedFields = [],
  deleteLabel,
  ownMenuItems = () => [],
  onLeave
}) {
  const { t } = useI18n()

  const rowMenuRef = ref(null)
  const menuRowKey = ref(null)

  const isFull = computed(() => props.rows.length >= props.maxRows)

  const cells = useRiderGridCells({
    rows: () => props.rows,
    isReadOnly: () => props.readOnly,
    isFull: () => isFull.value,
    newRow,
    onLeave
  })

  function linkedName(row) {
    return row.element_id ? (props.elementNames[row.element_id] ?? null) : null
  }

  // Built once per selection, so every row of the template asks a Set.
  const isLinkedToSelection = computed(() => rowMatcher(props.highlightedElementIds))

  function isHighlighted(row) {
    return isLinkedToSelection.value(row)
  }

  function rowHasError(index) {
    return (props.errors.rows?.[index]?.length ?? 0) > 0
  }

  function rowErrorText(index) {
    return (props.errors.rows?.[index] ?? []).join('. ')
  }

  function rowActionsLabel(row, index) {
    return row.name
      ? t('band_space_tech_rider.patch_grid.row_actions_named', { line: index + 1, name: row.name })
      : t('band_space_tech_rider.patch_grid.row_actions', { line: index + 1 })
  }

  function move(fromIndex, toIndex) {
    const rows = props.rows
    if (toIndex < 0 || toIndex >= rows.length) return
    const [moved] = rows.splice(fromIndex, 1)
    rows.splice(toIndex, 0, moved)
  }

  function insertAt(index) {
    props.rows.splice(index, 0, newRow())
    cells.focusCell(index, 'name')
  }

  /** The copy keeps its element but is no suggestion's row: the element's own stays the ticked one. */
  function duplicateRow(index) {
    const copied = Object.fromEntries(
      Object.entries(props.rows[index]).filter(
        ([field]) => field !== 'key' && !renewedFields.includes(field)
      )
    )
    props.rows.splice(index + 1, 0, newRow({ ...copied, suggestion: null }))
  }

  function openRowMenu(event, index) {
    menuRowKey.value = props.rows[index]?.key ?? null
    rowMenuRef.value.toggle(event)
  }

  // By key, the index found again on click: rows can move while the menu is open.
  const rowMenuItems = computed(() => {
    const key = menuRowKey.value
    const row = props.rows.find((candidate) => candidate.key === key)
    if (!row) return []
    const index = props.rows.indexOf(row)
    const at = () => props.rows.findIndex((candidate) => candidate.key === key)

    return [
      {
        label: t('band_space_tech_rider.patch_grid.insert_above'),
        icon: 'pi pi-arrow-up',
        disabled: isFull.value,
        command: () => insertAt(at())
      },
      {
        label: t('band_space_tech_rider.patch_grid.insert_below'),
        icon: 'pi pi-arrow-down',
        disabled: isFull.value,
        command: () => insertAt(at() + 1)
      },
      {
        label: t('band_space_tech_rider.common.duplicate'),
        icon: 'pi pi-copy',
        disabled: isFull.value,
        command: () => duplicateRow(at())
      },
      ...ownMenuItems(row),
      { separator: true },
      // Drag is not an accessible reorder, so the same move is here too.
      {
        label: t('band_space_tech_rider.common.move_up'),
        icon: 'pi pi-chevron-up',
        disabled: index === 0,
        command: () => move(at(), at() - 1)
      },
      {
        label: t('band_space_tech_rider.common.move_down'),
        icon: 'pi pi-chevron-down',
        disabled: index === props.rows.length - 1,
        command: () => move(at(), at() + 1)
      },
      { separator: true },
      {
        label: deleteLabel(),
        icon: 'pi pi-trash',
        danger: true,
        command: () => props.rows.splice(at(), 1)
      }
    ]
  })

  return {
    ...cells,
    isFull,
    linkedName,
    isHighlighted,
    rowHasError,
    rowErrorText,
    rowActionsLabel,
    move,
    rowMenuRef,
    openRowMenu,
    rowMenuItems
  }
}
