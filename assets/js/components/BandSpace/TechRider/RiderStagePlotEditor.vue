<template>
  <div class="flex flex-col gap-4">
    <Message v-if="globalError" severity="error" :closable="false">{{ globalError }}</Message>
    <!-- Retryable, because without the catalogue there is nothing to place: a transient failure
         would otherwise leave the editor useless until the whole page is reloaded. -->
    <Message v-if="loadError" severity="error" :closable="false">
      <div class="flex flex-wrap items-center justify-between gap-3 w-full">
        <span>{{ loadError }}</span>
        <Button
          :label="t('band_space_tech_rider.common.retry')"
          icon="pi pi-refresh"
          size="small"
          :loading="isLoadingIcons"
          @click="loadIcons"
        />
      </div>
    </Message>

    <div v-if="isLoadingIcons" class="py-8 flex justify-center">
      <ProgressSpinner style="width: 2rem; height: 2rem" />
    </div>

    <template v-else>
      <!-- Above the panels, so it spans the editor. In « Plein écran » it stands in for the rider's
           head and the section's, gone with the Band Space menu. -->
      <div class="flex flex-wrap items-center gap-3">
        <template v-if="isFullScreen">
          <Button
            ref="leaveFullScreenRef"
            :label="t('band_space_tech_rider.stage_plot.leave_full_screen')"
            icon="pi pi-window-minimize"
            severity="secondary"
            outlined
            size="small"
            :title="t('band_space_tech_rider.stage_plot.leave_full_screen_hint')"
            @click="setFullScreen(false)"
          />
          <!-- The page's heading is gone with its head, this one replaces it. -->
          <h1 class="m-0 min-w-0 truncate text-base font-bold">{{ fullScreenTitle }}</h1>
        </template>
        <span class="text-xs text-surface-600 dark:text-surface-300">
          {{
            t('band_space_tech_rider.stage_plot.element_count', {
              count: elements.length,
              max: MAX_ELEMENTS
            })
          }}
        </span>
        <div class="ml-auto flex flex-wrap items-center gap-3">
          <div
            v-if="!readOnly"
            role="group"
            :aria-label="t('band_space_tech_rider.history.label')"
            class="flex items-center gap-1"
          >
            <Button
              v-tooltip.top="t('band_space_tech_rider.history.undo_shortcut')"
              icon="pi pi-undo"
              text
              rounded
              size="small"
              severity="secondary"
              :aria-label="t('band_space_tech_rider.history.undo')"
              :disabled="!canUndo"
              @click="undo"
            />
            <Button
              v-tooltip.top="t('band_space_tech_rider.history.redo_shortcut')"
              icon="pi pi-undo -scale-x-100"
              text
              rounded
              size="small"
              severity="secondary"
              :aria-label="t('band_space_tech_rider.history.redo')"
              :disabled="!canRedo"
              @click="redo"
            />
          </div>
          <!-- Hidden where the browser draws no WebGL: the Plan is then the only view. -->
          <SelectButton
            v-if="canShow3d"
            v-model="view"
            :options="viewOptions"
            option-label="label"
            option-value="value"
            :allow-empty="false"
            size="small"
            :aria-label="t('band_space_tech_rider.stage_3d.view_switch')"
          />
          <!-- In every view, since elements move in each. -->
          <Button
            v-if="!readOnly"
            severity="secondary"
            size="small"
            :outlined="!magnetism"
            :aria-pressed="magnetism"
            :aria-label="t('band_space_tech_rider.stage_plot.magnetism')"
            :title="t('band_space_tech_rider.stage_plot.magnetism_hint')"
            @click="magnetism = !magnetism"
          >
            <i class="pi pi-hashtag" aria-hidden="true" />
            <span class="max-sm:hidden">{{ t('band_space_tech_rider.stage_plot.magnetism') }}</span>
          </Button>
          <Button
            v-if="view !== 'plan'"
            severity="secondary"
            size="small"
            :outlined="!lights"
            :aria-pressed="lights"
            :aria-label="t('band_space_tech_rider.stage_3d.lights')"
            :title="t('band_space_tech_rider.stage_3d.lights_hint')"
            @click="setLights(!lights)"
          >
            <i class="pi pi-lightbulb" aria-hidden="true" />
            <span class="max-sm:hidden">{{ t('band_space_tech_rider.stage_3d.lights') }}</span>
          </Button>
          <ButtonGroup :aria-label="t('band_space_tech_rider.stage_plot.panels')">
            <Button
              v-for="panel in panelSwitches"
              :key="panel.name"
              severity="secondary"
              size="small"
              :outlined="!panels[panel.name]"
              :aria-pressed="panels[panel.name]"
              :aria-label="panel.label"
              :title="panel.hint"
              @click="setPanel(panel.name, !panels[panel.name])"
            >
              <i :class="panel.icon" aria-hidden="true" />
              <span class="max-sm:hidden">{{ panel.label }}</span>
            </Button>
          </ButtonGroup>
          <Button
            v-if="!isFullScreen"
            ref="enterFullScreenRef"
            :label="t('band_space_tech_rider.stage_plot.full_screen')"
            icon="pi pi-window-maximize"
            severity="secondary"
            outlined
            size="small"
            :title="t('band_space_tech_rider.stage_plot.full_screen_hint')"
            @click="setFullScreen(true)"
          />
        </div>
      </div>

      <div class="grid grid-cols-1 gap-4" :class="{ 'lg:grid-cols-[minmax(0,1fr)_16rem]': hasSideColumn }">
        <div class="flex flex-col gap-3 min-w-0">
          <!-- On an empty plot only: a line-up is placed beside nothing, so it never replaces what the
               band placed. -->
          <StagePlotLineupPicker v-if="canStartFromLineup" @place="placeLineup" />
          <!-- The same document in every view, edited the same way, so the autosave sees no difference.
               Leaving « 3D » or « Public » unmounts the scene, which gives its WebGL context back. -->
          <StagePlot3dView
            v-if="view !== 'plan'"
            ref="stage3dRef"
            :view="view"
            :lights="lights"
            :magnetism="magnetism"
            :elements="elements"
            :stage="stage"
            :icons-by-slug="iconsBySlug"
            :selected-ids="selectedIds"
            :groups="groups"
            :pointed-element="pointedElement"
            :read-only="readOnly"
            @select="select"
            @place="placeAt"
            @double-click="handleDoubleClick"
            @edit-label="focusLabelFor"
            @delete="removeElements"
            @gesture-end="commitStep"
            @unavailable="handle3dUnavailable"
          />
          <StagePlotCanvas
            v-else
            ref="canvasRef"
            :magnetism="magnetism"
            :elements="elements"
            :stage="stage"
            :icons-by-slug="iconsBySlug"
            :selected-ids="selectedIds"
            :groups="groups"
            :pointed-element="pointedElement"
            :channels-by-element="channelsByElement"
            :read-only="readOnly"
            @select="select"
            @place="placeAt"
            @double-click="handleDoubleClick"
            @edit-label="focusLabelFor"
            @delete="removeElements"
            @resized="followSizedLine"
            @gesture-end="commitStep"
          />

          <!-- The plot in words. A drawing conveys nothing to a screen reader, so the same
               information exists as text rather than being locked inside the picture. -->
          <details class="text-xs">
            <summary class="cursor-pointer text-surface-600 dark:text-surface-300">
              {{ t('band_space_tech_rider.stage_plot.text_description', { count: elements.length }) }}
            </summary>
            <ul v-if="elements.length > 0" class="mt-2 flex flex-col gap-0.5">
              <li v-for="element in elements" :key="element.id">{{ describeElement(element, iconsBySlug) }}</li>
            </ul>
            <p v-else class="mt-2 text-surface-600 dark:text-surface-300">
              {{ t('band_space_tech_rider.stage_plot.empty_stage') }}
            </p>
          </details>
        </div>

        <!-- Hidden rather than unmounted, like the dock below: the editor reads the inspector's label
             field and the dock's rows whether they show or not. -->
        <div v-show="hasSideColumn" class="flex flex-col gap-4 min-w-0">
          <StagePlotIconPicker
            v-show="panels.catalogue"
            :icons="icons"
            :read-only="readOnly"
            @place="placeInMiddle"
          />
          <div v-show="panels.properties" class="flex flex-col gap-4 min-w-0">
            <!-- A group selected whole, several elements, else one element or the stage (#1536). -->
            <StagePlotGroupInspector
              v-if="selectedGroup"
              ref="groupInspectorRef"
              :group="selectedGroup"
              :members="selectedElements"
              :icons-by-slug="iconsBySlug"
              :stage="stage"
              :read-only="readOnly"
              @update-label="(label) => (selectedGroup.label = label)"
              @turn-to="turnSelectionTo"
              @move-to-gap="moveSelectionToGap"
              @lock="lockSelection"
              @duplicate="duplicateElements(selectedIds)"
              @ungroup="ungroupSelection"
              @delete="removeElements(selectedIds)"
              @select-member="(id) => select([id])"
              @leave="leaveGroupOf"
              @remove-member="(id) => removeElements([id])"
            />
            <StagePlotSelectionInspector
              v-else-if="selectedElements.length > 1"
              :selected="selectedElements"
              :elements="elements"
              :read-only="readOnly"
              @group="groupSelection"
              @duplicate="duplicateElements(selectedIds)"
              @delete="removeElements(selectedIds)"
              @align="alignSelection"
              @distribute="distributeSelection"
            />
            <StagePlotElementInspector
              v-else
              ref="inspectorRef"
              :element="selectedElement"
              :icon="selectedElement ? (modelOf(selectedElement, iconsBySlug) ?? null) : null"
              :stage="stage"
              :read-only="readOnly"
              @update="updateElement"
              @update-stage="updateStage"
              @duplicate="(id) => duplicateElements([id])"
              @delete="(id) => removeElements([id])"
            />
            <StagePlotElementPatch
              v-if="selectedElement"
              :element-label="elementNames[selectedElement.id]"
              :suggestions="selectedSuggestions"
              :hints="selectedHints"
              :available-lists="availableLists"
              :lines="selectedLines"
              :read-only="readOnly"
              @toggle="toggleSuggestion"
              @remove="removeHintRow"
              @provide="provideSelectedLines"
            />
            <!-- A group or a selection: over every member's lines, a drummer's whole kit (#1539). -->
            <StagePlotBandProvidesSwitch
              v-else-if="selectedElements.length > 1 && selectedLines.length > 0"
              :lines="selectedLines"
              :read-only="readOnly"
              @set="provideSelectedLines"
            />
            <StagePlotLegendEditor
              :legend="legend"
              :icons="icons"
              :read-only="readOnly"
              @add="addLegendEntry"
              @update="updateLegendEntry"
              @remove="removeLegendEntry"
            />
          </div>
        </div>
      </div>

      <StagePlotPatchDock
        v-show="panels.patch"
        ref="dockRef"
        :band-space-id="bandSpaceId"
        :rider-id="riderId"
        :read-only="readOnly"
        :element-names="elementNames"
        :highlighted-element-ids="selectedIds"
        @row-hover="(id) => (pointedId = id)"
        @select-element="selectAndFocus"
        @created="(lists) => recordStep(() => proposeRows([...elements], lists))"
        @reseeded="resetHistory"
      />
    </template>
  </div>
</template>

<script setup>
import { useEventListener, useLocalStorage } from '@vueuse/core'
import Button from 'primevue/button'
import ButtonGroup from 'primevue/buttongroup'
import Message from 'primevue/message'
import ProgressSpinner from 'primevue/progressspinner'
import {
  computed,
  defineAsyncComponent,
  h,
  nextTick,
  onBeforeUnmount,
  reactive,
  ref,
  shallowRef,
  toRaw,
  watch
} from 'vue'
import { useI18n } from 'vue-i18n'
import { useActionToast } from '../../../composables/useActionToast.js'
import { useBandLayoutFocus } from '../../../composables/useBandLayoutFocus.js'
import { useEditHistory } from '../../../composables/useEditHistory.js'
import { useOffDockRowSections } from '../../../composables/useOffDockRowSections.js'
import { useSnapshotAutosave } from '../../../composables/useSnapshotAutosave.js'
import {
  PLOT_ROW_SECTION_TYPES,
  PLOT_ROW_SECTIONS_BY_TYPE
} from '../../../constants/plotRowSections.js'
import {
  DEFAULT_ASPECT_RATIO,
  DEFAULT_STAGE_WIDTH,
  MAX_ELEMENTS,
  MAX_GROUPS,
  PDF_FRONT_BAR_MM,
  PDF_LABEL_FONT_SIZE_MM,
  PDF_LABEL_GAP_MM,
  STAGE_PLOT_SCHEMA_VERSION
} from '../../../constants/stagePlot.js'
import { intlLocale } from '../../../i18n/formatLocale.js'
import { isKitTile, tilePlacement } from '../../../stagePlot/kits.js'
import { lineupPlacements } from '../../../stagePlot/lineups.js'
import { hasProps, propsUnder, sortedProps } from '../../../stagePlot/properties.js'
import { modelOf } from '../../../stagePlot/variants.js'
import { useBandTechRidersStore } from '../../../store/bandSpace/bandSpaceTechRiders.js'
import { channelRangesByElement } from '../../../utils/patchGrid.js'
import {
  alignedPlacements,
  distributedPlacements,
  panelTurn,
  placementsAtGap,
  turnedTo
} from '../../../utils/stagePlotArrange.js'
import { placedCounts } from '../../../utils/stagePlotDock.js'
import {
  anyLocked,
  applyPlacements,
  duplicatePlacements,
  placePoint
} from '../../../utils/stagePlotDrag.js'
import {
  copyGroups,
  groupElements,
  groupMembers,
  leaveGroup,
  ungroup,
  withoutLoneGroups
} from '../../../utils/stagePlotElementGroups.js'
import { escapeStep } from '../../../utils/stagePlotEscape.js'
import { labelSides } from '../../../utils/stagePlotLabels.js'
import {
  catalogueName,
  describeElement,
  elementName,
  elementNamesOf
} from '../../../utils/stagePlotNames.js'
import { parsePanels } from '../../../utils/stagePlotPanels.js'
import {
  contextFor,
  linkedRow,
  placedEntries,
  ROW_LISTS,
  renamedLines,
  suggestedRows,
  suggestionsFor,
  versionRows
} from '../../../utils/stagePlotPatch.js'
import {
  linkedRowsBySection,
  rowMatcher,
  rowSectionItems
} from '../../../utils/stagePlotRowSections.js'
import {
  newElementSize,
  pdfPlotWidth,
  stageWidthOf,
  storedSize
} from '../../../utils/stagePlotScale.js'
import {
  inPlotOrder,
  isMemberAlone,
  selectedGroupId,
  selectionAfterDoubleClick,
  unitOf
} from '../../../utils/stagePlotSelection.js'
import { isWebglAvailable } from '../../../utils/webglSupport.js'
import StagePlotBandProvidesSwitch from './StagePlot/StagePlotBandProvidesSwitch.vue'
import StagePlotCanvas from './StagePlot/StagePlotCanvas.vue'
import StagePlotElementInspector from './StagePlot/StagePlotElementInspector.vue'
import StagePlotElementPatch from './StagePlot/StagePlotElementPatch.vue'
import StagePlotGroupInspector from './StagePlot/StagePlotGroupInspector.vue'
import StagePlotIconPicker from './StagePlot/StagePlotIconPicker.vue'
import StagePlotLegendEditor from './StagePlot/StagePlotLegendEditor.vue'
import StagePlotLineupPicker from './StagePlot/StagePlotLineupPicker.vue'
import StagePlotPatchDock from './StagePlot/StagePlotPatchDock.vue'
import StagePlotSelectionInspector from './StagePlot/StagePlotSelectionInspector.vue'

/**
 * Three.js and the models ship in a chunk of their own, fetched the first time « 3D » or « Public » is
 * chosen, so a rider page that stays on the Plan never downloads them.
 */
const StagePlot3dView = defineAsyncComponent({
  loader: () => import('./StagePlot/StagePlot3dView.vue'),
  loadingComponent: {
    render: () =>
      h(
        'div',
        { class: 'w-full aspect-square max-h-[36rem] flex items-center justify-center' },
        h(ProgressSpinner, { style: 'width: 2rem; height: 2rem' })
      )
  },
  errorComponent: {
    render: () =>
      h(Message, { severity: 'error', closable: false }, () =>
        t('band_space_tech_rider.stage_3d.load_failed')
      )
  }
})

/** The panels a musician hid, kept from one rider to the next. */
const PANELS_STORAGE_KEY = 'stage_plot_panels'

/** Whether the musician left the « Lumières » on, kept from one rider to the next like the panels. */
const LIGHTS_STORAGE_KEY = 'stage_plot_lights'

/** Whether the musician turned « Magnétisme » off, kept like the « Lumières ». */
const MAGNETISM_STORAGE_KEY = 'stage_plot_magnetism'

/** How the toast after a place counts each list. */
const PLACED_ROWS_KEYS = {
  inputs: 'band_space_tech_rider.history.placed_inputs',
  outputs: 'band_space_tech_rider.history.placed_outputs',
  backline: 'band_space_tech_rider.history.placed_backline'
}

/** The toast after a new version, by what its rows did (#1539). */
const VERSION_ROWS_KEYS = {
  added: 'band_space_tech_rider.history.version_rows_added',
  removed: 'band_space_tech_rider.history.version_rows_removed',
  both: 'band_space_tech_rider.history.version_rows_added_removed'
}

/** The toast after a place or a removal, for one element or several, naming their rows or not. */
const HISTORY_KEYS = {
  placed: {
    one: 'band_space_tech_rider.history.placed',
    oneWithRows: 'band_space_tech_rider.history.placed_with_rows',
    several: 'band_space_tech_rider.history.placed_several',
    severalWithRows: 'band_space_tech_rider.history.placed_several_with_rows'
  },
  removed: {
    one: 'band_space_tech_rider.history.removed',
    oneWithRows: 'band_space_tech_rider.history.removed_with_rows',
    several: 'band_space_tech_rider.history.removed_several',
    severalWithRows: 'band_space_tech_rider.history.removed_several_with_rows'
  }
}

const props = defineProps({
  bandSpaceId: { type: String, required: true },
  riderId: { type: String, required: true },
  itemId: { type: String, required: true },
  /** The stored plot document, which is the item's `content`, or null on a fresh item. */
  content: { type: Object, default: null },
  /** The section's title, named in the « Plein écran » bar. */
  title: { type: String, default: '' },
  readOnly: { type: Boolean, default: false }
})

const { t } = useI18n()
const actionToast = useActionToast()

const techRidersStore = useBandTechRidersStore()

const inspectorRef = ref(null)
const groupInspectorRef = ref(null)
const canvasRef = ref(null)
const stage3dRef = ref(null)
const dockRef = ref(null)
/** The element of the patch list row under the pointer. */
const pointedId = ref(null)

const elements = reactive([])
/** The element groups (#1536), `{ id, label }`: each member names its group in `group`. */
const groups = reactive([])
const legend = reactive([])
const stage = reactive({ width: DEFAULT_STAGE_WIDTH, aspect_ratio: DEFAULT_ASPECT_RATIO })
/** The selected elements' ids, in plot order: a group selected whole, or a member alone inside it. */
const selectedIds = ref([])

/** « Plan », « 3D » or « Public ». Asked once: the probe costs a WebGL context, handed back at once. */
const canShow3d = ref(isWebglAvailable())
const view = ref('plan')
const viewOptions = computed(() => [
  { value: 'plan', label: t('band_space_tech_rider.stage_3d.view_plan') },
  { value: '3d', label: t('band_space_tech_rider.stage_3d.view_3d') },
  { value: 'front', label: t('band_space_tech_rider.stage_3d.view_front') }
])

// « Plein écran » and the panels (#1487) -----------------------------------------------------

const { focused: isFullScreen, setFocused } = useBandLayoutFocus()
const enterFullScreenRef = ref(null)
const leaveFullScreenRef = ref(null)
const fullScreenTitle = computed(() =>
  t('band_space_tech_rider.stage_plot.full_screen_title', {
    rider: techRidersStore.activeTechRider?.name ?? '',
    section: props.title
  })
)

/** The button pressed goes with the bar it was in: focus moves to the one that undoes it. */
async function setFullScreen(on) {
  setFocused(on)
  await nextTick()
  if (document.activeElement !== document.body) return
  const counterpart = on ? leaveFullScreenRef : enterFullScreenRef
  counterpart.value?.$el.focus()
}

const panels = ref(readPanels())
const hasSideColumn = computed(() => panels.value.catalogue || panels.value.properties)
const panelSwitches = computed(() => [
  {
    name: 'catalogue',
    icon: 'pi pi-th-large',
    label: t('band_space_tech_rider.stage_plot.panel_catalogue'),
    hint: t('band_space_tech_rider.stage_plot.panel_catalogue_hint')
  },
  {
    name: 'properties',
    icon: 'pi pi-sliders-v',
    label: t('band_space_tech_rider.stage_plot.panel_properties'),
    hint: t('band_space_tech_rider.stage_plot.panel_properties_hint')
  },
  {
    name: 'patch',
    icon: 'pi pi-list',
    label: t('band_space_tech_rider.stage_plot.panel_patch'),
    hint: t('band_space_tech_rider.stage_plot.panel_patch_hint')
  }
])

function readPanels() {
  try {
    return parsePanels(localStorage.getItem(PANELS_STORAGE_KEY))
  } catch {
    return parsePanels(null)
  }
}

function setPanel(panel, shown) {
  panels.value = { ...panels.value, [panel]: shown }
  try {
    localStorage.setItem(PANELS_STORAGE_KEY, JSON.stringify(panels.value))
  } catch {
    // Only the preference is lost.
  }
}

// « Lumières », in « 3D » and « Public » only: never in the plot, so never in the Plan nor the PDF.
const lights = ref(readLights())

function readLights() {
  try {
    return localStorage.getItem(LIGHTS_STORAGE_KEY) === 'true'
  } catch {
    return false
  }
}

function setLights(on) {
  lights.value = on
  try {
    localStorage.setItem(LIGHTS_STORAGE_KEY, String(on))
  } catch {
    // Only the preference is lost.
  }
}

// « Magnétisme » (#1535): moves land on the 10 cm grid while it is on, and Alt flips it for one gesture.
// A blocked storage only loses the preference, as for « Lumières ».
const magnetism = useLocalStorage(MAGNETISM_STORAGE_KEY, true, { onError: () => {} })

useEventListener(document, 'keydown', (event) => {
  const step = escapeStep(event, {
    hasSelection: selectedIds.value.length > 0,
    isMemberAlone: isMemberAlone(selectedIds.value, elements),
    isFullScreen: isFullScreen.value
  })
  if (step === 'to_group') select(unitOf(selectedIds.value[0], elements))
  else if (step === 'deselect') select([])
  else if (step === 'leave_full_screen') setFullScreen(false)
})

onBeforeUnmount(() => setFocused(false))

const isLoadingIcons = ref(true)
const globalError = ref(null)
const loadError = ref(null)

let elementCounter = 0

const icons = computed(() => techRidersStore.stagePlotIcons)
const iconsBySlug = computed(() => techRidersStore.stagePlotIconsBySlug)
const selectedElements = computed(() =>
  elements.filter((element) => selectedIds.value.includes(element.id))
)
/** The one element selected, a member alone included, or null. */
const selectedElement = computed(() =>
  selectedElements.value.length === 1 ? selectedElements.value[0] : null
)
/** The group selected whole, or null. */
const selectedGroup = computed(() => {
  const id = selectedGroupId(selectedIds.value, elements)

  return id ? (groups.find((group) => group.id === id) ?? null) : null
})
const pointedElement = computed(
  () => elements.find((element) => element.id === pointedId.value) ?? null
)
const canStartFromLineup = computed(
  () => !props.readOnly && elements.length === 0 && icons.value.length > 0
)

// The patch list and the backline built from the plot (#1466, #1467) ------------------------

const elementNames = computed(() => elementNamesOf(elements, iconsBySlug.value))

/** The rows of the lists the dock writes, a list left out while the rider has no section for it. */
const plotRows = computed(() => dockRef.value?.rows ?? {})

const availableLists = computed(() => Object.keys(plotRows.value))

/**
 * Each element's input channels, from the dock's rows so they follow its edits. The PDF reads every
 * printed patch list: the two differ only on a rider with several.
 */
const channelsByElement = computed(() => channelRangesByElement(plotRows.value.inputs ?? []))

const riderLanguage = computed(() => techRidersStore.activeRiderLanguage)

function plotWith(rows) {
  return {
    elements,
    stage,
    rows,
    iconsBySlug: iconsBySlug.value,
    language: riderLanguage.value
  }
}

// A drag moves the plot on every pointer move: the previous array is kept while it reads the same, so
// the panel below does not render again for nothing.
const keptIfSame = (previous, next) =>
  previous && JSON.stringify(previous) === JSON.stringify(next) ? previous : next

// A kit's piece is named by where its group's others stand (#1538), so a drag reads them again.
const selectedSuggestions = computed((previous) => {
  const element = selectedElement.value
  if (!element) return []
  const rows = plotRows.value
  const suggestions = suggestionsFor(
    element,
    iconsBySlug.value,
    stage,
    riderLanguage.value,
    elements
  ).map((suggestion) => ({
    ...suggestion,
    row: rows[suggestion.list] ? linkedRow(rows[suggestion.list], element.id, suggestion.key) : null
  }))

  return keptIfSame(previous, suggestions)
})

const selectedHints = computed((previous) =>
  keptIfSame(
    previous,
    selectedElement.value ? contextFor(selectedElement.value, plotWith(plotRows.value)).hints : []
  )
)

/**
 * The rows `placed` brings to `lists`, in the usual order of a patch list, after the channels
 * already taken. A kit tile ticks a piece's inputs `tickedInputs` holds (#1538).
 */
function proposeRows(placed, lists = ROW_LISTS, tickedInputs = new Map()) {
  if (availableLists.value.length === 0 || props.readOnly || placed.length === 0) return

  const plot = plotWith(plotRows.value)
  dockRef.value.addRows(suggestedRows(placedEntries(placed, plot, lists, tickedInputs), plot))
}

/** Removes the rows of one list that `matches` accepts. */
function removeRowsOf(list, matches) {
  dockRef.value?.removeRows((row, rowList) => rowList === list && matches(row))
}

function toggleSuggestion({ suggestion, checked }) {
  const element = selectedElement.value
  const rows = plotRows.value
  if (!element || !rows[suggestion.list]) return

  recordStep(() => {
    if (checked) {
      dockRef.value.addRows(suggestedRows([{ element, suggestion }], plotWith(rows)))
    } else {
      removeRowsOf(suggestion.list, rowMatcher([element.id], suggestion.key))
    }
  })
}

function removeHintRow({ elementId, list, key }) {
  recordStep(() => removeRowsOf(list, rowMatcher([elementId], key)))
}

/** The lines of backline of the selected elements, which « Fourni par le groupe » sets (#1539). */
const selectedLines = computed(() =>
  (plotRows.value.backline ?? []).filter(rowMatcher(selectedIds.value))
)

/** « Fourni par le groupe », one step: every line of the selection the band's, or the organiser's. */
function provideSelectedLines(provider) {
  const matches = rowMatcher(selectedIds.value)
  recordStep(() => dockRef.value?.provideBacklineRows(matches, provider))
}

/**
 * An element's lines name its new size, version or properties, unless the band named them (#1490,
 * #1528, #1537). `previous` is the element before, whole or only what changed.
 */
function followRenamedLines(element, previous) {
  for (const line of renamedLines(element, previous, plotWith(plotRows.value))) {
    dockRef.value?.renameBacklineRow(line.row, line.name)
  }
}

/** A grip let go on the Plan. */
function followSizedLine({ id, previous }) {
  const element = elements.find((candidate) => candidate.id === id)
  if (element) followRenamedLines(element, previous)
}

/** The sections the dock shows, whose editors save their rows. */
const shownItemIds = () => dockRef.value?.shownItemIds ?? []

/**
 * Every patch list and backline of the rider with its rows now: as the dock edits them for the
 * sections it shows, as the plot's history holds them for the others (#1486).
 */
function riderRowSections() {
  const shown = shownItemIds()

  return rowSectionItems(techRidersStore.activeTechRider?.items ?? [], PLOT_ROW_SECTION_TYPES).map(
    (item) => ({
      title: item.title,
      rows: shown.includes(item.id)
        ? dockRowsOf(item.type)
        : (offDockSections.rowsOf(item.id) ?? {})
    })
  )
}

function dockRowsOf(type) {
  const { lists } = PLOT_ROW_SECTIONS_BY_TYPE[type]

  return Object.fromEntries(lists.map((list) => [list, plotRows.value[list] ?? []]))
}

/** The rows linked to the elements of `ids`, named by section, or null when they have none. */
function linkedRowsText(ids) {
  const sectionCounts = linkedRowsBySection(riderRowSections(), ids)
  if (sectionCounts.length === 0) return null

  return new Intl.ListFormat(intlLocale(), { type: 'conjunction' }).format(
    sectionCounts.map(({ section, count }) =>
      t('band_space_tech_rider.history.rows_in_section', { section: section.title, count }, count)
    )
  )
}

/** A toast that says what an action did, with « Annuler » for the step it made. */
function offerUndo(message) {
  actionToast.show(message, { label: t('band_space_tech_rider.history.undo'), ...undoOffer() })
}

/**
 * The catalogue as the document reads it, to know which elements keep a size. Reactive, so the
 * autosave watches the sizes once they are known: before, a resize made first was never sent.
 */
const documentIcons = shallowRef(iconsBySlug.value)

/**
 * The document as it will be stored. Keys are snake_case and coordinates are fractions, matching
 * what the validator accepts; `undefined` never appears because JSON would drop it silently.
 */
function toPlot() {
  return plotDocument(elements, legend, stage, groups)
}

/**
 * Shared by the editor's own state and the server's, so the two compare as equal when they are. A
 * plot saved before #1463 reads here as it is drawn: 8 m wide, its risers as the squares their
 * `scale` drew, and a drum rug saved before #1527 at its model's size, so opening one does not save it.
 */
function plotDocument(plotElements, plotLegend, plotStage, plotGroups = []) {
  const stageWidth = stageWidthOf(plotStage)

  return {
    version: STAGE_PLOT_SCHEMA_VERSION,
    stage: { aspect_ratio: plotStage?.aspect_ratio ?? DEFAULT_ASPECT_RATIO, width: stageWidth },
    elements: plotElements.map((element) => ({
      id: element.id,
      icon: element.icon,
      x: element.x,
      y: element.y,
      rotation: element.rotation ?? 0,
      label: element.label?.trim() ? element.label.trim() : null,
      colour: element.colour ?? null,
      // Only on a version away from the default (#1528), so a plot saved before reads unchanged.
      ...(element.variant ? { variant: element.variant } : {}),
      // Left out when false (#1535), for the same reason.
      ...(element.locked ? { locked: true } : {}),
      // Like the groups below, only once there is one (#1536).
      ...(element.group ? { group: element.group } : {}),
      // Only what differs from a default (#1537), sorted as « Propriétés » writes it.
      ...(hasProps(element.props) ? { props: { ...element.props } } : {}),
      ...storedSize(element, documentIcons.value[element.icon], stageWidth)
    })),
    ...(plotGroups.length > 0
      ? {
          groups: plotGroups.map((group) => ({
            id: group.id,
            label: group.label?.trim() ? group.label.trim() : null
          }))
        }
      : {}),
    legend: plotLegend.map((entry) => ({
      icon: entry.icon,
      label: entry.label?.trim() ? entry.label.trim() : null
    }))
  }
}

/**
 * Each label's side, decided at the PDF's size so it holds on paper. Added on the way out, not kept
 * in the snapshot: it follows from the rest of the plot, so it never needs a save of its own.
 */
function withLabelSides(plot) {
  const { labels, groupLabels } = labelSides(plot.elements, iconsBySlug.value, plot.stage, {
    width: pdfPlotWidth(plot.stage.aspect_ratio),
    fontSize: PDF_LABEL_FONT_SIZE_MM,
    gap: PDF_LABEL_GAP_MM,
    frontBar: PDF_FRONT_BAR_MM,
    groups: plot.groups ?? []
  })
  const withSide = (entry, side) => (side ? { ...entry, label_side: side } : entry)

  return {
    ...plot,
    elements: plot.elements.map((element) => withSide(element, labels[element.id])),
    ...(plot.groups
      ? { groups: plot.groups.map((group) => withSide(group, groupLabels[group.id])) }
      : {})
  }
}

function serialise() {
  return JSON.stringify(toPlot())
}

/** Puts a plot document on screen: the server's, or a step of the history. */
function applyPlot(plot) {
  const stageWidth = stageWidthOf(plot.stage)
  elements.splice(
    0,
    elements.length,
    ...(plot.elements ?? []).map((element) => ({
      // Whole, so a riser keeps its size, or its old scale, before the catalogue says it is one.
      ...element,
      rotation: element.rotation ?? 0,
      label: element.label ?? '',
      colour: element.colour ?? null,
      // PHP reads `{}` back as `[]` (#1537).
      ...('props' in element ? { props: sortedProps(element.props) } : {})
    }))
  )
  groups.splice(
    0,
    groups.length,
    ...(plot.groups ?? []).map((group) => ({ id: group.id, label: group.label ?? '' }))
  )
  legend.splice(0, legend.length, ...(plot.legend ?? []).map((entry) => ({ ...entry })))
  Object.assign(stage, {
    width: stageWidth,
    aspect_ratio: plot.stage?.aspect_ratio ?? DEFAULT_ASPECT_RATIO
  })

  // The selection survives a reseed when its element does. Clearing it unconditionally desynced
  // selection from focus: the canvas only selects on a focus *event*, so an element that keeps
  // focus across a cancel never re-emits, and the user ends up focused on an element whose
  // inspector is empty and whose handles have vanished. Swapping items empties it on its own here,
  // because none of the new ids match.
  const kept = inPlotOrder(selectedIds.value, elements)
  if (kept.length !== selectedIds.value.length) selectedIds.value = kept
}

function seedPlot() {
  applyPlot(props.content ?? {})
  globalError.value = null
}

/**
 * Ids are generated client side and stored, unlike the patch list's, because the plot correlates
 * an element with the selection and with the legend. Prefixed with the item so two editors open at
 * once cannot mint the same one.
 */
function nextElementId() {
  return `${props.itemId.slice(0, 8)}-${Date.now().toString(36)}-${elementCounter++}`
}

/**
 * A new element at its catalogue size and named after its icon, but for `overrides`, which are set
 * before it is placed: its rows are proposed next, and a voice's row is named after its label.
 */
function addElement(slug, x, y, overrides = {}) {
  if (!hasRoomForElements(1)) return null

  const icon = iconsBySlug.value[slug]
  const element = {
    id: nextElementId(),
    icon: slug,
    x,
    y,
    rotation: 0,
    // Defaulted to the icon's catalogue name so an unlabelled plot still reads, rather than a
    // placeholder that says nothing on a printed page. In the rider's language, the page's.
    label: catalogueName(icon, riderLanguage.value),
    colour: null,
    ...newElementSize(icon, stage.width),
    ...overrides
  }
  elements.push(element)
  globalError.value = null

  return element
}

/** Whether `count` more elements fit on the plot, else the error that says so. */
function hasRoomForElements(count) {
  if (elements.length + count <= MAX_ELEMENTS) return true
  globalError.value = t('band_space_tech_rider.stage_plot.too_many_elements', { max: MAX_ELEMENTS })

  return false
}

/** Whether `count` more groups fit on the plot, else the error that says so. */
function hasRoomForGroups(count) {
  if (groups.length + count <= MAX_GROUPS) return true
  globalError.value = t('band_space_tech_rider.stage_plot.too_many_groups', { max: MAX_GROUPS })

  return false
}

/**
 * The elements `place()` adds and all their rows, one step: the first is selected, or all of them
 * with `selectAll`, and `announce(placed)` says what was added in a toast that offers to undo it.
 * Nothing when `place()` adds none. `place()` fills `tickedInputs` for a kit's pieces.
 */
function recordPlace(place, announce, { selectAll = false, tickedInputs = new Map() } = {}) {
  let placed = []
  recordStep(() => {
    placed = place()
    if (placed.length === 0) return
    selectAndFocus(placed[0].id, selectAll ? placed.map(({ id }) => id) : undefined)
    proposeRows(placed, ROW_LISTS, tickedInputs)
  })
  if (placed.length > 0) announce(placed)
}

/** « 9 entrées, 2 retours, 3 lignes de backline » for the rows of `ids` in `rowsByList`, or '' for none. */
function rowCountsText(rowsByList, ids) {
  return placedCounts(rowsByList, ids)
    .map(({ list, count }) => t(PLACED_ROWS_KEYS[list], count))
    .join(', ')
}

/** The rows `placed` brought, counted. */
function placedRowsText(placed) {
  return rowCountsText(
    plotRows.value,
    placed.map(({ id }) => id)
  )
}

/** « Batterie : 9 entrées, 2 retours, 3 lignes de backline », or « 3 éléments : ... » for several. */
function announcePlaced(placed) {
  offerUndo(historyText('placed', placed, placedRowsText(placed)))
}

/** What `verb`, 'placed' or 'removed', did to `list`, naming the `rows` that went with it if any. */
function historyText(verb, list, rows) {
  const keys = HISTORY_KEYS[verb]
  if (list.length > 1) {
    const count = t('band_space_tech_rider.history.placed_elements', list.length)

    return rows
      ? t(keys.severalWithRows, { elements: count, rows })
      : t(keys.several, { elements: count })
  }

  const name = elementName(list[0], iconsBySlug.value)

  return rows ? t(keys.oneWithRows, { element: name, rows }) : t(keys.one, { element: name })
}

/**
 * A starter line-up (#798), one step like a single place: its elements, up to the cap, and all their
 * rows at once, so they come in the usual order of a patch list. Its kit is placed as its tile places
 * it (#1538).
 */
function placeLineup(lineup) {
  const tickedInputs = new Map()
  recordPlace(
    () => {
      const placed = []
      for (const { icon, x, y, rotation, label } of lineupPlacements(lineup, riderLanguage.value)) {
        const added = addTile(icon, x, y, { rotation, label }, tickedInputs)
        if (added.length === 0) break
        placed.push(...added)
      }

      return placed
    },
    (placed) => announceNamedPlace(t(lineup.nameKey), placed),
    { tickedInputs }
  )
}

/**
 * What a tile places at `x`, `y`: its model, or a kit's pieces in a new group (#1538), the inputs the
 * kit ticks for a piece in `tickedInputs`. Nothing when the plot cannot take it whole.
 */
function addTile(slug, x, y, overrides = {}, tickedInputs = new Map()) {
  const tile = tilePlacement(slug, { x, y }, overrides, {
    stage,
    iconsBySlug: iconsBySlug.value,
    language: riderLanguage.value
  })
  if (!hasRoomForElements(tile.elements.length)) return []
  if (tile.group !== null && !hasRoomForGroups(1)) return []

  const group = tile.group === null ? null : nextElementId()
  if (group) groups.push({ id: group, label: tile.group })

  return tile.elements.map(({ icon, ticked, ...element }) => {
    const added = addElement(icon, element.x, element.y, group ? { ...element, group } : element)
    if (ticked) tickedInputs.set(added.id, ticked)

    return added
  })
}

/** « Rock 4 pièces : 11 éléments, 14 entrées, 3 retours, 11 lignes de backline ». */
function announceNamedPlace(name, placed) {
  const count = t('band_space_tech_rider.history.placed_elements', placed.length)
  const rows = placedRowsText(placed)
  offerUndo(
    rows
      ? t('band_space_tech_rider.history.placed_lineup_with_rows', {
          lineup: name,
          elements: count,
          rows
        })
      : t('band_space_tech_rider.history.placed_lineup', { lineup: name, elements: count })
  )
}

/**
 * A tile dropped or chosen: its model, or a kit's pieces (#1538), selected whole and announced as a
 * line-up is.
 */
function placeAt({ slug, x, y }) {
  const tickedInputs = new Map()
  const isKit = isKitTile(slug)
  recordPlace(
    () => addTile(slug, x, y, {}, tickedInputs),
    isKit
      ? (placed) => announceNamedPlace(iconsBySlug.value[slug]?.label ?? slug, placed)
      : announcePlaced,
    { selectAll: isKit, tickedInputs }
  )
}

/**
 * The keyboard placement path: the middle of the stage, then move it with the arrows. Landing in a
 * fixed spot is deliberate, because a pointerless user has no cursor position to place at.
 */
function placeInMiddle(slug) {
  placeAt({ slug, ...placePoint({ x: 0.5, y: 0.5 }, stage, magnetism.value) })
}

function activeView() {
  return view.value === 'plan' ? canvasRef.value : stage3dRef.value
}

function focusElement(id) {
  // Focus moves to the new element so the arrows act on it immediately, with no click needed.
  requestAnimationFrame(() => activeView()?.focusElement(id))
}

function select(ids) {
  selectedIds.value = ids
}

/**
 * An element selected alone and focused as if clicked on the plot: a row's link in the dock, a place.
 * `ids` selects more with it, the copies of a « Dupliquer ».
 */
function selectAndFocus(id, ids = [id]) {
  select(ids)
  focusElement(id)
}

/**
 * A double click on an element: a member of a group is selected alone, and a second double click,
 * as on any other element, goes to its label.
 */
function handleDoubleClick(id) {
  const { selectedIds: ids, editLabel } = selectionAfterDoubleClick(selectedIds.value, id, elements)
  select(ids)
  if (editLabel) focusLabelFor(id)
}

/** The scene could not start or lost its context: back to the Plan, and no switch to fail again. */
function handle3dUnavailable() {
  canShow3d.value = false
  view.value = 'plan'
}

/** What changes how an element's lines are named. */
const NAMING_FIELDS = ['width', 'depth', 'variant', 'props']

function updateElement({ id, ...patch }) {
  const element = elements.find((candidate) => candidate.id === id)
  if (!element) return

  if ('variant' in patch) changeVersion(element, patch.variant)
  else applyPatch(element, patch)
}

/** Writes `patch` on an element, its lines renamed after it, and returns the element as it was. */
function applyPatch(element, patch) {
  const previous = { ...element }
  Object.assign(element, patch)
  // A new version keeps only the properties it has (#1537): a kick down to one tom loses the second's.
  // Only once the catalogue is known: without it every property would look unknown and be dropped.
  const model = modelOf(element, iconsBySlug.value)
  if ('variant' in patch && model) element.props = propsUnder(model.properties, element.props)
  if (NAMING_FIELDS.some((field) => field in patch)) followRenamedLines(element, previous)

  return previous
}

/**
 * A new version, one step with the rows it brings and those it takes (#1539), which a toast names. A
 * row the band renamed stays.
 */
function changeVersion(element, variant) {
  let added = {}
  let removed = {}
  recordStep(() => {
    const previous = applyPatch(element, { variant })
    const change = versionRows(element, previous, plotWith(plotRows.value))
    // The very row versionRows() judged by its name: a second row of the same key stays.
    const doomed = new Set(
      change.removed.map(({ list, key }) =>
        toRaw(linkedRow(plotRows.value[list] ?? [], element.id, key))
      )
    )
    const isRemoved = (row) => doomed.has(toRaw(row))
    removed = rowsWhere(isRemoved)
    dockRef.value?.removeRows(isRemoved)
    if (change.added.length === 0) return

    // After the removal, so a new line takes the provider of the lines its element keeps.
    dockRef.value.addRows(suggestedRows(change.added, plotWith(plotRows.value)))
    // Read back from the dock: a list without a section, or a full one, took none.
    const addedKeys = new Set(change.added.map(({ suggestion }) => listKey(suggestion)))
    const isLinked = rowMatcher([element.id])
    added = rowsWhere(
      (row, list) => isLinked(row) && addedKeys.has(listKey({ list, key: row.suggestion }))
    )
  })
  announceVersionRows(element, added, removed)
}

const listKey = ({ list, key }) => `${list}:${key}`

/** The rows of each list on screen that `test` accepts, by list. */
function rowsWhere(test) {
  return Object.fromEntries(
    Object.entries(plotRows.value).map(([list, rows]) => [
      list,
      rows.filter((row) => test(row, list))
    ])
  )
}

/** « Grosse caisse » change de version : 2 entrées, 1 ligne de backline en plus. */
function announceVersionRows(element, added, removed) {
  const ids = [element.id]
  const params = {
    element: elementName(element, iconsBySlug.value),
    added: rowCountsText(added, ids),
    removed: rowCountsText(removed, ids)
  }
  if (!params.added && !params.removed) return

  const key = params.added && params.removed ? 'both' : params.added ? 'added' : 'removed'
  offerUndo(t(VERSION_ROWS_KEYS[key], params))
}

/**
 * « Dupliquer », one step: a copy of each element of `ids`, all selected. A group copied whole makes a
 * new group with its label, a member copied alone joins its own group (#1536).
 */
function duplicateElements(ids) {
  const sources = elements.filter((element) => ids.includes(element.id))
  if (sources.length === 0 || !hasRoomForElements(sources.length)) return
  const { groupOf, added } = copyGroups(sources, elements, groups, nextElementId)
  if (!hasRoomForGroups(added.length)) return

  // Offset, so the copies are visible instead of sitting on top of the originals. Never locked: the
  // lock is not among the keys copied.
  const places = new Map(
    duplicatePlacements(sources, stage, magnetism.value).map((place) => [place.id, place])
  )
  const copyOf = (source) => {
    const group = groupOf.get(source.id)

    return addElement(source.icon, places.get(source.id).x, places.get(source.id).y, {
      rotation: source.rotation,
      label: source.label,
      colour: source.colour,
      variant: source.variant ?? null,
      ...(hasProps(source.props) ? { props: { ...source.props } } : {}),
      ...(group ? { group } : {}),
      ...storedSize(source, iconsBySlug.value[source.icon], stage.width)
    })
  }
  recordPlace(
    () => {
      groups.push(...added)

      return sources.map(copyOf)
    },
    announcePlaced,
    { selectAll: true }
  )
}

/**
 * Their linked rows go with them, in the same step, from every patch list and backline of the rider:
 * they described these elements. A group left with one member is undone. Nothing asks first, the
 * toast's « Annuler » brings it all back.
 */
function removeElements(ids) {
  const removed = elements.filter((element) => ids.includes(element.id))
  if (removed.length === 0) return

  const removedIds = removed.map(({ id }) => id)
  const isLinked = rowMatcher(removedIds)
  const rows = linkedRowsText(removedIds)
  recordStep(() => {
    elements.splice(
      0,
      elements.length,
      ...elements.filter((element) => !removedIds.includes(element.id))
    )
    withoutLoneGroups(elements, groups)
    select(selectedIds.value.filter((id) => !removedIds.includes(id)))
    if (removedIds.includes(pointedId.value)) pointedId.value = null
    dockRef.value?.removeRows(isLinked)
    offDockSections.removeRows(isLinked)
  })

  offerUndo(historyText('removed', removed, rows))
}

/** The field is in « Propriétés », shown for it if the musician hid the panel, and stored as shown. */
function focusPropertiesField(inspector) {
  if (!panels.value.properties) setPanel('properties', true)
  requestAnimationFrame(() => inspector.value?.focusLabel())
}

/**
 * A double click or Enter on the canvas sends the user to the label field rather than editing inline:
 * the group's when it is selected whole, else the element's, selected alone.
 */
function focusLabelFor(id) {
  if (selectedGroup.value && selectedIds.value.includes(id)) {
    focusPropertiesField(groupInspectorRef)

    return
  }
  select([id])
  focusPropertiesField(inspectorRef)
}

// Element groups and arranging a selection (#1536) ------------------------------------------

/**
 * « Grouper », one step: the selection becomes one group, selected whole, and the focus goes to its
 * label, empty for a new group.
 */
function groupSelection() {
  const isNew = !selectedElements.value.some((element) => element.group)
  if (isNew && !hasRoomForGroups(1)) return

  let groupId = null
  recordStep(() => {
    groupId = groupElements(elements, groups, selectedIds.value, nextElementId())
    if (groupId) select(groupMembers(elements, groupId).map(({ id }) => id))
  })
  if (groupId) focusPropertiesField(groupInspectorRef)
}

/** « Dégrouper », one step: its members stay selected, each on its own. */
function ungroupSelection() {
  const group = selectedGroup.value
  if (group) recordStep(() => ungroup(elements, groups, group.id))
}

/** « Sortir du groupe », one step: the rest of the group stays selected. */
function leaveGroupOf(id) {
  recordStep(() => {
    leaveGroup(elements, groups, id)
    select(selectedIds.value.filter((selected) => selected !== id))
  })
}

/** « Verrouiller » on a group, one step: every member at once. */
function lockSelection(locked) {
  recordStep(() => {
    for (const element of selectedElements.value) element.locked = locked
  })
}

function arrangeSelection(placements) {
  if (anyLocked(selectedElements.value) || placements.length === 0) return

  recordStep(() => applyPlacements(elements, placements))
}

function alignSelection(edge) {
  arrangeSelection(
    alignedPlacements(selectedElements.value, elements, edge, iconsBySlug.value, stage)
  )
}

function distributeSelection(axis) {
  arrangeSelection(
    distributedPlacements(selectedElements.value, elements, axis, iconsBySlug.value, stage)
  )
}

/** A position field of the group's box: written as the element's are, saved once typing stops. */
function moveSelectionToGap({ edge, gap }) {
  if (anyLocked(selectedElements.value)) return

  applyPlacements(
    elements,
    placementsAtGap(edge, gap, selectedElements.value, iconsBySlug.value, stage)
  )
}

/** The turn the group's slider is in, so dragging it back brings every member back. */
let selectionTurn = null

/** The group's angle, its first member's, the others turning about the group's centre with it. */
function turnSelectionTo(rotation) {
  if (anyLocked(selectedElements.value)) return

  selectionTurn = panelTurn(selectionTurn, selectedElements.value, iconsBySlug.value, stage)
  const turned = turnedTo(selectionTurn, rotation, stage)
  if (!turned) return

  selectionTurn = turned.turn
  applyPlacements(elements, turned.placements)
}

function updateStage(size) {
  Object.assign(stage, size)
}

function addLegendEntry(entry) {
  recordStep(() => legend.push(entry))
}

function updateLegendEntry({ index, label }) {
  if (legend[index]) legend[index].label = label
}

function removeLegendEntry(index) {
  recordStep(() => legend.splice(index, 1))
}

async function loadIcons() {
  isLoadingIcons.value = true
  loadError.value = null
  try {
    await techRidersStore.loadStagePlotIcons()
  } catch (e) {
    loadError.value = t('band_space_tech_rider.stage_plot.icons_failed', { message: e.message })
  } finally {
    isLoadingIcons.value = false
  }
}

// Seeded before autosave takes its first snapshot, so a freshly opened plot reads as saved.
seedPlot()

// Debounced like every other section: a drag moves an element dozens of times, and only the
// position it settles on is sent, once the pointer has been still for the delay.
const { markSaved, shouldReseed } = useSnapshotAutosave({
  itemId: () => props.itemId,
  isReadOnly: () => props.readOnly,
  serialise,
  save: async (plot) => {
    globalError.value = null
    await techRidersStore.saveStagePlot(
      props.bandSpaceId,
      props.riderId,
      props.itemId,
      withLabelSides(plot)
    )
  },
  // The server's own message, so a rule the editor does not mirror still reaches the user.
  onError: (e) => {
    globalError.value = e.isValidationError
      ? (e.violations ?? []).map((violation) => violation.message).join('. ')
      : e.message
    return globalError.value
  }
})

// Undo and redo (#1483) ----------------------------------------------------------------------

/**
 * A step is the plot, the dock's rows and those of the rider's other patch lists and backlines
 * together, so « Annuler » after removing a drum kit brings back the kit and all its rows at once.
 */
function historySnapshot() {
  return JSON.stringify({
    plot: toPlot(),
    rows: dockRef.value?.rowsSnapshot() ?? {},
    offDock: offDockSections.snapshot()
  })
}

/**
 * Written like any edit, never marked saved, so both autosaves send what it brings back. A half
 * the step left alone stays as it is on screen.
 */
function restoreSnapshot(snapshot) {
  const { plot, rows, offDock } = JSON.parse(snapshot)
  if (JSON.stringify(plot) !== serialise()) applyPlot(plot)
  dockRef.value?.restoreRows(rows)
  offDockSections.restore(offDock)
}

// Saved as soon as a step changes them, since no editor of theirs is on screen to do it.
const offDockSections = useOffDockRowSections({
  bandSpaceId: () => props.bandSpaceId,
  riderId: () => props.riderId,
  shownItemIds,
  onReplaced: () => resetHistory()
})

// Every replacement from the server resets it, so an undo never brings back what another member
// saved over: the plot reseeded below, the rows reseeded or reloaded after a 409, another section,
// the rows of a section the dock does not show.
const {
  canUndo,
  canRedo,
  reset: resetHistory,
  commit: commitStep,
  record: recordStep,
  undo,
  redo,
  undoOffer
} = useEditHistory({
  snapshot: historySnapshot,
  restore: restoreSnapshot,
  isEditable: () => !props.readOnly && !isLoadingIcons.value,
  isGesturing: () => activeView()?.isGestureRunning() ?? false
})

function seed() {
  seedPlot()
  markSaved()
  resetHistory()
}

/** The server's plot in the shape `serialise` produces, to compare without reseeding. */
function serialiseServerPlot() {
  const plot = props.content ?? {}
  return JSON.stringify(
    plotDocument(plot.elements ?? [], plot.legend ?? [], plot.stage, plot.groups ?? [])
  )
}

// Reseeds when a save elsewhere replaces the rider. Never over an edit still on its way, and never
// for the answer to our own save, which would reset the selection and the inspector mid-edit.
watch(
  () => props.content,
  () => {
    if (shouldReseed(serialiseServerPlot())) seed()
  }
)

watch(() => props.itemId, seed)

// A catalogue arriving after the seed changes how the document reads: unless the plot was edited
// meanwhile, what is on screen is still the server's plot, so it is still saved. Marked saved in
// the same tick, so the autosave the new catalogue wakes finds nothing to send.
watch(iconsBySlug, (bySlug) => {
  const untouched = serialise() === serialiseServerPlot()
  documentIcons.value = bySlug
  if (untouched) markSaved()
  // A step read before it would not come back as it was.
  resetHistory()
})

loadIcons()
</script>
