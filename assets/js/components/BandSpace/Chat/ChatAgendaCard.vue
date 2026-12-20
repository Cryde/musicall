<template>
  <!-- Solid in every bubble, the reader's own included, so the green and red answers keep their
       contrast on the dark bubble. -->
  <article
    class="w-80 max-w-full overflow-hidden rounded-xl border border-surface-200 bg-surface-0 text-surface-900 dark:border-surface-700 dark:bg-surface-900 dark:text-surface-0"
  >
    <RouterLink
      :to="view.link"
      class="flex items-center gap-3 px-3 py-2.5 text-inherit no-underline! hover:bg-surface-50 dark:hover:bg-surface-800"
      :aria-label="t('band_space_chat.message_attachments.agenda.open', { title: attachment.label })"
    >
      <span
        v-if="view.tile"
        class="flex w-12 shrink-0 flex-col items-center rounded-lg py-1 leading-tight uppercase"
        :class="
          isFaded
            ? 'bg-surface-100 text-surface-500 dark:bg-surface-800 dark:text-surface-400'
            : 'bg-primary-50 text-primary-700 dark:bg-primary-900/40 dark:text-primary-200'
        "
        aria-hidden="true"
      >
        <span class="text-[0.625rem] font-semibold">{{ view.tile.weekday }}</span>
        <span class="text-xl font-extrabold tabular-nums">{{ view.tile.day }}</span>
        <span class="text-[0.625rem] font-semibold">{{ view.tile.month }}</span>
      </span>

      <span class="flex min-w-0 flex-1 flex-col gap-0.5">
        <span class="flex min-w-0 items-center gap-2">
          <span class="truncate font-semibold" :class="{ 'line-through': view.isCancelled }">
            {{ attachment.label }}
          </span>
          <span
            v-if="view.isCancelled"
            class="shrink-0 rounded-md bg-amber-100 px-1.5 py-0.5 text-xs font-semibold text-amber-800 dark:bg-amber-900/50 dark:text-amber-200"
          >
            {{ t('band_space_chat.message_attachments.agenda.cancelled') }}
          </span>
          <span
            v-else-if="view.isPast"
            class="shrink-0 rounded-md bg-surface-100 px-1.5 py-0.5 text-xs font-semibold text-surface-600 dark:bg-surface-800 dark:text-surface-300"
          >
            {{ t('band_space_chat.message_attachments.agenda.past') }}
          </span>
        </span>
        <span
          v-if="view.time"
          class="flex items-center gap-1.5 text-sm text-surface-600 dark:text-surface-300"
        >
          <i class="pi pi-clock text-xs" aria-hidden="true" />
          {{ view.time }}
        </span>
        <span
          v-if="view.location"
          class="flex min-w-0 items-center gap-1.5 text-sm text-surface-600 dark:text-surface-300"
        >
          <i class="pi pi-map-marker text-xs" aria-hidden="true" />
          <span class="truncate">{{ view.location }}</span>
        </span>
      </span>

      <i class="pi pi-chevron-right shrink-0 text-xs text-surface-400" aria-hidden="true" />
    </RouterLink>

    <div
      v-if="view.showsAvailability && (view.summary || view.canAnswer)"
      class="flex flex-col gap-2 border-t border-surface-200 px-3 py-2.5 dark:border-surface-700"
    >
      <p
        v-if="view.summary"
        class="m-0 flex items-center gap-1.5 text-sm text-surface-600 tabular-nums dark:text-surface-300"
      >
        <i class="pi pi-users text-xs" aria-hidden="true" />
        {{ view.summary }}
      </p>
      <AgendaAvailabilityButtons
        v-if="view.canAnswer"
        :band-space-id="bandSpaceId"
        :item="view.item"
        :roomy="isPhone"
        stacked
        @answered="emit('answered', $event)"
      />
    </div>
  </article>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { RouterLink } from 'vue-router'
import { useIsPhone } from '../../../composables/useIsPhone.js'
import { agendaCardView } from '../../../utils/chatAgendaCard.js'
import AgendaAvailabilityButtons from '../Agenda/AgendaAvailabilityButtons.vue'

/**
 * One date of the agenda in a message (#1547): the top opens it in the agenda, the bottom answers
 * from the chat. The answer goes up as `answered`, for the chat to show it on every card of that date.
 */
const props = defineProps({
  /** A ChatMessage attachment carrying `agenda`. */
  attachment: { type: Object, required: true },
  bandSpaceId: { type: String, required: true }
})

const emit = defineEmits(['answered'])

const { t } = useI18n()
const isPhone = useIsPhone()

const view = computed(() => agendaCardView(props.attachment, props.bandSpaceId))
const isFaded = computed(() => view.value.isPast || view.value.isCancelled)
</script>
