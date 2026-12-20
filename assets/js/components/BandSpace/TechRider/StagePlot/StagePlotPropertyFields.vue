<template>
  <div class="flex flex-col gap-2 min-w-0">
    <template v-for="row in rows" :key="row.key">
      <!-- A drum's sizes side by side, diameter × depth, under its name; a riser's height alone. -->
      <fieldset v-if="row.kind === 'size'" class="min-w-0">
        <legend class="block text-xs font-medium mb-1">{{ row.label }}</legend>
        <div class="flex items-center gap-1">
          <template v-for="(field, index) in row.fields" :key="field.property.name">
            <span v-if="index > 0" class="text-xs text-surface-600 dark:text-surface-300" aria-hidden="true">×</span>
            <div class="min-w-0 flex-1">
              <InputNumber
                v-bind="sizeField"
                :suffix="unitSuffix(field.property.unit)"
                :model-value="values[field.property.name]"
                :aria-label="field.label"
                :min="field.property.min"
                :max="field.property.max"
                :step="field.property.step"
                @update:model-value="(value) => setSize(field.property, value)"
              />
            </div>
          </template>
        </div>
      </fieldset>

      <div v-else class="min-w-0">
        <label :for="`${uid}-${row.key}`" class="block text-xs font-medium mb-1">{{ row.label }}</label>
        <Select
          :id="`${uid}-${row.key}`"
          :model-value="values[row.property.name]"
          :options="row.options"
          option-label="label"
          option-value="value"
          :disabled="readOnly"
          class="w-full"
          size="small"
          @update:model-value="(value) => set(row.property.name, value)"
        >
          <!-- Shown by hand: PrimeVue reads a null value as empty, and null is « D'origine ». -->
          <template #value="{ value }">{{ optionLabel(row, value) }}</template>
        </Select>
      </div>
    </template>
  </div>
</template>

<script setup>
import InputNumber from 'primevue/inputnumber'
import Select from 'primevue/select'
import { computed, useId } from 'vue'
import { useI18n } from 'vue-i18n'
import { intlLocale } from '../../../../i18n/formatLocale.js'
import {
  choiceOptions,
  propertyLabels,
  propertyRows,
  propertyValues,
  rowLabel,
  withProperty
} from '../../../../stagePlot/properties.js'
import { steppedSize, unitSuffix } from '../../../../utils/stagePlotScale.js'

const props = defineProps({
  /** The catalogue entry the element is drawn from: its `slug`, `label` and `properties` (#1537). */
  model: { type: Object, required: true },
  /** What it stores in `props`: only what differs from a default. */
  stored: { type: Object, default: null },
  readOnly: { type: Boolean, default: false }
})

/** `update` with the element's new `props`, a value back to its default left out. */
const emit = defineEmits(['update'])

const { t } = useI18n()

const uid = useId()

/** A size on the property's own step, in the reader's own decimals, followed by its unit. */
const sizeField = computed(() => ({
  minFractionDigits: 0,
  maxFractionDigits: 1,
  locale: intlLocale(),
  disabled: props.readOnly,
  size: 'small',
  fluid: true
}))

const values = computed(() => propertyValues(props.model.properties, props.stored))

const rows = computed(() => {
  const labels = propertyLabels(t, props.model)

  return propertyRows(props.model.properties).map((row) => ({
    ...row,
    label: rowLabel(row, labels),
    ...(row.kind === 'size'
      ? {
          key: row.part ?? 'own',
          fields: row.properties.map((property) => ({ property, label: labels.measure(property) }))
        }
      : { key: row.property.name, options: choiceOptions(row.property, labels) })
  }))
})

function set(name, value) {
  emit('update', withProperty(props.model.properties, props.stored, name, value))
}

/** A size typed in, on its step and within its range. */
function setSize(property, value) {
  if (value !== null)
    set(property.name, steppedSize(value, property.min, property.max, property.step))
}

function optionLabel(row, value) {
  return row.options.find((option) => option.value === (value ?? null))?.label ?? ''
}
</script>
