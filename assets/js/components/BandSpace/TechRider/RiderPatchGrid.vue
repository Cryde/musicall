<template>
  <!-- No heading: the tab above names the direction. -->
  <RiderGridFrame
    :label="label"
    :count="rows.length"
    :max-rows="maxRows"
    :read-only="readOnly"
    :list-errors="errors.list ?? []"
  >
    <template v-if="selectedRows.length > 0" #toolbar>
      <div
        role="toolbar"
        :aria-label="t('band_space_tech_rider.patch_grid.selection_actions', { direction: label.toLowerCase() })"
        class="flex flex-wrap items-center gap-1 rounded-lg px-2 py-1 bg-primary-50 dark:bg-primary-950/40 text-sm"
      >
        <span class="font-medium px-1" role="status">{{ selectionLabel }}</span>
        <Button
          :label="t('band_space_tech_rider.common.colour')"
          icon="pi pi-palette"
          severity="secondary"
          text
          size="small"
          aria-haspopup="menu"
          @click="(event) => selectionColourMenuRef.toggle(event)"
        />
        <Button
          :label="t('band_space_tech_rider.patch_grid.renumber')"
          icon="pi pi-sort-numeric-down"
          severity="secondary"
          text
          size="small"
          @click="renumberSelection"
        />
        <Button
          :label="t('band_space_tech_rider.common.delete')"
          icon="pi pi-trash"
          severity="danger"
          text
          size="small"
          @click="removeSelection"
        />
        <Button
          icon="pi pi-times"
          severity="secondary"
          text
          rounded
          size="small"
          :aria-label="t('band_space_tech_rider.patch_grid.deselect')"
          @click="clearSelection"
        />
      </div>
    </template>
    <template #actions>
      <span class="flex-1" />
      <Button
        v-if="!readOnly"
        :label="t('band_space_tech_rider.patch_grid.renumber')"
        icon="pi pi-sort-numeric-down"
        severity="secondary"
        text
        size="small"
        :disabled="rows.length === 0"
        v-tooltip.top="t('band_space_tech_rider.patch_grid.renumber_tooltip')"
        :aria-label="t('band_space_tech_rider.patch_grid.renumber_label', { direction: label.toLowerCase() })"
        @click="renumberAll"
      />
    </template>

    <!-- A block pasted from a spreadsheet waits here: the bar names the columns it read, so a wrong
         guess is caught before dozens of rows are saved. -->
    <div
      v-if="pendingPaste && !readOnly"
      ref="pasteBarRef"
      role="group"
      :aria-label="t('band_space_tech_rider.patch_grid.paste_label')"
      class="flex flex-wrap items-center gap-x-3 gap-y-1 rounded-lg px-3 py-2 bg-primary-50 dark:bg-primary-950/40 text-sm"
      @keydown.esc="cancelPaste"
    >
      <i class="pi pi-table text-primary-700 dark:text-primary-300" aria-hidden="true" />
      <div :id="`${uid}-paste-summary`" class="flex-1 min-w-0">
        <p>{{ pasteSummary }}</p>
        <p v-if="pasteLeftOut > 0" class="text-red-700 dark:text-red-300">
          {{ t('band_space_tech_rider.patch_grid.paste_left_out', { max: maxRows, count: pasteLeftOut }, pasteLeftOut) }}
        </p>
        <p v-if="pasteClashes > 0" class="text-red-700 dark:text-red-300">
          {{ t('band_space_tech_rider.patch_grid.paste_clashes', { count: pasteClashes }, pasteClashes) }}
        </p>
      </div>
      <Button
        :label="t('band_space_tech_rider.common.cancel')"
        severity="secondary"
        text
        size="small"
        :aria-describedby="`${uid}-paste-summary`"
        @click="cancelPaste"
      />
      <Button
        :label="t('band_space_tech_rider.patch_grid.paste_import')"
        icon="pi pi-check"
        size="small"
        :disabled="isFull"
        :aria-describedby="`${uid}-paste-summary`"
        @click="importPaste"
      />
    </div>

    <!-- A table you type into, as in a spreadsheet: no form per row. It scrolls sideways inside its
         own box on a phone rather than squeezing every cell to nothing. Relative, so the sr-only
         labels inside, which are absolutely positioned, are clipped with it and do not widen the page. -->
    <div ref="tableBoxRef" class="relative overflow-x-auto" @focusout="handleTableFocusOut" @paste="handlePaste">
      <table class="w-full table-fixed border-collapse text-sm" :class="layout.minWidth">
        <caption class="sr-only">{{ label }}</caption>
        <colgroup>
          <col class="w-16" />
          <col class="w-24" />
          <col v-for="field in layout.fields" :key="field" :class="COLUMN_WIDTHS[field]" />
          <col class="w-11" />
        </colgroup>
        <thead>
          <tr class="text-xs font-medium text-left text-surface-600 dark:text-surface-300">
            <th scope="col">
              <span class="sr-only">{{ t('band_space_tech_rider.patch_grid.selection_header') }}</span>
            </th>
            <th scope="col" class="px-2 py-1.5">{{ patchColumnLabel('channel') }}</th>
            <th
              v-for="field in layout.fields"
              :key="field"
              scope="col"
              class="px-2 py-1.5"
              :class="field === 'phantom_power' ? 'text-center' : ''"
            >
              {{ patchColumnLabel(field) }}
            </th>
            <th scope="col">
              <span class="sr-only">{{ t('band_space_tech_rider.patch_grid.actions_header') }}</span>
            </th>
          </tr>
        </thead>
        <tbody>
          <template v-for="(row, index) in rows" :key="row.key">
            <tr
              class="group border-t border-surface-200 dark:border-surface-700"
              :data-element-id="row.element_id"
              :class="[
                selectedKeys.has(row.key) || isHighlighted(row) ? 'bg-primary-50 dark:bg-primary-950/30' : '',
                rowHasError(index) ? 'bg-red-50 dark:bg-red-950/30' : '',
                dropTargetKey === row.key ? 'outline-2 outline-primary-400 -outline-offset-2' : ''
              ]"
              @mouseenter="emit('row-hover', row.element_id ?? null)"
              @mouseleave="emit('row-hover', null)"
              @focusin="emit('row-hover', row.element_id ?? null)"
              @focusout="emit('row-hover', null)"
              @dragover="(event) => handleDragOver(event, row.key)"
              @dragleave="handleDragLeave(row.key)"
              @drop="(event) => handleDrop(event, row.key)"
            >
              <td class="px-1">
                <div v-if="!readOnly" class="flex items-center gap-1" :class="ROW_TOOL_VISIBILITY">
                  <!-- Only the handle drags: a draggable row would steal the mouse from its inputs. -->
                  <span
                    class="p-1 cursor-grab text-surface-500 dark:text-surface-400"
                    draggable="true"
                    aria-hidden="true"
                    @dragstart="(event) => handleDragStart(event, row.key)"
                    @dragend="handleDragEnd"
                  >
                    <i class="pi pi-bars text-xs" />
                  </span>
                  <input
                    type="checkbox"
                    class="w-4 h-4 accent-primary-600"
                    :checked="selectedKeys.has(row.key)"
                    :aria-label="
                      row.name
                        ? t('band_space_tech_rider.patch_grid.select_row_named', { line: index + 1, name: row.name })
                        : t('band_space_tech_rider.patch_grid.select_row', { line: index + 1 })
                    "
                    @click="(event) => handleSelectClick(event, row.key)"
                  />
                </div>
              </td>
              <td :data-cell="`${index}:channel`" v-bind="cellHandlers(index, 'channel')">
                <div class="flex items-center gap-1">
                  <span
                    v-if="row.colour"
                    class="w-2.5 h-2.5 rounded-full shrink-0 ml-1"
                    :style="{ backgroundColor: hexFor(row.colour) }"
                    :title="labelFor(row.colour)"
                  >
                    <span class="sr-only">{{
                      t('band_space_tech_rider.patch_grid.colour_status', { colour: labelFor(row.colour) })
                    }}</span>
                  </span>
                  <input
                    :value="row.channel ?? ''"
                    inputmode="numeric"
                    :readonly="readOnly"
                    :class="[CELL_INPUT, 'tabular-nums', clashes(row) ? CELL_INPUT_CLASH : '']"
                    :aria-label="cellLabel('channel', index, row.stereo)"
                    @input="(event) => (row.channel = parseDigits(event.target.value))"
                  />
                  <span v-if="row.stereo" class="shrink-0 pr-1 tabular-nums text-surface-600 dark:text-surface-300">
                    -{{ row.channel === null ? '' : row.channel + 1 }}
                  </span>
                </div>
              </td>
              <td :data-cell="`${index}:name`" v-bind="cellHandlers(index, 'name')">
                <div class="flex items-center">
                  <RiderRowLink
                    :element-name="linkedName(row)"
                    :selectable="selectableLinks"
                    @select="emit('select-element', row.element_id)"
                  />
                  <input
                    v-model="row.name"
                    :readonly="readOnly"
                    :maxlength="FIELD_LIMITS.name"
                    :class="CELL_INPUT"
                    :aria-label="cellLabel('name', index)"
                  />
                </div>
              </td>
              <td :data-cell="`${index}:microphone`" v-bind="cellHandlers(index, 'microphone')">
                <AutoComplete
                  :model-value="row.microphone"
                  :suggestions="microphoneGroups"
                  option-label="name"
                  option-group-label="label"
                  option-group-children="items"
                  complete-on-focus
                  :delay="0"
                  :empty-search-message="t('band_space_tech_rider.patch_grid.microphone_empty')"
                  :search-message="t('band_space_tech_rider.patch_grid.microphone_search', PRIMEVUE_COUNT)"
                  :selection-message="t('band_space_tech_rider.patch_grid.microphone_selection', PRIMEVUE_COUNT)"
                  :disabled="readOnly"
                  :input-class="CELL_AUTOCOMPLETE"
                  class="w-full"
                  :aria-label="cellLabel('microphone', index)"
                  @complete="(event) => (microphoneQuery = event.query)"
                  @update:model-value="(value) => (row.microphone = microphoneValue(value))"
                >
                  <template #optiongroup="{ option }">
                    <span class="text-xs font-semibold text-surface-600 dark:text-surface-300">{{ option.label }}</span>
                  </template>
                  <template #option="{ option }">
                    <span class="flex items-center justify-between gap-3 w-full">
                      <span>{{ option.name }}</span>
                      <span v-if="option.usageCount" class="text-xs text-surface-600 dark:text-surface-300">
                        ×{{ option.usageCount }}
                      </span>
                    </span>
                  </template>
                </AutoComplete>
              </td>
              <td
                :data-cell="`${index}:${layout.listField}`"
                v-bind="cellHandlers(index, layout.listField)"
              >
                <AutoComplete
                  :model-value="row[layout.listField]"
                  :suggestions="listOptions"
                  complete-on-focus
                  :delay="0"
                  :empty-search-message="t('band_space_tech_rider.patch_grid.microphone_empty')"
                  :search-message="t('band_space_tech_rider.patch_grid.microphone_search', PRIMEVUE_COUNT)"
                  :selection-message="t('band_space_tech_rider.patch_grid.microphone_selection', PRIMEVUE_COUNT)"
                  :disabled="readOnly"
                  :input-class="CELL_AUTOCOMPLETE"
                  class="w-full"
                  :aria-label="cellLabel(layout.listField, index)"
                  @complete="(event) => (listQuery = event.query)"
                  @update:model-value="(value) => (row[layout.listField] = typeof value === 'string' ? value : '')"
                />
              </td>
              <td v-if="hasPhantomPower" class="text-center">
                <input
                  v-model="row.phantom_power"
                  type="checkbox"
                  class="w-4 h-4 accent-primary-600"
                  :disabled="readOnly"
                  :aria-label="cellLabel('phantom_power', index)"
                />
              </td>
              <td :data-cell="`${index}:routing`" v-bind="cellHandlers(index, 'routing')">
                <input
                  v-model="row.routing"
                  :readonly="readOnly"
                  :maxlength="FIELD_LIMITS.routing"
                  :class="CELL_INPUT"
                  :aria-label="cellLabel('routing', index)"
                />
              </td>
              <td class="text-right">
                <Button
                  v-if="!readOnly"
                  icon="pi pi-ellipsis-v"
                  severity="secondary"
                  text
                  rounded
                  size="small"
                  :class="ROW_TOOL_VISIBILITY"
                  aria-haspopup="menu"
                  :aria-label="rowActionsLabel(row, index)"
                  @click="(event) => openRowMenu(event, index)"
                />
              </td>
            </tr>
            <tr v-if="rowHasError(index)" class="bg-red-50 dark:bg-red-950/30">
              <td />
              <td :colspan="layout.fields.length + 2" class="px-2 pb-2 text-xs text-red-700 dark:text-red-300" role="alert">
                {{ rowErrorText(index) }}
              </td>
            </tr>
          </template>

          <!-- Always there to type into: typing makes it the next entry, numbered, and a new empty
               row takes its place. The examples only ever show here, in italics, so they can never
               be read as values. -->
          <tr v-if="!readOnly && !isFull" class="border-t border-surface-200 dark:border-surface-700">
            <td />
            <td :data-cell="'blank:channel'" v-bind="cellHandlers('blank', 'channel')">
              <input
                inputmode="numeric"
                :placeholder="String(nextChannel(rows) ?? '')"
                :class="[CELL_INPUT, PLACEHOLDER_STYLE, 'tabular-nums']"
                :aria-label="t('band_space_tech_rider.patch_grid.new_entry_cell', { column: patchColumnLabel('channel') })"
                @input="(event) => promote(event, 'channel', parseDigits(event.target.value))"
                @compositionend="(event) => promote(event, 'channel', parseDigits(event.target.value))"
              />
            </td>
            <template v-for="field in layout.fields" :key="field">
              <td v-if="field === 'phantom_power'" />
              <td v-else :data-cell="`blank:${field}`" v-bind="cellHandlers('blank', field)">
                <input
                  :maxlength="FIELD_LIMITS[field]"
                  :placeholder="
                    field === 'name'
                      ? t('band_space_tech_rider.patch_grid.new_entry_placeholder')
                      : patchColumnPlaceholder(field)
                  "
                  :class="[CELL_INPUT, PLACEHOLDER_STYLE]"
                  :aria-label="t('band_space_tech_rider.patch_grid.new_entry_cell', { column: patchColumnLabel(field) })"
                  @input="(event) => promote(event, field, event.target.value)"
                  @compositionend="(event) => promote(event, field, event.target.value)"
                />
              </td>
            </template>
            <td />
          </tr>
        </tbody>
      </table>
    </div>

    <TieredMenu ref="rowMenuRef" :model="rowMenuItems" popup>
      <template #item="{ item, props: itemProps, hasSubmenu }">
        <a v-bind="itemProps.action" :class="['flex items-center gap-2', item.danger ? 'text-red-700 dark:text-red-300' : '']">
          <span
            v-if="item.swatch !== undefined"
            class="w-3 h-3 rounded-sm border border-surface-300 dark:border-surface-600 shrink-0"
            :style="{ backgroundColor: item.swatch ?? 'transparent' }"
            aria-hidden="true"
          />
          <i v-else-if="item.icon" :class="item.icon" aria-hidden="true" />
          <span class="flex-1">{{ item.label }}</span>
          <i v-if="item.checked" class="pi pi-check text-xs" aria-hidden="true" />
          <i v-if="hasSubmenu" class="pi pi-angle-right text-xs" aria-hidden="true" />
        </a>
      </template>
    </TieredMenu>

    <Menu ref="selectionColourMenuRef" :model="selectionColourItems" popup>
      <template #item="{ item, props: itemProps }">
        <a v-bind="itemProps.action" class="flex items-center gap-2">
          <span
            class="w-3 h-3 rounded-sm border border-surface-300 dark:border-surface-600 shrink-0"
            :style="{ backgroundColor: item.swatch ?? 'transparent' }"
            aria-hidden="true"
          />
          <span>{{ item.label }}</span>
        </a>
      </template>
    </Menu>
  </RiderGridFrame>
