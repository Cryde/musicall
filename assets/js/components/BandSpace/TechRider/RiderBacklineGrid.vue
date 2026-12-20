<template>
  <RiderGridFrame
    :label="label"
    :count="rows.length"
    :max-rows="maxRows"
    :read-only="readOnly"
    :list-errors="errors.list ?? []"
  >
    <!-- Typed into like the patch list. Relative, so the sr-only labels inside are clipped with it. -->
    <div ref="tableBoxRef" class="relative overflow-x-auto" @focusout="handleTableFocusOut">
      <table class="w-full table-fixed border-collapse text-sm min-w-[40rem]">
        <caption class="sr-only">{{ label }}</caption>
        <colgroup>
          <col class="w-20" />
          <col />
          <col class="w-44" />
          <col />
          <col class="w-11" />
        </colgroup>
        <thead>
          <tr class="text-xs font-medium text-left text-surface-600 dark:text-surface-300">
            <th v-for="column in BACKLINE_COLUMNS" :key="column.field" scope="col" class="px-2 py-1.5">
              {{ backlineColumnLabel(column.field) }}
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
                isHighlighted(row) ? 'bg-primary-50 dark:bg-primary-950/30' : '',
                rowHasError(index) ? 'bg-red-50 dark:bg-red-950/30' : ''
              ]"
              @mouseenter="emit('row-hover', row.element_id ?? null)"
              @mouseleave="emit('row-hover', null)"
              @focusin="emit('row-hover', row.element_id ?? null)"
              @focusout="emit('row-hover', null)"
            >
              <td :data-cell="`${index}:quantity`" v-bind="cellHandlers(index, 'quantity')">
                <input
                  :value="row.quantity ?? ''"
                  inputmode="numeric"
                  :maxlength="QUANTITY_DIGITS"
                  :readonly="readOnly"
                  :class="[CELL_INPUT, 'tabular-nums']"
                  :aria-label="cellLabel('quantity', index)"
                  @input="(event) => (row.quantity = parseDigits(event.target.value))"
                />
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
              <!-- Native, as up to 64 of them sit in one grid. No cell handlers: its keys pick an option. -->
              <td>
                <select
                  v-model="row.provided_by"
                  :disabled="readOnly"
                  :class="[CELL_INPUT, 'cursor-pointer dark:[color-scheme:dark]']"
                  :aria-label="cellLabel('provided_by', index)"
                >
                  <option v-for="provider in BACKLINE_PROVIDERS" :key="provider.value" :value="provider.value">
                    {{ backlineProviderLabel(provider.value) }}
                  </option>
                </select>
              </td>
              <td :data-cell="`${index}:note`" v-bind="cellHandlers(index, 'note')">
                <input
                  v-model="row.note"
                  :readonly="readOnly"
                  :maxlength="FIELD_LIMITS.note"
                  :class="CELL_INPUT"
                  :aria-label="cellLabel('note', index)"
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
              <td :colspan="BACKLINE_COLUMNS.length + 1" class="px-2 pb-2 text-xs text-red-700 dark:text-red-300" role="alert">
                {{ rowErrorText(index) }}
              </td>
            </tr>
          </template>

          <!-- Always there to type into: typing makes it the next line and a new empty row takes its place. -->
          <tr v-if="!readOnly && !isFull" class="border-t border-surface-200 dark:border-surface-700">
            <td :data-cell="'blank:quantity'" v-bind="cellHandlers('blank', 'quantity')">
              <input
                inputmode="numeric"
                :maxlength="QUANTITY_DIGITS"
                :placeholder="String(MIN_QUANTITY)"
                :class="[CELL_INPUT, PLACEHOLDER_STYLE, 'tabular-nums']"
                :aria-label="t('band_space_tech_rider.backline_grid.new_row_cell', { column: backlineColumnLabel('quantity') })"
                @input="(event) => promote(event, 'quantity', parseDigits(event.target.value))"
                @compositionend="(event) => promote(event, 'quantity', parseDigits(event.target.value))"
              />
            </td>
            <td :data-cell="'blank:name'" v-bind="cellHandlers('blank', 'name')">
              <input
                :maxlength="FIELD_LIMITS.name"
                :placeholder="t('band_space_tech_rider.backline_grid.new_row_placeholder')"
                :class="[CELL_INPUT, PLACEHOLDER_STYLE]"
                :aria-label="t('band_space_tech_rider.backline_grid.new_row_cell', { column: backlineColumnLabel('name') })"
                @input="(event) => promote(event, 'name', event.target.value)"
                @compositionend="(event) => promote(event, 'name', event.target.value)"
              />
            </td>
            <td />
            <td :data-cell="'blank:note'" v-bind="cellHandlers('blank', 'note')">
              <input
                :maxlength="FIELD_LIMITS.note"
                :placeholder="t('band_space_tech_rider.backline_grid.note_placeholder')"
                :class="[CELL_INPUT, PLACEHOLDER_STYLE]"
                :aria-label="t('band_space_tech_rider.backline_grid.new_row_cell', { column: backlineColumnLabel('note') })"
                @input="(event) => promote(event, 'note', event.target.value)"
                @compositionend="(event) => promote(event, 'note', event.target.value)"
              />
            </td>
            <td />
          </tr>
        </tbody>
      </table>
    </div>

    <Menu ref="rowMenuRef" :model="rowMenuItems" popup>
      <template #item="{ item, props: itemProps }">
        <a v-bind="itemProps.action" :class="['flex items-center gap-2', item.danger ? 'text-red-700 dark:text-red-300' : '']">
          <i v-if="item.icon" :class="item.icon" aria-hidden="true" />
          <span>{{ item.label }}</span>
        </a>
      </template>
    </Menu>
  </RiderGridFrame>
