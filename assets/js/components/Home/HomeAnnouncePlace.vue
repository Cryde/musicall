<template>
  <span v-if="distanceLabel" class="flex min-w-0 flex-wrap gap-x-1">
    <span class="truncate">{{ `${text} ${separator()}` }}</span>
    <span>{{ distanceLabel }}</span>
  </span>
  <span v-else class="truncate">{{ text }}</span>
</template>

<script setup>
import { computed } from 'vue'
import { separator } from '../../i18n/formatLocale.js'
import { announceDistanceLabel } from '../../utils/announceDistance.js'

/**
 * Where an announce is, « Lyon · 12 km » (#1568). Without the room for both, the distance takes a
 * line of its own rather than cutting the city.
 */
const props = defineProps({
  /** The city, or a line of facts ending with it. */
  text: { type: String, default: null },
  /** In km, only on an announce searched around a city. */
  distance: { type: Number, default: null }
})

const distanceLabel = computed(() => announceDistanceLabel(props.distance))
</script>