</template>

<script setup>
import AutoComplete from 'primevue/autocomplete'
import Button from 'primevue/button'
import Menu from 'primevue/menu'
import TieredMenu from 'primevue/tieredmenu'
import { computed, nextTick, ref, useId, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRiderGridRows } from '../../../composables/useRiderGridRows.js'
import { CELL_INPUT, PLACEHOLDER_STYLE, ROW_TOOL_VISIBILITY } from '../../../constants/riderGrid.js'
import { TECH_RIDER_COLOURS, techRiderColourLabel } from '../../../constants/techRiderColours.js'
import {
  patchColumnLabel,
  patchColumnPlaceholder
} from '../../../constants/techRiderPatchColumns.js'
import {
  MONITOR_TYPES,
  PATCH_STANDS,
  patchOptionsIn
} from '../../../constants/techRiderPatchOptions.js'
import {
  blankPatchRow,
  duplicateChannels,
  microphoneSuggestionGroups,
  nextChannel,
  queryMatcher,
  renumberedChannels,
  rowClashes,
  selectionAfterClick
} from '../../../utils/patchGrid.js'
import {
  clashingPastedRows,
  numberPastedRows,
  pastedPatchRows
} from '../../../utils/patchListPaste.js'
import { insertWithinLimit, parseDigits, rowsLeftOut } from '../../../utils/riderGridRows.js'
import { DEFAULT_RIDER_LANGUAGE } from '../../../utils/riderLanguage.js'
import RiderGridFrame from './RiderGridFrame.vue'
import RiderRowLink from './RiderRowLink.vue'