</template>

<script setup>
import Button from 'primevue/button'
import Menu from 'primevue/menu'
import { useId } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRiderGridRows } from '../../../composables/useRiderGridRows.js'
import { CELL_INPUT, PLACEHOLDER_STYLE, ROW_TOOL_VISIBILITY } from '../../../constants/riderGrid.js'
import {
  BACKLINE_COLUMNS,
  BACKLINE_PROVIDERS,
  backlineColumnLabel,
  backlineProviderLabel
} from '../../../constants/techRiderBacklineColumns.js'
import { blankBacklineRow, MAX_QUANTITY, MIN_QUANTITY } from '../../../utils/backlineGrid.js'
import { parseDigits } from '../../../utils/riderGridRows.js'
import RiderGridFrame from './RiderGridFrame.vue'
import RiderRowLink from './RiderRowLink.vue'

const props = defineProps({
  label: { type: String, required: true },
  /** Mutated in place, as the patch list's rows are: the editor owns them and saves them. */
  rows: { type: Array, required: true },
  maxRows: { type: Number, required: true },
  /** `{ list: string[], rows: { [index]: string[] } }`. */
  errors: { type: Object, default: () => ({ list: [], rows: {} }) },
  readOnly: { type: Boolean, default: false },
  /** The stage plot's elements by id, to show which one a row came from. */
  elementNames: { type: Object, default: () => ({}) },
  /** The element selected on the plot, whose rows are tinted. */
  highlightedElementIds: { type: Array, default: () => [] },
  /** A row's link selects its element, in the plot's dock. Elsewhere it is a mark. */
  selectableLinks: { type: Boolean, default: false }
})

const emit = defineEmits(['cell-left', 'row-hover', 'select-element'])

const { t } = useI18n()
const uid = useId()

/**
 * Mirrors the lengths in App\Validator\BandSpace\TechRider\TechRiderBacklineRows, so a long paste
 * stops at the field. Pinned by tests/Unit/Validator/BandSpace/TechRider/TechRiderBacklineLimitsTest.php.
 */
const FIELD_LIMITS = { name: 120, note: 180 }

const QUANTITY_DIGITS = String(MAX_QUANTITY).length

let keyCounter = 0

function newRow(values = {}) {
  return { key: `row-${uid}-${keyCounter++}`, ...blankBacklineRow(), ...values }
}

const {
  tableBoxRef,
  cellHandlers,
  handleTableFocusOut,
  promote,
  isFull,
  linkedName,
  isHighlighted,
  rowHasError,
  rowErrorText,
  rowActionsLabel,
  rowMenuRef,
  openRowMenu,
  rowMenuItems
} = useRiderGridRows({
  props,
  newRow,
  deleteLabel: () => t('band_space_tech_rider.backline_grid.delete_row'),
  onLeave: () => emit('cell-left')
})

function cellLabel(field, index) {
  return t('band_space_tech_rider.patch_grid.cell', {
    column: backlineColumnLabel(field),
    line: index + 1
  })
}
</script>
