<template>
  <DashboardWidget
    :title="t('band_space.dashboard.invitations.title')"
    icon="pi pi-envelope"
    :is-loading="isLoading"
    :error="error"
    :is-empty="pendingCount === 0"
    :empty-message="t('band_space.dashboard.invitations.empty')"
  >
    <template #header-action>
      <RouterLink
        :to="{ name: 'app_band_parameters', params: { id: bandSpaceId } }"
        class="text-xs text-primary hover:underline"
      >
        {{ t('band_space.dashboard.invitations.manage') }}
      </RouterLink>
    </template>

    <div class="flex items-center justify-between">
      <div>
        <div class="text-2xl font-semibold text-surface-900 dark:text-surface-0">{{ pendingCount }}</div>
        <div class="text-xs text-surface-500 mt-1">
          {{ t('band_space.dashboard.invitations.pending_label', pendingCount) }}
        </div>
      </div>
      <i class="pi pi-clock text-3xl text-amber-500" aria-hidden="true" />
    </div>
  </DashboardWidget>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { RouterLink } from 'vue-router'
import DashboardWidget from './DashboardWidget.vue'

const props = defineProps({
  bandSpaceId: { type: String, required: true },
  /** The dashboard's read of them, from `useBandSpaceResource`. */
  invitations: { type: Object, required: true },
  isLoading: { type: Boolean, required: true }
})

const { t } = useI18n()

const error = computed(() =>
  props.invitations.failed ? t('band_space.dashboard.invitations.load_error') : null
)
const pendingCount = computed(
  () => (props.invitations.data ?? []).filter((inv) => inv.status === 'pending').length
)
</script>
