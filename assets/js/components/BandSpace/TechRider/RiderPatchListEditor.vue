<template>
  <div class="flex flex-col gap-4">
    <Message v-if="globalError" severity="error" :closable="false">{{ globalError }}</Message>

    <!-- Tabs, not stacked: a full input list put the outputs 64 rows down. Both panels stay
         mounted, PrimeVue's default, so a hidden grid keeps its edits and its errors. The plot's
         dock draws the tabs itself, beside its backline's. -->
    <Tabs v-model:value="shownList">
      <TabList v-if="showTabs">
        <Tab v-for="direction in PATCH_DIRECTIONS" :key="direction" :value="direction">
          <RiderTabLabel
            :label="patchDirectionLabel(direction)"
            :count="channelCount(rowsByList[direction])"
            :error-count="errorCounts[direction]"
          />
        </Tab>
      </TabList>
      <TabPanels class="!px-0">
        <TabPanel v-for="direction in PATCH_DIRECTIONS" :key="direction" :value="direction">
          <RiderPatchGrid
            :label="patchDirectionLabel(direction)"
            :rows="rowsByList[direction]"
            :max-rows="MAX_ROWS_PER_DIRECTION"
            :errors="errors[direction]"
            :read-only="readOnly"
            :microphone-suggestions="microphoneSuggestions"
            :direction="direction"
            :element-names="elementNames ?? plotElementNames"
            :highlighted-element-ids="highlightedElementIds"
            :selectable-links="selectableLinks"
            :language="techRidersStore.activeRiderLanguage"
            @cell-left="flush"
            @row-hover="(elementId) => emit('row-hover', elementId)"
            @select-element="(elementId) => emit('select-element', elementId)"
          />
        </TabPanel>
      </TabPanels>
    </Tabs>
  </div>
</template>

<script setup>
import Message from 'primevue/message'
import Tab from 'primevue/tab'
import TabList from 'primevue/tablist'
import TabPanel from 'primevue/tabpanel'
import TabPanels from 'primevue/tabpanels'
import Tabs from 'primevue/tabs'
import { onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import bandSpaceTechRidersApi from '../../../api/bandSpace/band-space-tech-riders.js'
import { useRiderPlotElementNames } from '../../../composables/useRiderPlotElementNames.js'
import { useRiderRowLists } from '../../../composables/useRiderRowLists.js'
import { useRiderRowsAutosave } from '../../../composables/useRiderRowsAutosave.js'
import { patchColumnLabel, patchDirectionLabel } from '../../../constants/techRiderPatchColumns.js'
import { useBandTechRidersStore } from '../../../store/bandSpace/bandSpaceTechRiders.js'
import { channelCount, gridRowFrom, payloadRowFrom } from '../../../utils/patchGrid.js'
import {
  directionToReveal,
  firstDirectionInError,
  PATCH_DIRECTIONS
} from '../../../utils/patchListTabs.js'
import RiderPatchGrid from './RiderPatchGrid.vue'
import RiderTabLabel from './RiderTabLabel.vue'

const props = defineProps({
  bandSpaceId: { type: String, required: true },
  riderId: { type: String, required: true },
  /** The patch list item as the API returns it, its `patch_list` with the rows and their `revision`. */
  item: { type: Object, required: true },
  readOnly: { type: Boolean, default: false },
  /** The stage plot's element names by id. Left out, they are read from the rider's plots. */
  elementNames: { type: Object, default: null },
  /** The element selected on the plot, whose rows the grid tints. */
  highlightedElementIds: { type: Array, default: () => [] },
  /** Off in the plot's dock, which shows the directions among its own tabs. */
  showTabs: { type: Boolean, default: true },
  /** In the plot's dock, a row's link selects its element. */
  selectableLinks: { type: Boolean, default: false }
})

/** `reseeded` when the rows on screen were replaced by the server's. */
const emit = defineEmits(['row-hover', 'reseeded', 'select-element'])

/** Mirrors TechRiderPatchRows::MAX_ROWS_PER_DIRECTION. */
const MAX_ROWS_PER_DIRECTION = 64

const { t } = useI18n()
const techRidersStore = useBandTechRidersStore()

/** The direction shown, which the dock drives when it draws the tabs. */
const shownList = defineModel('list', { type: String, default: 'inputs' })
const microphoneSuggestions = ref({ used: [], catalogue: [] })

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
  paths: { inputs: 'inputs', outputs: 'outputs' },
  itemId: () => props.item.id,
  maxRows: MAX_ROWS_PER_DIRECTION,
  gridRowFrom,
  payloadRowFrom,
  fieldMessage: (field, message) =>
    t('band_space_tech_rider.patch_list.field_error', {
      field: patchColumnLabel(field) ?? field,
      message
    })
})

// A held or refused save must not leave its message on the hidden tab. Only when a new direction
// goes wrong, so somebody who opens the other tab on purpose, or edits there while the autosave
// keeps refusing, is not pulled back on every attempt.
watch(
  () => firstDirectionInError(errors),
  () => {
    shownList.value = directionToReveal(errors, shownList.value) ?? shownList.value
  }
)

/**
 * A blank channel is caught here rather than sent. The server would reject it, but with a
 * message about the row's shape, which does not tell somebody who tabbed past a field what to
 * go and fix.
 */
function findBlankChannel() {
  for (const direction of PATCH_DIRECTIONS) {
    const index = rowsByList[direction].findIndex(
      (row) => row.channel === null || row.channel === undefined
    )
    if (index !== -1) return { direction, index }
  }

  return null
}

/** Holds a save the server would refuse with a message about the row's shape, and says why. */
function validate() {
  const blank = findBlankChannel()
  if (!blank) return null

  const message = t('band_space_tech_rider.patch_list.field_required', {
    field: patchColumnLabel('channel')
  })
  errors[blank.direction].rows[blank.index] = [message]

  return message
}

const { flush } = useRiderRowsAutosave({
  itemId: () => props.item.id,
  isReadOnly: () => props.readOnly,
  serverItem: () => props.item,
  listOf: (item) => item.patch_list ?? {},
  revisionOf: (item) => item.patch_list?.revision ?? 0,
  seedRows: seed,
  serialise,
  serialiseList,
  save: (payload, rowsRevision) =>
    techRidersStore.savePatchList(
      props.bandSpaceId,
      props.riderId,
      props.item.id,
      payload,
      rowsRevision
    ),
  reload: () => techRidersStore.reloadItem(props.bandSpaceId, props.riderId, props.item.id),
  validate,
  onSaved: clearErrors,
  onRefused: applyViolations,
  onReseeded: () => emit('reseeded'),
  globalError
})

defineExpose({
  rowsByList,
  errorCounts,
  addRows,
  removeRows,
  payloadRows,
  restoreRows,
  maxRows: MAX_ROWS_PER_DIRECTION
})

// Suggestions only help: without them the cell is a plain text field, so a failure stays quiet.
onMounted(async () => {
  if (props.readOnly) return
  try {
    microphoneSuggestions.value = await bandSpaceTechRidersApi.getMicrophoneSuggestions(
      props.bandSpaceId
    )
  } catch {
    // Typed freely instead.
  }
})
</script>
