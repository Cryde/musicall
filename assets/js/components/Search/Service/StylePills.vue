<template>
  <!-- One line on a phone, where three of them fit; the last one shown gives way so the others read whole. -->
  <div v-if="styles.length" class="mt-2.5 md:mt-3 flex items-center gap-2 max-md:overflow-hidden md:flex-wrap">
    <span
      v-for="(style, index) in visibleStyles"
      :key="style.id"
      :class="[
        'inline-block px-3 py-1 text-xs font-medium rounded-full bg-surface-100 dark:bg-surface-800 text-surface-600 dark:text-surface-300',
        index === visibleStyles.length - 1 ? 'max-md:min-w-0 max-md:truncate' : 'shrink-0'
      ]"
    >
      {{ style.name }}
    </span>
    <!-- A button, so a finger or a keyboard reads the rest too, not only a hovering mouse. -->
    <button
      v-if="hiddenCount > 0"
      type="button"
      :aria-label="t('search.service.all_styles_aria', { count: hiddenCount, styles: allStylesText })"
      aria-haspopup="dialog"
      :aria-expanded="isOpen"
      class="inline-block shrink-0 px-3 py-1 text-xs font-medium rounded-full bg-surface-100 dark:bg-surface-800 text-surface-600 dark:text-surface-300 cursor-pointer"
      @click="popover.toggle($event)"
    >
      +{{ hiddenCount }}
    </button>
    <Popover ref="popover" @show="isOpen = true" @hide="isOpen = false">
      <p class="m-0 max-w-xs text-sm text-surface-700 dark:text-surface-200">{{ allStylesText }}</p>
    </Popover>
  </div>
</template>

<script setup>
import Popover from 'primevue/popover'
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useIsBelowMd } from '../../../composables/useIsPhone.js'
import { MAX_VISIBLE_STYLES, PHONE_VISIBLE_STYLES } from '../../../utils/styles.js'

/** A pro card's styles (#1456), capped like the musician card's: a member may tick a hundred of them. */
const props = defineProps({
  /** `{ id, name }` each. */
  styles: { type: Array, required: true },
  /** The style the list was searched with, shown first so a capped card still says why it is there. */
  searchedId: { type: String, default: null }
})

const { t } = useI18n()
const isBelowMd = useIsBelowMd()
const popover = ref(null)
const isOpen = ref(false)

const limit = computed(() => (isBelowMd.value ? PHONE_VISIBLE_STYLES : MAX_VISIBLE_STYLES))
const visibleStyles = computed(() =>
  [...props.styles]
    .sort((a, b) => Number(b.id === props.searchedId) - Number(a.id === props.searchedId))
    .slice(0, limit.value)
)
const hiddenCount = computed(() => Math.max(0, props.styles.length - limit.value))
const allStylesText = computed(() => props.styles.map((style) => style.name).join(', '))
</script>