const props = defineProps({
  label: { type: String, required: true },
  /**
   * Mutated in place. The parent owns the grid so it can diff both directions against one
   * snapshot and save them in a single request; handing every row edit back up as an event
   * would be the same state with a courier in front of it.
   */
  rows: { type: Array, required: true },
  maxRows: { type: Number, required: true },
  /** `{ list: string[], rows: { [index]: string[] } }`, as returned by the server for 422s. */
  errors: { type: Object, default: () => ({ list: [], rows: {} }) },
  readOnly: { type: Boolean, default: false },
  /** `{ used: [{ name, usage_count }], catalogue: [name] }`, for the Micro cells. */
  microphoneSuggestions: { type: Object, default: () => ({ used: [], catalogue: [] }) },
  /** An input has a stand and 48V, an output a monitor type. */
  direction: { type: String, default: 'inputs' },
  /** The stage plot's elements by id, to show which one a row came from. */
  elementNames: { type: Object, default: () => ({}) },
  /** The element selected on the plot, whose rows are tinted. */
  highlightedElementIds: { type: Array, default: () => [] },
  /** A row's link selects its element, in the plot's dock. Elsewhere it is a mark. */
  selectableLinks: { type: Boolean, default: false },
  /** The rider's language, which the stands and monitor types offered are written in (#1498). */
  language: { type: String, default: DEFAULT_RIDER_LANGUAGE }
})

