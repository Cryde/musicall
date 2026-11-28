<template>
  <!-- A kind with nobody has no search worth opening: its tile asks for its first member instead. -->
  <router-link
    :to="hasServices ? { name: kind.search.route } : { name: 'app_user_services' }"
    class="h-full flex items-center gap-2.5 md:gap-3 min-w-0 max-md:h-14 px-2.5 md:p-3 rounded-xl border-2 text-left transition-all border-surface-300 dark:border-surface-700 bg-surface-50 dark:bg-transparent hover:border-surface-400 dark:hover:border-surface-600 hover:bg-surface-100 dark:hover:bg-surface-800"
  >
    <span :class="['w-8 h-8 md:w-10 md:h-10 rounded-full inline-flex items-center justify-center shrink-0', kind.iconClass]">
      <i :class="[kind.icon, 'md:text-lg']" aria-hidden="true" />
    </span>
    <span class="min-w-0">
      <span
        :class="[
          'block truncate font-medium',
          hasServices ? 'text-surface-900 dark:text-surface-0' : 'text-surface-600 dark:text-surface-300'
        ]"
      >
        <span class="max-md:hidden">{{ t(kind.search.tileKey) }}</span>
        <span class="md:hidden">{{ t(kind.search.tileShortKey) }}</span>
      </span>
      <span v-if="hasServices" class="block truncate text-xs text-surface-500 dark:text-surface-400">
        {{ t(kind.search.countKey, { count }, count) }}
      </span>
      <span v-else class="block truncate text-xs font-medium text-primary-700 dark:text-primary-300">
        {{ t('search.directory.be_first') }}
      </span>
    </span>
  </router-link>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'

/** One kind of the annuaire (#1414), a tile like the musician search's « Un musicien / Un groupe » (#1456). */
const props = defineProps({
  /** A SERVICE_KINDS entry. */
  kind: { type: Object, required: true },
  /** How many services its search lists. */
  count: { type: Number, required: true }
})

const { t } = useI18n()

const hasServices = computed(() => props.count > 0)
</script>
