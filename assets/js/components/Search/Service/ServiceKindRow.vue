<template>
  <nav v-if="cards.length > 1" :aria-labelledby="headingId">
    <p :id="headingId" class="text-sm text-surface-600 dark:text-surface-400 mb-2 md:mb-3">{{ t('search.service.looking_for') }}</p>
    <!-- One row that scrolls sideways below lg, from edge to edge of the page. -->
    <ul
      class="flex gap-2.5 py-0.5 lg:flex-wrap max-lg:overflow-x-auto [scrollbar-width:none] max-md:-mx-6 max-md:px-6 md:max-lg:-mx-12 md:max-lg:px-12"
    >
      <li v-for="{ key, kind, count } in cards" :key="key" class="shrink-0">
        <router-link
          :to="{ name: kind.search.route, query: kindSwitchQuery(route.query, key in SPECIALITY_SEARCHES) }"
          :aria-current="key === current ? 'page' : undefined"
          :class="[
            'flex items-center gap-2 h-11 pl-1.5 pr-3 rounded-xl border-2 font-medium whitespace-nowrap transition-all text-surface-900 dark:text-surface-0',
            key === current
              ? 'border-primary bg-primary/10 dark:bg-primary/20'
              : 'border-surface-300 dark:border-surface-700 bg-surface-50 dark:bg-transparent hover:border-surface-400 dark:hover:border-surface-600 hover:bg-surface-100 dark:hover:bg-surface-800',
            // Nobody yet: still open, since its search says so and asks for its first member.
            counts && key !== current && count === 0 && 'opacity-60'
          ]"
        >
          <span :class="['w-7 h-7 rounded-lg inline-flex items-center justify-center', kind.iconClass]">
            <i :class="[kind.icon, 'text-sm']" aria-hidden="true" />
          </span>
          {{ t(kind.search.menuKey) }}
          <span v-if="counts" class="text-sm font-normal tabular-nums text-surface-500 dark:text-surface-400">{{ count }}</span>
        </router-link>
      </li>
    </ul>
  </nav>
</template>

<script setup>
import { computed, ref, useId, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute } from 'vue-router'
import serviceSearchApi from '../../../api/service/serviceSearch.js'
import { SERVICE_KINDS } from '../../../constants/serviceKinds.js'
import { SPECIALITY_SEARCHES } from '../../../constants/specialitySearches.js'
import { useUserSecurityStore } from '../../../store/user/security.js'
import { directoryCards } from '../../../utils/directory.js'
import { kindSwitchQuery } from '../../../utils/serviceSearchLinks.js'

/**
 * « Je recherche : » over a pro search (#1456): every kind the viewer may see, in the style of the musician search's
 * « Un musicien / Un groupe », the city carried to the next. Nothing when the viewer sees one kind only.
 */
defineProps({
  /** The ServiceKind value of the search on screen. */
  current: { type: String, required: true }
})

const { t } = useI18n()
const route = useRoute()
const userSecurityStore = useUserSecurityStore()
const headingId = useId()

// Everywhere, as on the annuaire; null until they come.
const counts = ref(null)
const cards = computed(() =>
  directoryCards(SERVICE_KINDS, counts.value ?? [], userSecurityStore.isTester)
)

// Asked once the row shows: a visitor who sees the teacher search alone never needs them. The viewer's roles can
// come after the page, hence a watch rather than a check on mount.
watch(
  () => cards.value.length > 1,
  async (shown) => {
    if (!shown || counts.value) return
    try {
      counts.value = await serviceSearchApi.getKindCounts()
    } catch {
      // Without them the row still leads to every kind.
    }
  },
  { immediate: true }
)
</script>
