<template>
  <div class="flex flex-col gap-1 min-w-0">
    <div class="flex items-center gap-2">
      <ToggleSwitch
        :input-id="`${uid}-band`"
        :model-value="isBands"
        :disabled="readOnly"
        :aria-describedby="`${uid}-band-hint`"
        @update:model-value="(on) => emit('set', on ? BAND_BACKLINE_PROVIDER : DEFAULT_BACKLINE_PROVIDER)"
      />
      <label :for="`${uid}-band`" class="text-xs font-medium">
        {{ t('band_space_tech_rider.patch_suggestions.band_provides') }}
      </label>
    </div>
    <p :id="`${uid}-band-hint`" class="text-xs text-surface-600 dark:text-surface-300">
      {{ t('band_space_tech_rider.patch_suggestions.band_provides_hint', { count: lines.length }, lines.length) }}
    </p>
  </div>
</template>

<script setup>
import ToggleSwitch from 'primevue/toggleswitch'
import { computed, useId } from 'vue'
import { useI18n } from 'vue-i18n'
import {
  BAND_BACKLINE_PROVIDER,
  DEFAULT_BACKLINE_PROVIDER
} from '../../../../constants/techRiderBacklineColumns.js'
import { sharedProvider } from '../../../../utils/backlineGrid.js'

/**
 * « Fourni par le groupe » (#1539): on while every line of backline of an element, a group or a
 * selection is the band's, for a drummer who brings their whole kit.
 */
const props = defineProps({
  /** The lines of backline linked to the elements. */
  lines: { type: Array, required: true },
  readOnly: { type: Boolean, default: false }
})

/** `set` with the provider every line takes: the band's when switched on, else the organiser's. */
const emit = defineEmits(['set'])

const { t } = useI18n()
const uid = useId()

const isBands = computed(() => sharedProvider(props.lines) === BAND_BACKLINE_PROVIDER)
</script>
