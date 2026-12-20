<template>
  <div class="flex flex-col gap-4">
    <Message v-if="globalError" severity="error" :closable="false">{{ globalError }}</Message>

    <RiderBacklineGrid
      :label="riderSectionTypeLabel('backline')"
      :rows="rowsByList.backline"
      :max-rows="MAX_ROWS"
      :errors="errors.backline"
      :read-only="readOnly"
      :element-names="elementNames ?? plotElementNames"
      :highlighted-element-ids="highlightedElementIds"
      :selectable-links="selectableLinks"
      @cell-left="flush"
      @row-hover="(elementId) => emit('row-hover', elementId)"
      @select-element="(elementId) => emit('select-element', elementId)"
    />
  </div>
</template>

<script setup>
import Message from 'primevue/message'
import { useI18n } from 'vue-i18n'
import { useRiderPlotElementNames } from '../../../composables/useRiderPlotElementNames.js'
import { useRiderRowLists } from '../../../composables/useRiderRowLists.js'
import { useRiderRowsAutosave } from '../../../composables/useRiderRowsAutosave.js'
import { riderSectionTypeLabel } from '../../../constants/techRider.js'
import { backlineColumnLabel } from '../../../constants/techRiderBacklineColumns.js'
import { useBandTechRidersStore } from '../../../store/bandSpace/bandSpaceTechRiders.js'
import {
  backlineGridRowFrom,
  backlinePayloadRowFrom,
  firstBacklineProblem,
  MAX_QUANTITY,
  MIN_QUANTITY,
  setProvider
} from '../../../utils/backlineGrid.js'
import RiderBacklineGrid from './RiderBacklineGrid.vue'

/**
 * A backline section (#1467): what the venue has to provide and what the band brings. Saved like the
 * patch list, as a whole list, from here and from the stage plot's dock.
 */
const props = defineProps({
  bandSpaceId: { type: String, required: true },
  riderId: { type: String, required: true },
  /** The backline item as the API returns it, its `backline` with the rows and their `revision`. */
  item: { type: Object, required: true },
  readOnly: { type: Boolean, default: false },
  /** The stage plot's element names by id. Left out, they are read from the rider's plots. */
  elementNames: { type: Object, default: null },
  /** The element selected on the plot, whose rows the grid tints. */
  highlightedElementIds: { type: Array, default: () => [] },
  /** In the plot's dock, a row's link selects its element. */
  selectableLinks: { type: Boolean, default: false }
})

/** `reseeded` when the rows on screen were replaced by the server's. */
const emit = defineEmits(['row-hover', 'reseeded', 'select-element'])

/** Mirrors TechRiderBacklineRows::MAX_ROWS. */
const MAX_ROWS = 64

const { t } = useI18n()
const techRidersStore = useBandTechRidersStore()

const plotElementNames = useRiderPlotElementNames()

const {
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
} = useRiderRowLists({
  paths: { rows: 'backline' },
  itemId: () => props.item.id,
  maxRows: MAX_ROWS,
  gridRowFrom: backlineGridRowFrom,
  payloadRowFrom: backlinePayloadRowFrom,
  fieldMessage: (field, message) =>
    t('band_space_tech_rider.patch_list.field_error', {
      field: backlineColumnLabel(field) ?? field,
      message
    })
})

/** The API's `{ rows }` as the one list of the backline. */
const listsOf = (item) => ({ backline: item.backline?.rows })

/** Holds a save the server would refuse, and says which cell to fix. */
function validate() {
  const problem = firstBacklineProblem(rowsByList.backline)
  if (!problem) return null

  const message =
    problem.field === 'quantity'
      ? t('band_space_tech_rider.backline.quantity_range', {
          field: backlineColumnLabel('quantity'),
          min: MIN_QUANTITY,
          max: MAX_QUANTITY
        })
      : t('band_space_tech_rider.patch_list.field_required', {
          field: backlineColumnLabel('name')
        })
  errors.backline.rows[problem.index] = [message]

  return message
}

const { flush } = useRiderRowsAutosave({
  itemId: () => props.item.id,
  isReadOnly: () => props.readOnly,
  serverItem: () => props.item,
  listOf: listsOf,
  revisionOf: (item) => item.backline?.revision ?? 0,
  seedRows: seed,
  serialise,
  serialiseList,
  save: (payload, rowsRevision) =>
    techRidersStore.saveBackline(
      props.bandSpaceId,
      props.riderId,
      props.item.id,
      payload.backline,
      rowsRevision
    ),
  reload: () => techRidersStore.reloadItem(props.bandSpaceId, props.riderId, props.item.id),
  validate,
  onSaved: clearErrors,
  onRefused: applyViolations,
  onReseeded: () => emit('reseeded'),
  globalError
})

/** A line the stage plot renames, a riser's after a resize (#1490): saved like any edit. */
function renameRow(row, name) {
  if (!props.readOnly) row.name = name
}

/** « Fourni par le groupe » on the stage plot (#1539): the lines `matches` accepts, saved like any edit. */
function provideRows(matches, provider) {
  if (!props.readOnly) setProvider(rowsByList.backline, matches, provider)
}

defineExpose({
  rowsByList,
  errorCounts,
  addRows,
  removeRows,
  renameRow,
  provideRows,
  payloadRows,
  restoreRows,
  maxRows: MAX_ROWS
})
</script>
