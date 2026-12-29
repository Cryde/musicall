<template>
  <div
    class="flex items-start gap-3 border-t border-surface-200 p-4 text-sm text-surface-700 dark:border-surface-700 dark:text-surface-200"
  >
    <i class="pi pi-exclamation-triangle mt-0.5 text-amber-600 dark:text-amber-400" aria-hidden="true" />
    <i18n-t keypath="band_space_chat.view.deletion_notice" tag="p" class="m-0 min-w-0 flex-1">
      <template #date>
        <strong>{{ formatDateLong(scheduledFor) }}</strong>
      </template>
      <template #link>
        <RouterLink
          :to="{ name: BAND_SPACE_ROUTES.PARAMETERS, params: { id: bandSpaceId }, query: { section: 'danger' } }"
          class="underline"
        >
          {{ t('band_space.layout.manage_deletion') }}
        </RouterLink>
      </template>
    </i18n-t>
  </div>
</template>

<script setup>
import { useI18n } from 'vue-i18n'
import { BAND_SPACE_ROUTES } from '../../../constants/bandSpace.js'
import { formatDateLong } from '../../../utils/date.js'

/**
 * In place of the composer while the space is pending deletion, when the server refuses every message. It
 * gives the date too: on a phone the chat covers the banner of the layout, and « Messages » has none.
 */
defineProps({
  bandSpaceId: { type: String, required: true },
  scheduledFor: { type: String, required: true }
})

const { t } = useI18n()
</script>
