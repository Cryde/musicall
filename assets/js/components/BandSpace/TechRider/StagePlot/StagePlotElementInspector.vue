<template>
  <section class="flex flex-col gap-2 min-w-0" :aria-label="t('band_space_tech_rider.inspector.label')">
    <h4 class="font-semibold text-sm">{{ t('band_space_tech_rider.inspector.title') }}</h4>

    <template v-if="!element">
      <p class="text-xs text-surface-600 dark:text-surface-300">
        {{ t('band_space_tech_rider.inspector.empty') }}
      </p>

      <!-- The stage's own size while nothing is selected: it is what every element is drawn
           against, at real scale. -->
      <fieldset class="flex flex-col gap-2 min-w-0">
        <legend class="text-xs font-semibold mb-1">{{ t('band_space_tech_rider.stage_size.title') }}</legend>
        <div class="grid grid-cols-2 gap-2">
          <div class="min-w-0">
            <label :for="`${uid}-stage-width`" class="block text-xs font-medium mb-1">{{
              t('band_space_tech_rider.stage_size.width')
            }}</label>
            <InputNumber
              v-bind="metreField"
              :input-id="`${uid}-stage-width`"
              :model-value="stageWidth"
              :min="MIN_STAGE_WIDTH"
              :max="MAX_STAGE_WIDTH"
              @update:model-value="updateStageWidth"
            />
          </div>
          <div class="min-w-0">
            <label :for="`${uid}-stage-depth`" class="block text-xs font-medium mb-1">{{
              t('band_space_tech_rider.stage_size.depth')
            }}</label>
            <InputNumber
              v-bind="metreField"
              :input-id="`${uid}-stage-depth`"
              :model-value="stageDepth"
              :min="SIZE_STEP"
              :max="MAX_STAGE_WIDTH / MIN_ASPECT_RATIO"
              @update:model-value="(value) => updateStage(stageWidth, value)"
            />
          </div>
        </div>
        <div class="flex flex-wrap gap-1" role="group" :aria-label="t('band_space_tech_rider.stage_size.presets')">
          <Button
            v-for="preset in STAGE_PRESETS"
            :key="preset.labelKey"
            :label="t(preset.labelKey)"
            size="small"
            :severity="isCurrentPreset(preset) ? 'primary' : 'secondary'"
            :outlined="!isCurrentPreset(preset)"
            text
            :disabled="readOnly"
            :aria-pressed="isCurrentPreset(preset)"
            @click="updateStage(preset.width, preset.depth)"
          />
        </div>
      </fieldset>
    </template>

    <template v-else>
      <p class="text-xs text-surface-600 dark:text-surface-300">
        {{ iconLabel }} {{ separator() }} {{ describePosition(element.x, element.y) }}
      </p>

      <StagePlotPlacementFields
        :gaps="gaps"
        :rotation="element.rotation ?? 0"
        :locked="locked"
        :rotation-aria="t('band_space_tech_rider.inspector.rotation_aria', { icon: iconLabel })"
        :read-only="readOnly"
        @move-to-gap="({ edge, gap }) => update(positionAtGap(edge, gap, element, icon, stage))"
        @lock="(value) => update({ locked: value })"
        @turn-to="(rotation) => update({ rotation })"
      />

      <div>
        <label :for="`${uid}-label`" class="block text-xs font-medium mb-1">{{
          t('band_space_tech_rider.inspector.label_field')
        }}</label>
        <InputText
          :id="`${uid}-label`"
          :model-value="element.label ?? ''"
          :disabled="readOnly"
          :maxlength="MAX_LABEL_LENGTH"
          class="w-full"
          size="small"
          @update:model-value="(value) => update({ label: value })"
        />
      </div>

      <!-- A colour code on the plan, not the object's own colour: that is « Finition » (#1537). -->
      <div>
        <label :for="`${uid}-colour`" class="block text-xs font-medium mb-1">{{
          t('band_space_tech_rider.inspector.plan_colour')
        }}</label>
        <Select
          :id="`${uid}-colour`"
          :model-value="element.colour ?? null"
          :options="colourOptions"
          option-label="label"
          option-value="value"
          :disabled="readOnly"
          :aria-describedby="`${uid}-colour-hint`"
          class="w-full"
          size="small"
          @update:model-value="(value) => update({ colour: value })"
        >
          <!-- The swatch never travels alone: the name is what carries the meaning if the colour
               cannot be seen, and the element's label is what carries it on the stage itself. -->
          <template #value="{ value }">
            <span class="flex items-center gap-2">
              <span
                class="w-3 h-3 rounded-sm border border-surface-300 dark:border-surface-600 shrink-0"
                :style="{ backgroundColor: techRiderColourHex(value) ?? 'transparent' }"
                aria-hidden="true"
              />
              <span class="truncate">{{ labelFor(value) }}</span>
            </span>
          </template>
          <template #option="{ option }">
            <span class="flex items-center gap-2">
              <span
                class="w-3 h-3 rounded-sm border border-surface-300 dark:border-surface-600 shrink-0"
                :style="{ backgroundColor: option.hex ?? 'transparent' }"
                aria-hidden="true"
              />
              <span>{{ option.label }}</span>
            </span>
          </template>
        </Select>
        <p :id="`${uid}-colour-hint`" class="mt-1 text-xs text-surface-600 dark:text-surface-300">
          {{ t('band_space_tech_rider.inspector.plan_colour_hint') }}
        </p>
      </div>

      <!-- The versions an entry comes in (#1528): a kick's pedal and its rack toms. -->
      <div v-if="variantChoices.length > 0" class="grid grid-cols-2 gap-2">
        <div v-for="choice in variantChoices" :key="choice.name" class="min-w-0">
          <label :for="`${uid}-variant-${choice.name}`" class="block text-xs font-medium mb-1">{{
            choice.label
          }}</label>
          <Select
            :id="`${uid}-variant-${choice.name}`"
            :model-value="chosen[choice.name]"
            :options="choice.options"
            option-label="label"
            option-value="value"
            :disabled="readOnly"
            class="w-full"
            size="small"
            @update:model-value="(value) => choose(choice.name, value)"
          />
        </div>
      </div>

      <!-- Its version's properties (#1537): a drum's sizes, a cymbal's type, a finish. -->
      <StagePlotPropertyFields
        v-if="icon?.properties?.length > 0"
        :model="icon"
        :stored="element.props ?? null"
        :read-only="readOnly"
        @update="(value) => update({ props: value })"
      />

      <!-- Only the sides a resizable element names are sized by the plot: everything else is its
           model's real size, a backdrop's depth included. -->
      <div v-if="sizeFields.length > 0" class="grid grid-cols-2 gap-2">
        <div v-for="{ axis, labelKey, range } in sizeFields" :key="axis" class="min-w-0">
          <label :for="`${uid}-element-${axis}`" class="block text-xs font-medium mb-1">{{ t(labelKey) }}</label>
          <InputNumber
            v-bind="metreField"
            :input-id="`${uid}-element-${axis}`"
            :model-value="elementSize[axis]"
            :min="range.min"
            :max="range.max"
            :disabled="frozen"
            @update:model-value="(value) => value !== null && update({ [axis]: sizeWithin(value, range) })"
          />
        </div>
      </div>

      <div v-if="!readOnly" class="flex gap-1 pt-1">
        <Button
          :label="t('band_space_tech_rider.common.duplicate')"
          icon="pi pi-copy"
          severity="secondary"
          outlined
          size="small"
          :aria-label="t('band_space_tech_rider.inspector.duplicate_aria', { icon: iconLabel })"
          @click="emit('duplicate', element.id)"
        />
        <Button
          :label="t('band_space_tech_rider.common.remove')"
          icon="pi pi-trash"
          severity="danger"
          outlined
          size="small"
          :aria-label="t('band_space_tech_rider.inspector.remove_aria', { icon: iconLabel })"
          @click="emit('delete', element.id)"
        />
      </div>
    </template>
  </section>
</template>

<script setup>
import Button from 'primevue/button'
import InputNumber from 'primevue/inputnumber'
import InputText from 'primevue/inputtext'
import Select from 'primevue/select'
import { computed, useId } from 'vue'
import { useI18n } from 'vue-i18n'
import {
  describePosition,
  MAX_LABEL_LENGTH,
  MAX_STAGE_WIDTH,
  MIN_ASPECT_RATIO,
  MIN_STAGE_WIDTH,
  SIZE_STEP,
  STAGE_PRESETS
} from '../../../../constants/stagePlot.js'
import {
  TECH_RIDER_COLOURS,
  techRiderColourHex,
  techRiderColourLabel
} from '../../../../constants/techRiderColours.js'
import { intlLocale, separator } from '../../../../i18n/formatLocale.js'
import { ICON_VARIANTS } from '../../../../stagePlot/catalogue.js'
import { choicesIn, variantFrom } from '../../../../stagePlot/variants.js'
import { isLocked } from '../../../../utils/stagePlotDrag.js'
import { edgeGaps, positionAtGap } from '../../../../utils/stagePlotMeasurements.js'
import {
  sizeWithin,
  stageDepthOf,
  stageSizeFrom,
  stageWidthOf,
  storedSize,
  withStageWidth
} from '../../../../utils/stagePlotScale.js'
import StagePlotPlacementFields from './StagePlotPlacementFields.vue'
import StagePlotPropertyFields from './StagePlotPropertyFields.vue'

const SIZE_FIELDS = [
  { axis: 'width', labelKey: 'band_space_tech_rider.stage_size.width' },
  { axis: 'depth', labelKey: 'band_space_tech_rider.stage_size.depth' }
]

const props = defineProps({
  element: { type: Object, default: null },
  /** The selected element's catalogue entry, its variant's over it. */
  icon: { type: Object, default: null },
  /** `{ width, aspect_ratio }`, sized here while no element is selected. */
  stage: { type: Object, required: true },
  readOnly: { type: Boolean, default: false }
})

const emit = defineEmits(['update', 'update-stage', 'duplicate', 'delete'])

const { t } = useI18n()

const uid = useId()

/** Enter or a double click on an element brings the user here, so the editor asks for it by name. */
function focusLabel() {
  document.getElementById(`${uid}-label`)?.focus()
}

defineExpose({ focusLabel })

/** What every field in metres shares: the size step, shown in the reader's own decimals. */
const metreField = computed(() => ({
  step: SIZE_STEP,
  minFractionDigits: 0,
  maxFractionDigits: 1,
  locale: intlLocale(),
  disabled: props.readOnly,
  size: 'small',
  fluid: true
}))

/** « Verrouiller »: nothing moves, turns or resizes it, these fields included. */
const locked = computed(() => isLocked(props.element))
const frozen = computed(() => props.readOnly || locked.value)

const stageWidth = computed(() => stageWidthOf(props.stage))

/** Follows a move, a turn and a resize as they happen. */
const gaps = computed(() => edgeGaps(props.element, props.icon, props.stage))

const sizeFields = computed(() =>
  SIZE_FIELDS.filter(({ axis }) => props.icon?.size_ranges?.[axis]).map((field) => ({
    ...field,
    range: props.icon.size_ranges[field.axis]
  }))
)

/** An element not sized yet shows the size it is drawn at. */
const elementSize = computed(() => storedSize(props.element ?? {}, props.icon, stageWidth.value))
/** Shown to the step the field offers; the document keeps the exact ratio. */
const stageDepth = computed(() => Math.round(stageDepthOf(props.stage) * 10) / 10)

function updateStage(width, depth) {
  if (width === null || depth === null) return

  emit('update-stage', stageSizeFrom(width, depth))
}

function updateStageWidth(width) {
  if (width === null) return

  emit('update-stage', withStageWidth(props.stage, width))
}

function isCurrentPreset(preset) {
  const size = stageSizeFrom(preset.width, preset.depth)

  return size.width === stageWidth.value && size.aspect_ratio === props.stage.aspect_ratio
}

const colourOptions = computed(() => [
  { value: null, label: labelFor(null), hex: null },
  ...TECH_RIDER_COLOURS.map((colour) => ({
    value: colour.value,
    label: labelFor(colour.value),
    hex: colour.hex
  }))
])

const iconLabel = computed(() => props.icon?.label ?? props.element?.icon ?? '')

const choices = computed(() => ICON_VARIANTS[props.element?.icon] ?? [])

const variantChoices = computed(() =>
  choices.value.map((choice) => ({
    name: choice.name,
    label: t(choice.labelKey),
    options: choice.options.map((option) => ({ value: option.value, label: t(option.labelKey) }))
  }))
)

const chosen = computed(() => choicesIn(choices.value, props.element?.variant ?? null))

/** The default of every choice is no variant at all, as the element was placed. */
function choose(name, value) {
  update({ variant: variantFrom(choices.value, { ...chosen.value, [name]: value }) })
}

/** « Aucune » for no colour, as for one the palette does not know. */
function labelFor(value) {
  return techRiderColourLabel(value)
}

function update(patch) {
  emit('update', { id: props.element.id, ...patch })
}
</script>