/**
 * Leaving a cell means the edit in it is done, so the parent saves without waiting. `row-hover`
 * names the element of the row under the pointer, or null, so the plot can point at it, and
 * `select-element` the one of a link pressed.
 */
const emit = defineEmits(['cell-left', 'row-hover', 'select-element'])

const { t } = useI18n()

const uid = useId()

/**
 * What tells the two directions apart. `fields` are the columns between the channel and the row
 * menu, in order; `listField` is the one offered from `options`, in the language of the rider.
 */
const DIRECTION_LAYOUTS = {
  inputs: {
    fields: ['name', 'microphone', 'stand', 'phantom_power', 'routing'],
    listField: 'stand',
    options: PATCH_STANDS,
    minWidth: 'min-w-[54rem]'
  },
  outputs: {
    fields: ['name', 'microphone', 'monitor_type', 'routing'],
    listField: 'monitor_type',
    options: MONITOR_TYPES,
    minWidth: 'min-w-[48rem]'
  }
}

const COLUMN_WIDTHS = { stand: 'w-40', monitor_type: 'w-40', phantom_power: 'w-14' }

const layout = computed(() => DIRECTION_LAYOUTS[props.direction])
const hasPhantomPower = computed(() => layout.value.fields.includes('phantom_power'))

/**
 * Mirrors the column lengths in App\Validator\BandSpace\TechRider\TechRiderPatchRows. Enforced
 * here as well as there so a paste that is too long stops at the field instead of coming back as
 * a rejected save of the whole grid. Pinned against the PHP constants by
 * tests/Unit/Validator/BandSpace/TechRider/TechRiderPatchLimitsTest.php.
 */
