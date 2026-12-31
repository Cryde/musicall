<template>
  <ul
    class="mb-2 flex flex-wrap list-none gap-2 p-0 m-0"
    :aria-label="t('band_space_chat.composer_attachments.label')"
  >
    <li
      v-for="attachment in attachments"
      :key="attachment.id"
      class="flex max-w-full items-center gap-2 rounded-lg border border-surface-300 bg-surface-50 py-1 pl-2.5 pr-1 text-sm dark:border-surface-600 dark:bg-surface-800"
    >
      <i :class="['pi', iconFor(attachment), 'text-xs', 'shrink-0']" aria-hidden="true" />
      <span class="max-w-[14rem] truncate">{{ titleOf(attachment) }}</span>
      <span v-if="dateOf(attachment)" class="shrink-0 text-xs text-surface-600 dark:text-surface-300">
        {{ dateOf(attachment) }}
      </span>
      <button
        type="button"
        class="touch-target flex h-6 w-6 shrink-0 cursor-pointer items-center justify-center rounded-full border-0 bg-transparent text-surface-600 hover:bg-surface-200 hover:text-surface-900 focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-primary-500 disabled:cursor-not-allowed disabled:opacity-50 dark:text-surface-300 dark:hover:bg-surface-700 dark:hover:text-surface-0"
        :aria-label="removeLabel(attachment)"
        :disabled="disabled"
        @click="emit('remove', attachment.id)"
      >
        <i class="pi pi-times text-xs" aria-hidden="true" />
      </button>
    </li>
  </ul>
</template>

<script setup>
import { useI18n } from 'vue-i18n'
import { searchTypeFor } from '../../../utils/bandSpaceSearch.js'
import { agendaDayLabel } from '../../../utils/chatAgendaCard.js'
import { occurrenceDateOfIdentifier } from '../../../utils/chatAttachmentIdentifier.js'

const FALLBACK_ICON = 'pi-link'

/**
 * The composer's pending references, one removable chip each (#971).
 *
 * Its own component rather than a block of ChatComposer's template, because the picker is not the
 * only way in: #972 fills the same list from a pasted Band Space URL, and both producers have to end
 * at the same row of chips.
 */
defineProps({
  /** As chatAttachmentDraft holds them: `{ id, type, title, when? }`. */
  attachments: { type: Array, required: true },
  /** While a send is in flight, since the request already carries these. */
  disabled: { type: Boolean, default: false }
})

const emit = defineEmits(['remove'])

const { t } = useI18n()

/** The same mapping the palette and the sent card use, so one object is pictured one way. */
function iconFor(attachment) {
  return searchTypeFor(attachment.type)?.icon ?? FALLBACK_ICON
}

/**
 * A search hit always carries a title, but the draft accepts one without since the server snapshots
 * its own label anyway. Without this the chip would be blank and its button would read « Retirer ».
 */
function titleOf(attachment) {
  return attachment.title || t('band_space_chat.composer_attachments.fallback_title')
}

/**
 * The date of one card of a series (#1547): as the picker named it, or read from the identifier for
 * a pasted link, which only knows the day.
 */
function dateOf(attachment) {
  if (attachment.when) return attachment.when
  const date = occurrenceDateOfIdentifier(attachment.id)
  return date ? agendaDayLabel(date) : null
}

function removeLabel(attachment) {
  return attachment.title
    ? t('band_space_chat.composer_attachments.remove', { title: attachment.title })
    : t('band_space_chat.composer_attachments.remove_untitled')
}
</script>
