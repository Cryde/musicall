<template>
  <section
    ref="dockRef"
    class="flex flex-col gap-2 min-w-0"
    :aria-label="t('band_space_tech_rider.patch_dock.label')"
  >
    <h4 class="font-semibold text-sm">{{ t('band_space_tech_rider.patch_dock.title') }}</h4>

    <Message v-if="notice" severity="warn" :closable="false">{{ notice }}</Message>

    <!-- The lists as on paper: the patch list's two directions and the backline. Every panel stays
         mounted, PrimeVue's default, so a hidden list keeps its edits and still takes the plot's rows. -->
    <Tabs v-model:value="activeTab">
      <TabList>
        <template v-for="section in PLOT_ROW_SECTIONS" :key="section.type">
          <Tab v-for="list in section.lists" :key="list" :value="list">
            <RiderTabLabel
              :label="section.listLabel(list)"
              :count="section.tabCount(editors[section.type]?.rowsByList[list] ?? [])"
              :error-count="editors[section.type]?.errorCounts[list] ?? 0"
            />
          </Tab>
        </template>
      </TabList>
      <TabPanels class="!px-0">
        <!-- One panel per section: a section of several lists shows the one its tab names. Bounded
             on a large screen, so a selected element's row shows without scrolling the page away
             from the stage; on a phone the tab is enough. -->
        <TabPanel
          v-for="section in PLOT_ROW_SECTIONS"
          :key="section.type"
          :value="shownList(section)"
          data-dock-panel
          class="flex flex-col gap-3 lg:max-h-[50vh] lg:overflow-y-auto"
        >
          <StagePlotDockSection
            v-model:chosen-id="chosenIds[section.type]"
            :items="itemsOfType(section.type)"
            :none-text="t(section.noneKey)"
            :create-label="t(section.createKey)"
            :is-creating="creatingType === section.type"
            :read-only="readOnly"
            @create="createSection(section)"
          >
            <template #default="{ item }">
              <!-- The section's own editor, so the dock and the section are the same grid with the
                   same autosave. Only one of the two is ever mounted: the panel shows one section. -->
              <component
                :is="EDITORS[section.type]"
                :ref="(editor) => (editors[section.type] = editor)"
                :key="item.id"
                v-bind="listBinding(section)"
                :band-space-id="bandSpaceId"
                :rider-id="riderId"
                :item="item"
                :read-only="readOnly"
                :element-names="elementNames"
                :highlighted-element-ids="highlightedElementIds"
                :selectable-links="!readOnly"
                @row-hover="(elementId) => emit('row-hover', elementId)"
                @select-element="(elementId) => emit('select-element', elementId)"
                @reseeded="emit('reseeded')"
              />
            </template>
          </StagePlotDockSection>
        </TabPanel>
      </TabPanels>
    </Tabs>
  </section>
</template>

