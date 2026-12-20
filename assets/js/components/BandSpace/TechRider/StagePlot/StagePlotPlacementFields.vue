<template>
  <!-- The gaps the Plan's dimension lines show, from the left edge and from the front edge to the
       element's turned footprint, or to the box around a group. A typed value is kept as typed, off
       the grid. -->
  <div class="grid grid-cols-2 gap-2">
    <div v-for="{ edge, labelKey } in POSITION_FIELDS" :key="edge" class="min-w-0">
      <label :for="`${uid}-position-${edge}`" class="block text-xs font-medium mb-1">{{
        t(labelKey)
      }}</label>
      <InputNumber
        v-bind="positionField"
        :input-id="`${uid}-position-${edge}`"
        :model-value="gaps[edge]"
        @update:model-value="(value) => value !== null && moveToGap(edge, value)"
      />
    </div>
  </div>

  <!-- A real label, as for every switch of the rider: the text is on screen anyway. -->
  <div class="flex items-center gap-2">
    <ToggleSwitch
      :model-value="locked"
      :disabled="readOnly"
      :input-id="`${uid}-locked`"
      @update:model-value="(value) => emit('lock', value)"
    />
    <label :for="`${uid}-locked`" class="text-xs font-medium">
      {{ t('band_space_tech_rider.inspector.locked') }}
    </label>
  </div>

  <div>
    <label :for="`${uid}-rotation`" class="block text-xs font-medium mb-1">
      {{ t('band_space_tech_rider.inspector.rotation', { degrees: rotation }) }}
    </label>
    <!-- Whole degrees, so the slider can represent every angle the server accepts. A coarser
         step would quietly rewrite an angle placed freely on the canvas the moment anyone
         touched this control. -->
    <Slider
      :id="`${uid}-rotation`"
      :model-value="rotation"
      :min="MIN_ROTATION"
      :max="MAX_ROTATION"
      :step="FINE_ROTATION_STEP"
      :disabled="frozen"
      class="w-full"
      :aria-label="rotationAria"
      @update:model-value="(value) => emit('turn-to', value)"
    />
    <!-- The quarter turns kept as shortcuts beside the slider. They are one click where the
         slider is an aim, and they are the keyboard path: arrows on a 360 stop slider would
         need ninety presses to turn a corner. -->
    <div class="flex gap-1 mt-1" role="group" :aria-label="t('band_space_tech_rider.inspector.quarter_turns')">
      <Button
        v-for="quarter in ROTATIONS"
        :key="quarter"
        :label="t('band_space_tech_rider.inspector.quarter_turn', { degrees: quarter })"
        size="small"
        :severity="rotation === quarter ? 'primary' : 'secondary'"
        :outlined="rotation !== quarter"
        text
        :disabled="frozen"
        :aria-pressed="rotation === quarter"
        @click="emit('turn-to', quarter)"
      />
    </div>
  </div>
</template>

<script setup>
import Button from 'primevue/button'
import InputNumber from 'primevue/inputnumber'
import Slider from 'primevue/slider'
import ToggleSwitch from 'primevue/toggleswitch'
import { computed, useId } from 'vue'
import { useI18n } from 'vue-i18n'
import {
  FINE_ROTATION_STEP,
  MAX_ROTATION,
  METRE_FRACTION_DIGITS,
  MIN_ROTATION,
  ROTATIONS
} from '../../../../constants/stagePlot.js'
import { intlLocale } from '../../../../i18n/formatLocale.js'
import { isNewGap } from '../../../../utils/stagePlotMeasurements.js'

/**
 * Where an element or a group stands in « Propriétés » (#1536): its position, « Verrouiller » and its
 * turn, the first element's angle for a group, the others turning with it.
 */

const POSITION_FIELDS = [
  { edge: 'left', labelKey: 'band_space_tech_rider.inspector.from_left_edge' },
  { edge: 'front', labelKey: 'band_space_tech_rider.inspector.from_front_edge' }
]

/** What the up and down keys add to a position field: a centimetre, as it is shown. */
const POSITION_STEP = 10 ** -METRE_FRACTION_DIGITS

const props = defineProps({
  /** `{ left, front }` in metres, as edgeGaps() and boxGaps() read them. */
  gaps: { type: Object, required: true },
  rotation: { type: Number, default: 0 },
  locked: { type: Boolean, default: false },
  rotationAria: { type: String, required: true },
  readOnly: { type: Boolean, default: false }
})

/** `move-to-gap` with `{ edge, gap }`, `lock` with the switch's value, `turn-to` with an angle. */
const emit = defineEmits(['move-to-gap', 'lock', 'turn-to'])

const { t } = useI18n()

const uid = useId()

/** Nothing moves or turns what is locked, these fields included. */
const frozen = computed(() => props.readOnly || props.locked)

/** Two decimals, as the dimension lines read. */
const positionField = computed(() => ({
  step: POSITION_STEP,
  minFractionDigits: METRE_FRACTION_DIGITS,
  maxFractionDigits: METRE_FRACTION_DIGITS,
  locale: intlLocale(),
  disabled: frozen.value,
  size: 'small',
  fluid: true
}))

/** Leaving a field sends back the gap as shown, which must not nudge anything off the grid. */
function moveToGap(edge, gap) {
  if (isNewGap(gap, props.gaps[edge])) emit('move-to-gap', { edge, gap })
}
</script>
