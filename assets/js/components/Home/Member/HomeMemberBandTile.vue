<template>
  <component
    :is="isOneLink ? RouterLink : 'div'"
    :to="isOneLink ? to : undefined"
    :class="[
      'flex min-w-0 flex-col gap-2.5 rounded-xl border border-surface-200 dark:border-surface-700 bg-surface-50 dark:bg-surface-950 p-4',
      isOneLink && 'hover:border-surface-300 dark:hover:border-surface-500 transition-colors duration-150'
    ]"
  >
    <span v-if="isOneLink" :class="LABEL">{{ label }}</span>
    <router-link v-else :to="to" :class="[LABEL, 'self-start hover:underline focus-visible:underline']">{{ label }}</router-link>

    <span v-if="resource.isLoading" class="h-10 rounded-md bg-surface-100 dark:bg-surface-800 animate-pulse" />
    <HomeLoadError v-else-if="resource.failed" inline :message="loadError" :heading-id="headingId" @retry="resource.read()" />
    <template v-else-if="empty">
      <span class="text-sm text-surface-600 dark:text-surface-300">{{ empty.text }}</span>
      <router-link
        v-if="empty.step"
        :to="empty.step.to"
        class="inline-flex items-center gap-1.5 self-start text-sm font-semibold text-primary hover:underline focus-visible:underline"
      >
        <i class="pi pi-plus text-xs" aria-hidden="true" />
        {{ empty.step.label }}
      </router-link>
    </template>
    <slot v-else />
  </component>
</template>

<script setup>
import { computed } from 'vue'
import { RouterLink } from 'vue-router'
import HomeLoadError from '../HomeLoadError.vue'

const LABEL = 'text-sm font-medium text-surface-600 dark:text-surface-300'

/** One module of the band on the logged in home, on a screen wide enough for three side by side. */
const props = defineProps({
  label: { type: String, required: true },
  /** What the tile shows, or its module when it shows nothing. */
  to: { type: Object, required: true },
  /** The tile's read, from `useBandSpaceResource`. */
  resource: { type: Object, required: true },
  loadError: { type: String, required: true },
  /** The heading that takes the focus on a retry. */
  headingId: { type: String, required: true },
  /** What to say with nothing to show (`emptyTile`), null otherwise. */
  empty: { type: Object, default: null },
  /** The slot holds links of its own. */
  hasLinks: { type: Boolean, default: false }
})

// Links cannot nest: a tile that holds one keeps only its name as the way to the module.
const isOneLink = computed(() => !props.hasLinks && !props.resource.failed && !props.empty)
</script>
