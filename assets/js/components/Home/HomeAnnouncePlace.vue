<template>
  <span v-if="distanceLabel" class="flex min-w-0 flex-wrap gap-x-1">
    <span class="line-clamp-2">{{ `${place}\u00a0${separator()}` }}</span>
    <span>{{ distanceLabel }}</span>
  </span>
  <span v-else class="line-clamp-2">{{ place }}</span>
</template>

<script setup>
import { computed } from 'vue'
import { separator } from '../../i18n/formatLocale.js'
import { announceDistanceLabel } from '../../utils/announceDistance.js'
import { shortPlace } from '../../utils/homeSearch.js'

/**
 * Where an announce is, « Lyon · 12 km » (#1568). Without the room for both, the distance takes a
 * line of its own rather than cutting the city.
 */
const props = defineProps({
  /** As stored: city, department, region, country. */
  locationName: { type: String, default: null },
  /** In km, only on an announce searched around a city. */
  distance: { type: Number, default: null }
})

const place = computed(() => shortPlace(props.locationName))
const distanceLabel = computed(() => announceDistanceLabel(props.distance))
</script>
