<template>
  <section class="flex flex-col gap-2 min-w-0" :aria-label="t('band_space_tech_rider.group.label')">
    <h4 class="font-semibold text-sm">{{ t('band_space_tech_rider.group.title') }}</h4>

    <div>
      <label :for="`${uid}-label`" class="block text-xs font-medium mb-1">{{
        t('band_space_tech_rider.group.label_field')
      }}</label>
      <InputText
        :id="`${uid}-label`"
        :model-value="group.label ?? ''"
        :disabled="readOnly"
        :maxlength="MAX_LABEL_LENGTH"
        :aria-describedby="`${uid}-label-hint`"
        class="w-full"
        size="small"
        @update:model-value="(value) => emit('update-label', value)"
      />
      <p :id="`${uid}-label-hint`" class="mt-1 text-xs text-surface-600 dark:text-surface-300">
        {{ t('band_space_tech_rider.group.label_hint') }}
      </p>
    </div>

    <StagePlotPlacementFields
      :gaps="gaps"
      :rotation="members[0]?.rotation ?? 0"
      :locked="locked"
      :rotation-aria="t('band_space_tech_rider.group.rotation_aria')"
      :read-only="readOnly"
      @move-to-gap="(gap) => emit('move-to-gap', gap)"
      @lock="(value) => emit('lock', value)"
      @turn-to="(rotation) => emit('turn-to', rotation)"
    />

    <div v-if="!readOnly" class="flex flex-wrap gap-1 pt-1">
      <Button
        :label="t('band_space_tech_rider.common.duplicate')"
        icon="pi pi-copy"
        severity="secondary"
        outlined
        size="small"
        :aria-label="t('band_space_tech_rider.group.duplicate_aria')"
        @click="emit('duplicate')"
      />
      <Button
        :label="t('band_space_tech_rider.group.ungroup')"
        icon="pi pi-objects-column"
        severity="secondary"
        outlined
        size="small"
        @click="emit('ungroup')"
      />
      <Button
        :label="t('band_space_tech_rider.common.remove')"
        icon="pi pi-trash"
        severity="danger"
        outlined
        size="small"
        :aria-label="t('band_space_tech_rider.group.remove_aria')"
        @click="emit('delete')"
      />
    </div>

    <h5 class="font-semibold text-xs pt-1">{{ t('band_space_tech_rider.group.members') }}</h5>
    <ul class="flex flex-col gap-1">
      <li
        v-for="member in memberRows"
        :key="member.id"
        class="flex items-start gap-1 min-w-0 rounded border border-surface-200 dark:border-surface-700 p-1.5"
      >
        <div class="min-w-0 flex-1 text-xs">
          <p class="font-medium truncate">{{ member.name }}</p>
          <p v-if="member.label" class="truncate">{{ member.label }}</p>
          <p v-if="member.summary" class="truncate text-surface-600 dark:text-surface-300">{{ member.summary }}</p>
        </div>
        <Button
          v-tooltip.top="t('band_space_tech_rider.group.select_member')"
          icon="pi pi-arrow-up-right"
          text
          rounded
          size="small"
          severity="secondary"
          :aria-label="t('band_space_tech_rider.group.select_member_aria', { name: member.ariaName })"
          @click="emit('select-member', member.id)"
        />
        <template v-if="!readOnly">
          <Button
            v-tooltip.top="t('band_space_tech_rider.group.leave')"
            icon="pi pi-sign-out"
            text
            rounded
            size="small"
            severity="secondary"
            :aria-label="t('band_space_tech_rider.group.leave_aria', { name: member.ariaName })"
            @click="emit('leave', member.id)"
          />
          <Button
            v-tooltip.top="t('band_space_tech_rider.common.remove')"
            icon="pi pi-trash"
            text
            rounded
            size="small"
            severity="danger"
            :aria-label="t('band_space_tech_rider.group.remove_member_aria', { name: member.ariaName })"
            @click="emit('remove-member', member.id)"
          />
        </template>
      </li>
    </ul>
  </section>
</template>