const FIELD_LIMITS = { name: 120, microphone: 120, routing: 180, stand: 60, monitor_type: 60 }

// PrimeVue paints its own input box and focus shadow, which would make this one cell look like a form.
const CELL_AUTOCOMPLETE =
  '!w-full !bg-transparent !shadow-none !rounded !px-2 !py-1.5 !border !border-transparent hover:!border-surface-300 dark:hover:!border-surface-600 focus:!border-primary-500 focus:!ring-2 focus:!ring-primary-500/30'
const CELL_INPUT_CLASH = '!border-red-500 text-red-700 dark:text-red-300'

// PrimeVue fills in its own {0} with the number of suggestions, so the braces go in as a value.
const PRIMEVUE_COUNT = { count: '{0}' }

const COLOUR_OPTIONS = [
  { value: null, hex: null },
  ...TECH_RIDER_COLOURS.map((colour) => ({ value: colour.value, hex: colour.hex }))
]

let keyCounter = 0

const selectionColourMenuRef = ref(null)
const microphoneQuery = ref('')
const listQuery = ref('')
const draggedKey = ref(null)
const dropTargetKey = ref(null)
const selectedKeys = ref(new Set())
const selectionAnchor = ref(null)
/** `{ rows, columns, afterKey, field }`: a block from a spreadsheet, and the cell it was pasted into. */
const pendingPaste = ref(null)
const pasteBarRef = ref(null)

