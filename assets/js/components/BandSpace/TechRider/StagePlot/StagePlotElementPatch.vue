<template>
  <section
    class="flex flex-col gap-2 min-w-0"
    :aria-label="t('band_space_tech_rider.patch_suggestions.label', { element: elementLabel })"
  >
    <h4 class="font-semibold text-sm">{{ t('band_space_tech_rider.patch_suggestions.title') }}</h4>

    <p v-if="suggestions.length === 0" class="text-xs text-surface-600 dark:text-surface-300">
      {{ t('band_space_tech_rider.patch_suggestions.nothing') }}
    </p>

    <template v-else>
      <!-- What the stage around the element says about its rows. A rule never removes a row on its
           own: it only explains what started unchecked, or offers the fix. -->
      <div
        v-for="hint in hints"
        :key="hint.key"
        class="flex gap-2 rounded-md border border-primary-200 dark:border-primary-800 bg-primary-50 dark:bg-primary-950/30 p-2 text-xs"
      >
        <i class="pi pi-info-circle mt-0.5 text-primary-700 dark:text-primary-300" aria-hidden="true" />
        <div class="min-w-0 flex flex-col items-start gap-1">
          <span>{{ t(hint.key, hint.params) }}</span>
          <Button
            v-if="hint.remove && !readOnly"
            :label="t('band_space_tech_rider.patch_suggestions.remove_duplicate')"
            icon="pi pi-trash"
            link
            size="small"
            class="!p-0 !text-xs"
            @click="emit('remove', hint.remove)"
          />
        </div>
      </div>

      <template v-for="section in sections" :key="section.type">
        <p v-if="!section.available" class="text-xs text-surface-600 dark:text-surface-300">
          {{ t(section.missingKey) }}
        </p>
        <template v-else>
          <fieldset v-for="group in section.groups" :key="group.list" class="flex flex-col gap-1 min-w-0">
            <legend class="text-xs font-semibold mb-1">{{ section.listLabel(group.list) }}</legend>
            <div
              v-for="suggestion in group.suggestions"
              :key="suggestion.key"
              class="flex items-center gap-2 text-xs min-w-0"
            >
              <Checkbox
                :input-id="`${uid}-${group.list}-${suggestion.key}`"
                binary
                :model-value="suggestion.row !== null"
                :disabled="readOnly"
                @update:model-value="(checked) => emit('toggle', { suggestion, checked })"
              />
              <label
                :for="`${uid}-${group.list}-${suggestion.key}`"
                class="flex items-baseline gap-2 min-w-0 cursor-pointer"
              >
                <span class="w-10 shrink-0 tabular-nums text-surface-600 dark:text-surface-300">
                  {{ section.rowPosition(suggestion) }}
                </span>
                <span class="font-medium truncate">{{ suggestion.row?.name || suggestion.name }}</span>
                <span class="truncate text-surface-600 dark:text-surface-300">{{ section.rowDetail(suggestion) }}</span>
              </label>
            </div>
          </fieldset>
          <!-- Under its lines: they are what it sets, all at once (#1539). -->
          <StagePlotBandProvidesSwitch
            v-if="section.lists.includes('backline') && lines.length > 0"
            :lines="lines"
            :read-only="readOnly"
            @set="(provider) => emit('provide', provider)"
          />
        </template>
      </template>

      <p class="text-xs text-surface-600 dark:text-surface-300">
        {{ t('band_space_tech_rider.patch_suggestions.note') }}
      </p>
    </template>
  </section>
</template>

<script setup>
import Button from 'primevue/button'
import Checkbox from 'primevue/checkbox'
import { computed, useId } from 'vue'
import { useI18n } from 'vue-i18n'
import { PLOT_ROW_SECTIONS } from '../../../../constants/plotRowSections.js'
import StagePlotBandProvidesSwitch from './StagePlotBandProvidesSwitch.vue'

/**
 * The patch list and backline rows the selected element suggests (#1466, #1467). Ticked means the
 * row is in its list, linked to the element; ticking adds it, unticking removes it.
 */
const props = defineProps({
  elementLabel: { type: String, required: true },
  /** From suggestionsFor(), each with `row`: the row it made in its list, or null. */
  suggestions: { type: Array, required: true },
  /** From contextFor(). */
  hints: { type: Array, default: () => [] },
  /** The lists the rider has a section for, among `inputs`, `outputs` and `backline`. */
  availableLists: { type: Array, default: () => [] },
  /** Its lines of backline, which « Fourni par le groupe » sets (#1539). */
  lines: { type: Array, default: () => [] },
  readOnly: { type: Boolean, default: false }
})

/** `provide` with the provider every one of its lines of backline takes (#1539). */
const emit = defineEmits(['toggle', 'remove', 'provide'])

const { t } = useI18n()
const uid = useId()

const sections = computed(() =>
  PLOT_ROW_SECTIONS.map((section) => ({
    ...section,
    available: section.lists.some((list) => props.availableLists.includes(list)),
    groups: section.lists
      .map((list) => ({
        list,
        suggestions: props.suggestions.filter((suggestion) => suggestion.list === list)
      }))
      .filter((group) => group.suggestions.length > 0)
  })).filter((section) => section.groups.length > 0)
)
</script>
