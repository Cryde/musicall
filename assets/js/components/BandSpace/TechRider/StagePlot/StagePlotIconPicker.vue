<template>
  <section class="flex flex-col gap-2 min-w-0" :aria-label="t('band_space_tech_rider.icon_picker.label')">
    <div class="flex items-baseline justify-between gap-2">
      <h4 class="font-semibold text-sm">{{ t('band_space_tech_rider.icon_picker.title') }}</h4>
      <span class="text-xs text-surface-600 dark:text-surface-300" aria-live="polite">
        {{ t('band_space_tech_rider.icon_picker.count', catalogue.matchCount) }}
      </span>
    </div>

    <IconField>
      <InputIcon class="pi pi-search" />
      <!-- Enter places the first match, so « gui » then Enter puts a guitar on the stage. -->
      <InputText
        v-model="query"
        type="search"
        class="w-full"
        size="small"
        autocomplete="off"
        :placeholder="t('band_space_tech_rider.icon_picker.search_placeholder')"
        :aria-label="t('band_space_tech_rider.icon_picker.search_label')"
        @keydown.enter.prevent="placeFirstMatch"
      />
    </IconField>

    <div class="flex flex-wrap gap-1" role="group" :aria-label="t('band_space_tech_rider.icon_picker.categories')">
      <Button
        v-for="category in categories"
        :key="category.value ?? 'all'"
        :label="category.label"
        size="small"
        :severity="activeCategory === category.value ? 'primary' : 'secondary'"
        :outlined="activeCategory !== category.value"
        text
        :aria-pressed="activeCategory === category.value"
        @click="activeCategory = category.value"
      />
    </div>

    <p v-if="catalogue.matchCount === 0" class="text-xs text-surface-600 dark:text-surface-300 py-2">
      {{
        query.trim() === ''
          ? t('band_space_tech_rider.icon_picker.no_match')
          : t('band_space_tech_rider.icon_picker.no_match_query', { query: query.trim() })
      }}
    </p>

    <div
      v-else
      class="max-h-[30rem] overflow-y-auto overscroll-contain rounded-lg border border-surface-200 dark:border-surface-700"
    >
      <section v-for="section in catalogue.sections" :key="section.family">
        <!-- Sticks to the top of the list while its family scrolls by. A search shows every match,
             so its sections do not fold. -->
        <h5 class="sticky top-0 z-10 bg-surface-0 dark:bg-surface-900 border-b border-surface-200 dark:border-surface-700">
          <button
            type="button"
            class="flex w-full items-center gap-1.5 px-2.5 py-1.5 text-xs font-bold text-left enabled:cursor-pointer enabled:hover:text-primary-600 dark:enabled:hover:text-primary-400 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-primary-500"
            :disabled="catalogue.isSearching"
            :aria-expanded="String(!section.isFolded)"
            :aria-controls="sectionId(section.family)"
            @click="toggleFamily(section.family)"
          >
            <span>{{ section.label }}</span>
            <span class="font-semibold text-surface-500 dark:text-surface-400">· {{ section.icons.length }}</span>
            <i
              v-if="!catalogue.isSearching"
              class="pi pi-chevron-down ms-auto text-[11px] text-surface-500 dark:text-surface-400 transition-transform"
              :class="{ '-rotate-90': section.isFolded }"
              aria-hidden="true"
            />
          </button>
        </h5>

        <ul :id="sectionId(section.family)" :hidden="section.isFolded" class="grid grid-cols-3 gap-1.5 p-1.5">
          <template v-if="!section.isFolded">
            <li v-for="icon in section.icons" :key="icon.slug">
              <!-- Both paths on one control: drag it, or focus it and press Enter. The keyboard path
                   is not a fallback, it is the only way to place an icon without a pointer. -->
              <button
                type="button"
                class="relative w-full h-full flex flex-col items-center gap-1 p-1 pb-1.5 rounded-lg border border-surface-200 dark:border-surface-700 cursor-grab active:cursor-grabbing hover:border-primary-500 disabled:cursor-default disabled:hover:border-surface-200 dark:disabled:hover:border-surface-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary-500"
                :draggable="!readOnly"
                :disabled="readOnly"
                :aria-label="t('band_space_tech_rider.icon_picker.place', { icon: icon.label })"
                @dragstart="handleDragStart($event, icon)"
                @click="emit('place', icon.slug)"
              >
                <!-- The model seen in three quarters: easier to recognise than from above. Lazy, as
                     most of the catalogue is below the fold. -->
                <img
                  :src="icon.thumbnail_url"
                  alt=""
                  loading="lazy"
                  decoding="async"
                  class="block w-full aspect-square rounded-md object-contain bg-[radial-gradient(circle_at_50%_40%,#ffffff_0%,#eef2f6_70%)] dark:bg-[radial-gradient(circle_at_50%_40%,#6b6b74_0%,#3f3f46_75%)]"
                  draggable="false"
                />
                <span
                  class="absolute top-2 left-2 size-1.5 rounded-full"
                  :style="{ backgroundColor: icon.category_colour }"
                  aria-hidden="true"
                />
                <span class="text-[11px] leading-tight font-semibold text-center line-clamp-4 wrap-anywhere hyphens-auto" lang="fr">
                  {{ icon.label }}
                </span>
              </button>
            </li>
          </template>
        </ul>
      </section>
    </div>

    <p class="text-xs text-surface-600 dark:text-surface-300">{{ t('band_space_tech_rider.icon_picker.hint') }}</p>
  </section>
