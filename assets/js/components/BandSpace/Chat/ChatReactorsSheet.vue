<template>
  <BottomSheet v-model:visible="visible" :title="t('band_space_chat.reaction.who_reacted')">
    <template #header>
      <span v-if="reaction" class="flex min-w-0 items-center gap-2 text-lg font-semibold text-surface-900 dark:text-surface-0">
        <span aria-hidden="true">{{ reaction.emoji }}</span>
        <span class="truncate">{{ chatReactionLabel(reaction.key) }}</span>
        <span class="text-surface-500 dark:text-surface-400">{{ reaction.count }}</span>
      </span>
    </template>

    <ul
      v-if="reaction"
      class="m-0 list-none divide-y divide-surface-200 border-t border-surface-200 p-0 dark:divide-surface-700 dark:border-surface-700"
    >
      <li
        v-for="user in reaction.users"
        :key="user.id"
        class="truncate px-4 py-3 text-surface-900 dark:text-surface-0"
      >
        {{ reactorName(user, viewerId) }}
      </li>
    </ul>
  </BottomSheet>
</template>

<script setup>
import { useI18n } from 'vue-i18n'
import { chatReactionLabel } from '../../../constants/chatReactions.js'
import { reactorName } from '../../../utils/chatReactors.js'
import BottomSheet from '../../Global/BottomSheet.vue'

/**
 * Who is behind one reaction pill, where there is no hover to show it in a tooltip (#1476): a long
 * press on the pill opens it, the viewer first as « Toi ».
 */
defineProps({
  reaction: { type: Object, default: null },
  viewerId: { type: String, default: null }
})

const visible = defineModel('visible', { type: Boolean, default: false })

const { t } = useI18n()
</script>
