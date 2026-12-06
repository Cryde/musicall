<template>
  <section
    class="flex flex-col gap-2 min-w-0"
    :aria-label="t('band_space_tech_rider.patch_suggestions.label', { element: elementLabel })"
  >
    <h4 class="font-semibold text-sm">{{ t('band_space_tech_rider.patch_suggestions.title') }}</h4>

    <p v-if="suggestions.length === 0" class="text-xs text-surface-600 dark:text-surface-300">
      {{ t('band_space_tech_rider.patch_suggestions.nothing') }}
    </p>
    <p v-else-if="!hasPatchList" class="text-xs text-surface-600 dark:text-surface-300">
      {{ t('band_space_tech_rider.patch_suggestions.no_patch_list') }}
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

      <fieldset v-for="group in groups" :key="group.list" class="flex flex-col gap-1 min-w-0">
        <legend class="text-xs font-semibold mb-1">{{ patchDirectionLabel(group.list) }}</legend>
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
              {{ suggestion.row ? channelLabel(suggestion.row) : '' }}
            </span>
            <span class="font-medium truncate">{{ suggestion.row?.name || suggestion.name }}</span>
            <span class="truncate text-surface-600 dark:text-surface-300">{{ detail(suggestion) }}</span>
          </label>
        </div>
      </fieldset>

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
import { patchDirectionLabel } from '../../../../constants/techRiderPatchColumns.js'
import { channelLabel } from '../../../../utils/patchGrid.js'
import { PATCH_DIRECTIONS } from '../../../../utils/patchListTabs.js'

/**
 * The patch list rows the selected element suggests (#1466). Ticked means the row is in the patch
 * list, linked to the element; ticking adds it on the next free channel, unticking removes it.
 */
const props = defineProps({
  elementLabel: { type: String, required: true },
  /** From suggestionsFor(), each with `row`: the patch list row it made, or null. */
  suggestions: { type: Array, required: true },
  /** From contextFor(). */
  hints: { type: Array, default: () => [] },
  /** Whether the rider has a patch list for the rows to go in. */
  hasPatchList: { type: Boolean, default: false },
  readOnly: { type: Boolean, default: false }
})

const emit = defineEmits(['toggle', 'remove'])

const { t } = useI18n()
const uid = useId()

const groups = computed(() =>
  PATCH_DIRECTIONS.map((list) => ({
    list,
    suggestions: props.suggestions.filter((suggestion) => suggestion.list === list)
  })).filter((group) => group.suggestions.length > 0)
)

/** The microphone or the monitor, as the row has it now, else as suggested. */
function detail(suggestion) {
  const equipment =
    suggestion.list === 'inputs'
      ? suggestion.row?.microphone || suggestion.microphone
      : suggestion.row?.monitor_type || suggestion.type
  const stereo = suggestion.stereo ? t('band_space_tech_rider.patch_suggestions.stereo') : null

  return [equipment, stereo].filter(Boolean).join(', ')
}
</script>
