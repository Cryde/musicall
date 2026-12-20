<template>
  <section class="flex flex-col gap-2 min-w-0" :aria-label="t('band_space_tech_rider.selection.label')">
    <h4 class="font-semibold text-sm">{{ t('band_space_tech_rider.selection.title') }}</h4>
    <p class="text-xs text-surface-600 dark:text-surface-300">
      {{ t('band_space_tech_rider.selection.count', { count: selected.length }, selected.length) }}
    </p>

    <template v-if="!readOnly">
      <div class="flex flex-wrap gap-1">
        <Button
          :label="t('band_space_tech_rider.selection.group')"
          icon="pi pi-objects-column"
          size="small"
          :title="t('band_space_tech_rider.selection.group_hint')"
          @click="emit('group')"
        />
        <Button
          :label="t('band_space_tech_rider.common.duplicate')"
          icon="pi pi-copy"
          severity="secondary"
          outlined
          size="small"
          :aria-label="t('band_space_tech_rider.selection.duplicate_aria', { count: selected.length })"
          @click="emit('duplicate')"
        />
        <Button
          :label="t('band_space_tech_rider.common.remove')"
          icon="pi pi-trash"
          severity="danger"
          outlined
          size="small"
          :aria-label="t('band_space_tech_rider.selection.remove_aria', { count: selected.length })"
          @click="emit('delete')"
        />
      </div>

      <!-- Against the box around the selection, each element by its turned footprint and a whole
           group by its own box. Nothing moves a selection holding a locked element. -->
      <fieldset class="flex flex-col gap-1 min-w-0">
        <legend class="text-xs font-semibold mb-1">{{ t('band_space_tech_rider.selection.align') }}</legend>
        <div
          v-for="row in ALIGN_ROWS"
          :key="row.labelKey"
          class="flex flex-wrap gap-1"
          role="group"
          :aria-label="t(row.labelKey)"
        >
          <Button
            v-for="{ edge, labelKey } in row.edges"
            :key="edge"
            :label="t(labelKey)"
            severity="secondary"
            outlined
            size="small"
            :disabled="!canAlign"
            @click="emit('align', edge)"
          />
        </div>
      </fieldset>

      <fieldset class="flex flex-col gap-1 min-w-0">
        <legend class="text-xs font-semibold mb-1">{{ t('band_space_tech_rider.selection.distribute') }}</legend>
        <div class="flex flex-wrap gap-1">
          <Button
            v-for="{ axis, labelKey } in DISTRIBUTE_AXES"
            :key="axis"
            :label="t(labelKey)"
            severity="secondary"
            outlined
            size="small"
            :disabled="!canDistribute"
            @click="emit('distribute', axis)"
          />
        </div>
        <p class="text-xs text-surface-600 dark:text-surface-300">
          {{ t('band_space_tech_rider.selection.distribute_hint') }}
        </p>
      </fieldset>
    </template>
  </section>
</template>

<script setup>
import Button from 'primevue/button'
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { arrangedItems } from '../../../../utils/stagePlotArrange.js'
import { anyLocked } from '../../../../utils/stagePlotDrag.js'

/** « Aligner », across then in depth, each edge as stagePlotArrange.js names it. */
const ALIGN_ROWS = [
  {
    labelKey: 'band_space_tech_rider.selection.align_across',
    edges: [
      { edge: 'left', labelKey: 'band_space_tech_rider.selection.align_left' },
      { edge: 'centre', labelKey: 'band_space_tech_rider.selection.align_centre' },
      { edge: 'right', labelKey: 'band_space_tech_rider.selection.align_right' }
    ]
  },
  {
    labelKey: 'band_space_tech_rider.selection.align_depth',
    edges: [
      { edge: 'back', labelKey: 'band_space_tech_rider.selection.align_back' },
      { edge: 'middle', labelKey: 'band_space_tech_rider.selection.align_middle' },
      { edge: 'front', labelKey: 'band_space_tech_rider.selection.align_front' }
    ]
  }
]

const DISTRIBUTE_AXES = [
  { axis: 'x', labelKey: 'band_space_tech_rider.selection.distribute_x' },
  { axis: 'y', labelKey: 'band_space_tech_rider.selection.distribute_y' }
]

const props = defineProps({
  /** The selected elements, two or more, which are not one whole group. */
  selected: { type: Array, required: true },
  /** Every element of the plot, to know which groups are selected whole. */
  elements: { type: Array, required: true },
  readOnly: { type: Boolean, default: false }
})

/** `align` with an edge, `distribute` with an axis: the editor writes each as one step. */
const emit = defineEmits(['group', 'duplicate', 'delete', 'align', 'distribute'])

const { t } = useI18n()

/** A whole group counts as one item. */
const itemCount = computed(() => arrangedItems(props.selected, props.elements).length)
const isFrozen = computed(() => anyLocked(props.selected))
const canAlign = computed(() => !isFrozen.value && itemCount.value >= 2)
const canDistribute = computed(() => !isFrozen.value && itemCount.value >= 3)
</script>
