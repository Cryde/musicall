<template>
  <!-- A button, since a click goes to the answered message, even once deleted: the quote still
       says who was answered and where. -->
  <button
    type="button"
    class="touch-target mb-1 block w-full min-w-0 rounded-lg border-l-4 px-2 py-1 text-left text-xs transition-colors"
    :class="
      isMine
        ? 'border-white/70 bg-primary-800 hover:bg-primary-900'
        : 'border-primary-500 bg-surface-200 hover:bg-surface-300 dark:bg-surface-600 dark:hover:bg-surface-500'
    "
    :aria-label="t('band_space_chat.reply.open_quoted', { name: quote.author_display_name, text: quotedText })"
    @click="emit('open')"
  >
    <!-- The space keeps the two lines apart in words: voice control matches what is read with the label. -->
    <span class="block truncate font-semibold">{{ quote.author_display_name }}</span>{{ ' ' }}
    <span class="block truncate" :class="{ italic: !quote.excerpt || quote.is_deleted }">
      {{ quotedText }}
    </span>
  </button>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { replyQuoteText } from '../../../utils/chatReply.js'

/** The message a reply answers, at the top of its bubble (#1377). */
const props = defineProps({
  /** The message's `reply_to`. */
  quote: { type: Object, required: true },
  isMine: { type: Boolean, default: false }
})

const emit = defineEmits(['open'])

const { t } = useI18n()
const quotedText = computed(() => replyQuoteText(props.quote, t))
</script>
