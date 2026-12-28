<template>
  <span class="flex min-w-0 flex-1 items-center gap-2.5 max-md:gap-2">
    <AgendaDateTile
      v-if="option.slot"
      :tile="slotTile(option.slot)"
      small
      class="w-10 text-primary-700 max-md:w-[2.125rem] dark:text-primary-200"
    />
    <span class="min-w-0 flex-1 leading-tight [overflow-wrap:anywhere]">
      {{ option.slot ? slotHours(option.slot) : optionText(option) }}
      <small v-if="absent" class="block text-[0.78125rem] font-normal text-amber-800 dark:text-amber-300">{{ absent }}</small>
      <small
        v-if="option.added_by"
        class="block text-[0.78125rem] font-normal text-surface-600 dark:text-surface-300"
      >{{ addedByLabel(option, viewerId) }}</small>
      <small
        v-if="option.slot?.is_kept"
        class="flex items-center gap-1 text-[0.78125rem] font-bold text-emerald-700 dark:text-emerald-400"
      >
        <i class="pi pi-check-circle text-xs!" aria-hidden="true" />
        {{ t('band_space_chat.poll.kept') }}
      </small>
    </span>
  </span>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { addedByLabel, optionText } from '../../../utils/chatPoll.js'
import { absentLabel, slotHours, slotTile } from '../../../utils/chatPollSlot.js'
import AgendaDateTile from '../Agenda/AgendaDateTile.vue'

/** What an answer of a poll says in its row: its text or, on a date poll, its day, its hours and who is away. */
const props = defineProps({
  option: { type: Object, required: true },
  viewerId: { type: String, default: null }
})

const { t } = useI18n()

const absent = computed(() => (props.option.slot ? absentLabel(props.option.slot.absent) : null))
</script>