<script setup>
import Message from 'primevue/message'
import Tab from 'primevue/tab'
import TabList from 'primevue/tablist'
import TabPanel from 'primevue/tabpanel'
import TabPanels from 'primevue/tabpanels'
import Tabs from 'primevue/tabs'
import { useToast } from 'primevue/usetoast'
import { computed, nextTick, reactive, ref, shallowReactive, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { PLOT_ROW_SECTIONS } from '../../../../constants/plotRowSections.js'
import { riderSectionTypeLabel } from '../../../../constants/techRider.js'
import { useBandTechRidersStore } from '../../../../store/bandSpace/bandSpaceTechRiders.js'
import { dockListFor, scrollTopToShow } from '../../../../utils/stagePlotDock.js'
import { rowSectionItems } from '../../../../utils/stagePlotRowSections.js'
import RiderBacklineEditor from '../RiderBacklineEditor.vue'
import RiderPatchListEditor from '../RiderPatchListEditor.vue'
import RiderTabLabel from '../RiderTabLabel.vue'
import StagePlotDockSection from './StagePlotDockSection.vue'

/**
 * The rider's patch list and backline, under the stage (#1466, #1467). Each list writes the first
 * section of its type, or the one picked when there are several, and offers to create one when
 * there is none.
 */
const props = defineProps({
  bandSpaceId: { type: String, required: true },
  riderId: { type: String, required: true },
  readOnly: { type: Boolean, default: false },
  /** The plot's element names by id, for the rows linked to one. */
  elementNames: { type: Object, default: () => ({}) },
  /** The selected elements' ids (#1536): their rows are tinted, and the first one shown. */
  highlightedElementIds: { type: Array, default: () => [] }
})

/**
 * `created` with the lists of a new section, once it is ready to take the rows of the plot.
 * `reseeded` when the rows on screen are no longer the ones edited so far: the server's replaced
 * them, or a list now shows another section. `select-element` when a row's link is pressed.
 */
const emit = defineEmits(['row-hover', 'created', 'reseeded', 'select-element'])

/** Every list, in the order of the tabs. */
const TAB_LISTS = PLOT_ROW_SECTIONS.flatMap(({ lists }) => lists)

/**
 * Each section's editor, which exposes `rowsByList`, `errorCounts`, `addRows`, `removeRows`,
 * `payloadRows` and `restoreRows`.
 */
const EDITORS = { patch_list: RiderPatchListEditor, backline: RiderBacklineEditor }

const { t } = useI18n()
const toast = useToast()
const techRidersStore = useBandTechRidersStore()

/** The editor mounted for each section type, while the rider has one. */
const editors = shallowReactive({})
/** The section picked for each type, or null for the first. */
const chosenIds = reactive(Object.fromEntries(PLOT_ROW_SECTIONS.map(({ type }) => [type, null])))
const creatingType = ref(null)
const notice = ref(null)
const activeTab = ref(TAB_LISTS[0])
const dockRef = ref(null)

/** The list a section shows: the open tab when it is one of its own, else its first. */
function shownList(section) {
  return section.lists.includes(activeTab.value) ? activeTab.value : section.lists[0]
}

// The dock draws the tabs of a section of several lists, and follows it when it opens the list of
// an error, as it does on its own page.
function listBinding(section) {
  if (section.lists.length < 2) return {}

  return {
    list: shownList(section),
    showTabs: false,
    'onUpdate:list': (list) => {
      activeTab.value = list
    }
  }
}

function itemsOfType(type) {
  return rowSectionItems(techRidersStore.activeTechRider?.items ?? [], [type])
}

/** The section a type shows, as StagePlotDockSection picks it: the one picked, else its first. */
function shownItem(type) {
  const items = itemsOfType(type)

  return items.find((item) => item.id === chosenIds[type]) ?? items[0] ?? null
}

/** The sections the dock shows, whose rows its editors save (#1486). */
const shownItemIds = computed(() =>
  PLOT_ROW_SECTIONS.map(({ type }) => shownItem(type)?.id).filter(Boolean)
)

/** The rows of each list on screen, a list left out while the rider has no section for it. */
const rows = computed(() =>
  Object.assign({}, ...PLOT_ROW_SECTIONS.map(({ type }) => editors[type]?.rowsByList ?? {}))
)

/** Says how many rows a limit kept out, rather than dropping them without a word. */
function addRows(added) {
  const notices = PLOT_ROW_SECTIONS.flatMap((section) => {
    const editor = editors[section.type]
    const skipped = editor?.addRows(added) ?? 0

    return skipped > 0
      ? [t(section.limitKey, { max: editor.maxRows, count: skipped }, skipped)]
      : []
  })
  notice.value = notices.join(' ') || null
}

/** Removes the rows `test(row, list)` accepts, from every list. */
function removeRows(test) {
  for (const { type } of PLOT_ROW_SECTIONS) editors[type]?.removeRows(test)
}

/** Renames a line of the backline, one of `rows.backline`. */
function renameBacklineRow(row, name) {
  editors.backline?.renameRow(row, name)
}

/** Sets who provides the lines of the backline `matches` accepts (#1539). */
function provideBacklineRows(matches, provider) {
  editors.backline?.provideRows(matches, provider)
}

/** The rows of every list on screen as they are sent, which `restoreRows` puts back. */
function rowsSnapshot() {
  return Object.assign({}, ...PLOT_ROW_SECTIONS.map(({ type }) => editors[type]?.payloadRows()))
}

function restoreRows(byList) {
  for (const { type } of PLOT_ROW_SECTIONS) editors[type]?.restoreRows(byList)
}

// A selection shows its rows: the first tab holding one, unless the open one does, and the first of
// them inside its panel. Once the page has drawn the rows a place has just added.
watch(
  () => props.highlightedElementIds,
  async (elementIds) => {
    if (elementIds.length === 0) return
    activeTab.value = dockListFor(rows.value, elementIds, activeTab.value, TAB_LISTS)
    await nextTick()
    revealFirstRow(elementIds)
  },
  { flush: 'post' }
)

/** Scrolls the panel only: scrollIntoView() would scroll the page away from the stage too. */
function revealFirstRow(elementIds) {
  const ids = new Set(elementIds)
  // The hidden list's rows are there too, not displayed.
  const row = [...(dockRef.value?.querySelectorAll('tr[data-element-id]') ?? [])].find(
    (candidate) => ids.has(candidate.dataset.elementId) && candidate.getClientRects().length > 0
  )
  const panel = row?.closest('[data-dock-panel]')
  if (!panel) return

  panel.scrollTop = scrollTopToShow(
    row.getBoundingClientRect(),
    panel.getBoundingClientRect(),
    panel.scrollTop
  )
}

// An editor mounted, the first ones included, or another section picked, created or deleted: the
// rows the plot's history holds were not these lists'.
watch(
  PLOT_ROW_SECTIONS.map(
    ({ type }) =>
      () =>
        editors[type]
  ),
  () => emit('reseeded'),
  { flush: 'post' }
)

async function createSection(section) {
  creatingType.value = section.type
  try {
    const created = await techRidersStore.createItem(props.bandSpaceId, props.riderId, {
      title: riderSectionTypeLabel(section.type),
      type: section.type
    })
    chosenIds[section.type] = created.id
    // The editor mounts on the next render; the rows go in once it is there.
    await nextTick()
    emit('created', section.lists)
  } catch (e) {
    toast.add({
      severity: 'error',
      summary: t('band_space_tech_rider.common.error'),
      detail: e.message,
      life: 5000
    })
  } finally {
    creatingType.value = null
  }
}

defineExpose({
  rows,
  shownItemIds,
  addRows,
  removeRows,
  renameBacklineRow,
  provideBacklineRows,
  rowsSnapshot,
  restoreRows
})
</script>