const pasteLeftOut = computed(() =>
  pendingPaste.value
    ? rowsLeftOut(props.rows.length, pendingPaste.value.rows.length, props.maxRows)
    : 0
)

/** Only the rows the limit keeps are imported, so only they can clash. */
const pasteClashes = computed(() => {
  if (!pendingPaste.value) return 0
  const { rows } = pendingPaste.value

  return clashingPastedRows(rows.slice(0, rows.length - pasteLeftOut.value), props.rows)
})

/** « 12 lignes collées depuis un tableur · Colonnes reconnues : Canal · Nom · Micro · Routage ». */
const pasteSummary = computed(() => {
  if (!pendingPaste.value) return ''
  const { rows, columns } = pendingPaste.value

  return [
    t('band_space_tech_rider.patch_grid.paste_rows', rows.length),
    t('band_space_tech_rider.patch_grid.paste_columns', {
      columns: columns.map(patchColumnLabel).join(' · ')
    })
  ].join(' · ')
})

/**
 * Flagged as you type rather than only on a rejected save. A duplicate channel is the mistake
 * this grid invites, and finding out at save time means finding out after the trip.
 */
const duplicates = computed(() => duplicateChannels(props.rows))

const microphoneGroups = computed(() =>
  microphoneSuggestionGroups(microphoneQuery.value ?? '', props.microphoneSuggestions)
)