</template>

<script setup>
import Button from 'primevue/button'
import IconField from 'primevue/iconfield'
import InputIcon from 'primevue/inputicon'
import InputText from 'primevue/inputtext'
import { computed, ref, useId } from 'vue'
import { useI18n } from 'vue-i18n'
import { iconCategoryLabel } from '../../../../constants/stagePlot.js'
import {
  catalogueSections,
  parseFolds,
  searchIndex,
  toggledFold
} from '../../../../utils/stagePlotCatalogue.js'

/** The families a musician folded, kept from one rider to the next. */
const FOLDS_STORAGE_KEY = 'stage_plot_catalogue_folds'

const props = defineProps({
  icons: { type: Array, default: () => [] },
  readOnly: { type: Boolean, default: false }
})

const emit = defineEmits(['place'])

const { t } = useI18n()
const idPrefix = useId()

const query = ref('')
const activeCategory = ref(null)
const foldedFamilies = ref(readFolds())

/**
 * Derived from the catalogue rather than hardcoded, so an icon in a new category appears without a
 * second edit here (its tab reads the raw value until constants/stagePlot.js names it). Null is the
 * "all" tab.
 */
const categories = computed(() => {
  const seen = new Set(props.icons.map((icon) => icon.category))

  return [
    { value: null, label: t('band_space_tech_rider.icon_picker.all') },
    ...[...seen].map((value) => ({ value, label: iconCategoryLabel(value) }))
  ]
})

const index = computed(() => searchIndex(props.icons))

const catalogue = computed(() =>
  catalogueSections(props.icons, index.value, {
    query: query.value,
    category: activeCategory.value,
    folded: foldedFamilies.value
  })
)

function sectionId(family) {
  return `${idPrefix}-${family}`
}

function readFolds() {
  try {
    return parseFolds(localStorage.getItem(FOLDS_STORAGE_KEY))
  } catch {
    return []
  }
}

function toggleFamily(family) {
  foldedFamilies.value = toggledFold(foldedFamilies.value, family)
  try {
    localStorage.setItem(FOLDS_STORAGE_KEY, JSON.stringify(foldedFamilies.value))
  } catch {
    // Only the preference is lost.
  }
}

function placeFirstMatch() {
  if (props.readOnly || !catalogue.value.isSearching) return
  const first = catalogue.value.sections[0]?.icons[0]
  if (first) emit('place', first.slug)
}

function handleDragStart(event, icon) {
  if (props.readOnly) return
  event.dataTransfer.setData('text/plain', icon.slug)
  event.dataTransfer.effectAllowed = 'copy'
}
</script>
