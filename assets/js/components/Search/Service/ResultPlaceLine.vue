<template>
  <p v-if="label" class="mt-1 mb-0 flex items-center gap-1.5 min-w-0 text-sm text-surface-500 dark:text-surface-400">
    <i :class="['pi text-xs', place.type === 'online' ? 'pi-globe' : 'pi-map-marker']" aria-hidden="true" />
    <span class="truncate">{{ label }}</span>
  </p>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { intlLocale } from '../../../i18n/formatLocale.js'
import { resultPlace } from '../../../utils/serviceResultPlace.js'
import { formatDistance } from '../../../utils/teacherSearch.js'

// A teacher teaches online, every other kind works remotely.
const WORDS = {
  online: { alone: 'search.teacher.online_place', withCity: 'search.teacher.city_online' },
  remote: { alone: 'search.service.remote_place', withCity: 'search.service.city_remote' }
}

/** Where a pro card's member is (#1456): the distance when a city is searched, else their city, else online. */
const props = defineProps({
  /** A search result: `distance`, `city`, `online`. */
  result: { type: Object, required: true },
  /** How the kind says it works at a distance: `online` or `remote`. */
  remoteWord: { type: String, required: true }
})

const { t } = useI18n()

const place = computed(() => resultPlace(props.result))
const label = computed(() => {
  const words = WORDS[props.remoteWord]
  switch (place.value?.type) {
    case 'distance':
      return formatDistance(place.value.distance, intlLocale())
    case 'city':
      return place.value.online ? t(words.withCity, { city: place.value.city }) : place.value.city
    case 'online':
      return t(words.alone)
    default:
      return null
  }
})
</script>