/** The stands or the monitors that contain what has been typed, all of them on an empty cell. */
const listOptions = computed(() =>
  patchOptionsIn(layout.value.options, props.language).filter(queryMatcher(listQuery.value))
)

const selectedRows = computed(() => props.rows.filter((row) => selectedKeys.value.has(row.key)))
const selectionLabel = computed(() =>
  t('band_space_tech_rider.patch_grid.selection_count', selectedRows.value.length)
)

// A deleted row cannot stay selected.
watch(
  () => props.rows.map((row) => row.key).join(),
  () => {
    const keys = new Set(props.rows.map((row) => row.key))
    selectedKeys.value = new Set([...selectedKeys.value].filter((key) => keys.has(key)))
  }
)

function clashes(row) {
  return rowClashes(row, duplicates.value)
}

function hexFor(value) {
  return COLOUR_OPTIONS.find((option) => option.value === value)?.hex ?? null
}

function labelFor(value) {
  return techRiderColourLabel(value)
}

function cellLabel(field, index, isStereo = false) {
  const params = { column: patchColumnLabel(field), line: index + 1 }
  return isStereo
    ? t('band_space_tech_rider.patch_grid.cell_stereo', params)
    : t('band_space_tech_rider.patch_grid.cell', params)
}

/** A picked suggestion arrives as its option, a typed one as text. */
function microphoneValue(value) {
  return typeof value === 'string' ? value : (value?.name ?? '')
}

// A client-side key, not the server id: a full replace regenerates every id, and a row that has
// never been saved has none at all, so v-for cannot be keyed on it.
function newKey() {
  return `row-${uid}-${keyCounter++}`
}

function newRow(values = {}) {
  return {
    key: newKey(),
    ...blankPatchRow(),
    channel: nextChannel(props.rows),
    ...values
  }
}

// The patch list's own row items, between « Dupliquer » and the moves.
function stereoAndColourItems(row) {
  return [
    {
      // Says what it will do, as the check mark alone is not read out.
      label: row.stereo
        ? t('band_space_tech_rider.patch_grid.to_mono')
        : t('band_space_tech_rider.patch_grid.to_stereo'),
      icon: 'pi pi-arrows-h',
      command: () => {
        row.stereo = !row.stereo
      }
    },
    {
      label: t('band_space_tech_rider.common.colour'),
      icon: 'pi pi-palette',
      items: COLOUR_OPTIONS.map((option) => ({
        label: labelFor(option.value),
        swatch: option.hex,
        checked: row.colour === option.value,
        command: () => {
          row.colour = option.value
        }
      }))
    }
  ]
}

const {
  tableBoxRef,
  cellHandlers,
  handleTableFocusOut,
  focusCell,
  promote,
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
} = useRiderGridRows({
  props,
  newRow,
  // A copy follows on from the last channel rather than taking its original's.
  renewedFields: ['channel'],
  deleteLabel: () => t('band_space_tech_rider.patch_grid.delete_entry'),
  ownMenuItems: stereoAndColourItems,
  onLeave: () => emit('cell-left')
})

/** Rewrites channels to follow on in the order shown. Local only, written on the next save. */
function renumberAll() {
  const channels = renumberedChannels(props.rows)
  props.rows.forEach((row, index) => {
    row.channel = channels[index]
  })
}

// Paste from a spreadsheet ------------------------------------------------------------------

/** A block from a spreadsheet waits for « Importer ». A single value pastes into its cell as usual. */
function handlePaste(event) {
  if (props.readOnly) return
  const pasted = pastedPatchRows(
    event.clipboardData?.getData('text/plain') ?? '',
    ['channel', ...layout.value.fields],
    FIELD_LIMITS
  )
  if (!pasted) return

  event.preventDefault()
  // `3:name` on a row, `blank:name` on the empty row, which has no key: the rows then go at the end.
  const [index, field] = event.target.closest('[data-cell]')?.dataset.cell.split(':') ?? []
  pendingPaste.value = { ...pasted, afterKey: props.rows[index]?.key ?? null, field }
  focusPasteBar()
}

