<template>
  <header
    class="flex h-16 shrink-0 items-center gap-3 border-b border-surface-200 px-4 dark:border-surface-700 short:h-12"
  >
    <span class="-mr-1 -ml-2 md:hidden">
      <Button icon="pi pi-arrow-left" text rounded class="pointer-coarse:size-11!" :aria-label="backLabel" @click="emit('back')" />
    </span>
    <span v-if="name" class="relative inline-flex shrink-0">
      <ConversationAvatar :name="name" :participant="participant" :is-band="isBand" class="size-9!" />
      <OnlineDot v-if="isOnline" />
    </span>
    <div v-if="name" class="min-w-0 flex-1">
      <!-- Taller under a finger, for the link its name can be: what overflows it is cut. -->
      <component
        :is="heading"
        ref="title"
        tabindex="-1"
        class="m-0 truncate pointer-coarse:-my-3 pointer-coarse:py-3 text-base/[1.375rem] font-semibold text-surface-900 dark:text-surface-0"
      >
        <slot name="name">{{ name }}</slot>
      </component>
      <p
        v-if="$slots.status"
        class="m-0 min-h-4 truncate text-xs text-surface-600 dark:text-surface-300"
      >
        <slot name="status" />
      </p>
    </div>
    <slot name="end" />
  </header>
</template>

<script setup>
import Button from 'primevue/button'
import { useTemplateRef } from 'vue'
import OnlineDot from '../User/OnlineDot.vue'
import ConversationAvatar from './ConversationAvatar.vue'

/**
 * The top of a conversation, a band's or a direct one, in « Messages » and in the Band Space: who it is
 * with, and who is there. On a phone the conversation is the whole screen, so the way back is here.
 */
defineProps({
  /** Null while the conversation is on its way: only the way back is there. */
  name: { type: String, default: null },
  participant: { type: Object, default: null },
  isBand: { type: Boolean, default: false },
  isOnline: { type: Boolean, default: false },
  /** `h1` where the conversation is the page, `h2` under the title of « Messages ». */
  heading: { type: String, default: 'h2', validator: (tag) => ['h1', 'h2'].includes(tag) },
  backLabel: { type: String, required: true }
})

const emit = defineEmits(['back'])

const title = useTemplateRef('title')

defineExpose({ focus: () => title.value.focus() })
</script>
