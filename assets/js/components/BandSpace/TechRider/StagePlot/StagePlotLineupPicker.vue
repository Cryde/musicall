<template>
  <section
    class="flex flex-col gap-2 rounded-lg border border-dashed border-surface-300 dark:border-surface-600 p-3"
    :aria-labelledby="titleId"
  >
    <h4 :id="titleId" class="font-semibold text-sm">{{ t('band_space_tech_rider.lineups.title') }}</h4>
    <p class="text-xs text-surface-600 dark:text-surface-300">{{ t('band_space_tech_rider.lineups.hint') }}</p>
    <div class="flex flex-wrap gap-2">
      <Button
        v-for="lineup in LINEUPS"
        :key="lineup.key"
        :label="t(lineup.nameKey)"
        size="small"
        severity="secondary"
        outlined
        @click="emit('place', lineup)"
      />
    </div>
  </section>
</template>

<script setup>
import Button from 'primevue/button'
import { useId } from 'vue'
import { useI18n } from 'vue-i18n'
import { LINEUPS } from '../../../../stagePlot/lineups.js'

/** The starter line-ups (#798), offered while the plot is empty. */
const emit = defineEmits(['place'])

const { t } = useI18n()
const titleId = useId()
</script>