<script setup>
import Button from 'primevue/button'
import InputText from 'primevue/inputtext'
import { computed, useId } from 'vue'
import { useI18n } from 'vue-i18n'
import { useMetreNumber } from '../../../../composables/useStagePlotMetres.js'
import { MAX_LABEL_LENGTH } from '../../../../constants/stagePlot.js'
import { intlLocale } from '../../../../i18n/formatLocale.js'
import {
  changedRows,
  propertyLabels,
  propertyValues,
  rowLabel
} from '../../../../stagePlot/properties.js'
import { modelOf } from '../../../../stagePlot/variants.js'
import { anyLocked } from '../../../../utils/stagePlotDrag.js'
import { boxGaps, selectionBox } from '../../../../utils/stagePlotMeasurements.js'
import { elementName } from '../../../../utils/stagePlotNames.js'
import { measureIn, stageWidthOf, storedSize } from '../../../../utils/stagePlotScale.js'
import StagePlotPlacementFields from './StagePlotPlacementFields.vue'

const props = defineProps({
  /** `{ id, label }`, the group selected whole. */
  group: { type: Object, required: true },
  /** Its members, in plot order. */
  members: { type: Array, required: true },
  iconsBySlug: { type: Object, default: () => ({}) },
  stage: { type: Object, required: true },
  readOnly: { type: Boolean, default: false }
})

/**
 * `update-label` with the text typed, `turn-to` with the first member's new angle, `move-to-gap` with
 * `{ edge, gap }`, `lock` with whether every member is locked. `select-member`, `leave` and
 * `remove-member` with a member's id.
 */
const emit = defineEmits([
  'update-label',
  'turn-to',
  'move-to-gap',
  'lock',
  'duplicate',
  'ungroup',
  'delete',
  'select-member',
  'leave',
  'remove-member'
])

const { t } = useI18n()

const uid = useId()

/** « Grouper » and Enter on a group bring the user here, so the editor asks for it by name. */
function focusLabel() {
  document.getElementById(`${uid}-label`)?.focus()
}

defineExpose({ focusLabel })

/** On: one member at least is locked, which holds the group still; off unlocks every member. */
const locked = computed(() => anyLocked(props.members))

/** The box around its members, as the Plan's dimension lines measure it. */
const gaps = computed(() =>
  boxGaps(selectionBox(props.members, props.iconsBySlug, props.stage), props.stage)
)

const metreNumber = useMetreNumber()

const measure = computed(() => measureIn(intlLocale()))

/** Its properties set away from their defaults (#1537): « Tom 1 10" × 7" », « Finition : Noir ». */
function propertySummary(member, model) {
  const labels = propertyLabels(t, model)
  const values = propertyValues(model?.properties, member.props)

  return changedRows(model?.properties, member.props).map((row) =>
    row.kind === 'size'
      ? `${rowLabel(row, labels)} ${row.properties.map((property) => measure.value(values[property.name], property.unit)).join(' × ')}`
      : t('band_space_tech_rider.group.property', {
          name: rowLabel(row, labels),
          value: labels.value(row.property, values[row.property.name])
        })
  )
}

/** Its version when it is not the default, its size when the plot sizes it, then its properties. */
function summaryOf(member) {
  const icon = props.iconsBySlug[member.icon]
  const model = modelOf(member, props.iconsBySlug)
  const parts = []
  if (member.variant && model !== icon) {
    parts.push(model.label)
  }
  const ranges = icon?.size_ranges
  if (ranges) {
    const { width, depth } = storedSize(member, icon, stageWidthOf(props.stage))
    parts.push(
      ranges.depth
        ? t('band_space_tech_rider.group.size', {
            width: metreNumber(width),
            depth: metreNumber(depth)
          })
        : t('band_space_tech_rider.group.width', { width: metreNumber(width) })
    )
  }

  return [...parts, ...propertySummary(member, model)].join(', ')
}

const memberRows = computed(() =>
  props.members.map((member) => {
    const name = props.iconsBySlug[member.icon]?.label ?? member.icon
    const label = member.label?.trim() ?? ''

    return {
      id: member.id,
      name,
      label: label !== name ? label : '',
      ariaName: elementName(member, props.iconsBySlug),
      summary: summaryOf(member)
    }
  })
)
</script>
