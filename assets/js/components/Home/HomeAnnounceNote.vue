<template>
  <div v-if="text" class="relative text-sm text-surface-700 dark:text-surface-200">
    <p ref="paragraph" :class="['m-0 break-words', isOpen ? 'whitespace-pre-line' : 'line-clamp-2']">{{ text }}</p>
    <!-- Closed, it sits over the end of the second line, which fades into the card's background: it adds no line. -->
    <button
      v-if="isCut"
      type="button"
      :aria-expanded="isOpen"
      :aria-label="isOpen ? t('home.announce_card.read_less_of', { name: authorName }) : t('home.announce_card.read_more_of', { name: authorName })"
      :class="[
        'cursor-pointer border-0 p-0 font-semibold text-primary hover:underline',
        isOpen
          ? 'relative mt-1 bg-transparent'
          : 'absolute right-0 bottom-0 bg-linear-to-r from-transparent to-surface-0 to-25% pl-9 dark:to-surface-900',
        'before:absolute before:-inset-x-2 before:-inset-y-3'
      ]"
      @click="isOpen = !isOpen"
    >
      {{ isOpen ? t('home.announce_card.read_less') : t('home.announce_card.read_more') }}
    </button>
  </div>
</template>

<script setup>
import { useResizeObserver } from '@vueuse/core'
import { computed, ref, useTemplateRef, watch } from 'vue'
import { useI18n } from 'vue-i18n'

/** What an author wrote on their announce: two lines, and the rest in place. Rendered as text, never as HTML. */
const props = defineProps({
  note: { type: String, default: null },
  authorName: { type: String, required: true }
})

const { t } = useI18n()

const text = computed(() => props.note?.trim() || null)
const isOpen = ref(false)
const isCut = ref(false)

// Measured, as what fits in two lines depends on the card's width. Open, nothing is cut and there is nothing to measure.
const paragraph = useTemplateRef('paragraph')
function measureCut() {
  if (!isOpen.value) isCut.value = paragraph.value.scrollHeight > paragraph.value.clientHeight + 1
}
useResizeObserver(paragraph, measureCut)
// Closing may leave the height as it was, when the card was widened meanwhile: nothing resizes then.
watch(isOpen, measureCut, { flush: 'post' })
</script>