/** « Importer » when it can import, else « Annuler »: the keyboard is needed in the bar next. */
async function focusPasteBar() {
  await nextTick()
  const buttons = pasteBarRef.value?.querySelectorAll('button:not(:disabled)') ?? []
  buttons[buttons.length - 1]?.focus()
}

/** Where the row the block was pasted into is now, -1 if it was the empty row or is gone. */
function pastedRowIndex(paste) {
  return props.rows.findIndex((row) => row.key === paste.afterKey)
}

/** Back to the cell the block was pasted into. */
function cancelPaste() {
  const paste = pendingPaste.value
  pendingPaste.value = null
  if (!paste) return
  const index = pastedRowIndex(paste)
  focusCell(index === -1 ? 'blank' : index, paste.field)
}

/** After the row the block was pasted into, or at the end. The autosave writes them as any edit. */
function importPaste() {
  const paste = pendingPaste.value
  pendingPaste.value = null
  if (!paste || props.readOnly) return

  const anchor = pastedRowIndex(paste)
  const at = anchor === -1 ? props.rows.length : anchor + 1
  insertWithinLimit(props.rows, numberPastedRows(paste.rows, props.rows), props.maxRows, newKey, at)
  focusCell(at, 'name')
}

// Selection ---------------------------------------------------------------------------------

function handleSelectClick(event, key) {
  const { selected, anchorKey } = selectionAfterClick(
    props.rows.map((row) => row.key),
    selectedKeys.value,
    selectionAnchor.value,
    key,
    event.shiftKey
  )
  selectedKeys.value = selected
  selectionAnchor.value = anchorKey
}

function clearSelection() {
  selectedKeys.value = new Set()
  selectionAnchor.value = null
}

const selectionColourItems = computed(() =>
  COLOUR_OPTIONS.map((option) => ({
    label: labelFor(option.value),
    swatch: option.hex,
    command: () => {
      for (const row of selectedRows.value) row.colour = option.value
    }
  }))
)

/** The selected rows follow on from the first of them, the others keep their channels. */
function renumberSelection() {
  const rows = selectedRows.value
  const channels = renumberedChannels(rows, rows[0]?.channel ?? 1)
  rows.forEach((row, index) => {
    row.channel = channels[index]
  })
}

function removeSelection() {
  for (let index = props.rows.length - 1; index >= 0; index--) {
    if (selectedKeys.value.has(props.rows[index].key)) props.rows.splice(index, 1)
  }
  clearSelection()
}

// Drag and drop -----------------------------------------------------------------------------

function handleDragStart(event, key) {
  if (props.readOnly) return
  draggedKey.value = key
  // Firefox starts no drag without data, and the whole row is what is being moved.
  event.dataTransfer.setData('text/plain', key)
  event.dataTransfer.effectAllowed = 'move'
  const row = event.target.closest('tr')
  if (row) event.dataTransfer.setDragImage(row, 16, 16)
}

// Only a row being dragged is taken over: text dropped into a cell from elsewhere still lands.
function handleDragOver(event, key) {
  if (!draggedKey.value) return
  event.preventDefault()
  if (draggedKey.value !== key) dropTargetKey.value = key
}

function handleDragLeave(key) {
  if (dropTargetKey.value === key) dropTargetKey.value = null
}

// dragend always fires on the source, so a drop outside the list cannot leave a row stuck.
function handleDragEnd() {
  draggedKey.value = null
  dropTargetKey.value = null
}

function handleDrop(event, targetKey) {
  const sourceKey = draggedKey.value
  if (!sourceKey) return
  event.preventDefault()
  dropTargetKey.value = null
  draggedKey.value = null
  if (!sourceKey || sourceKey === targetKey) return

  const fromIndex = props.rows.findIndex((row) => row.key === sourceKey)
  const toIndex = props.rows.findIndex((row) => row.key === targetKey)
  if (fromIndex === -1 || toIndex === -1) return

  move(fromIndex, toIndex)
}
</script>
