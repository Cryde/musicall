<template>
  <!-- Below lg the filters fold behind one button, as on the musician search. They search as they change. -->
  <Button
    :label="isOpen ? t('search.service.hide_filters') : toggleLabel"
    :icon="isOpen ? 'pi pi-chevron-up' : 'pi pi-chevron-down'"
    icon-pos="right"
    severity="secondary"
    outlined
    class="lg:hidden! max-md:h-11 !border-surface-300 dark:!border-surface-600"
    :aria-expanded="isOpen"
    @click="isOpen = !isOpen"
  />

  <section
    v-show="isOpen || isAtLeastLg"
    :aria-label="t('search.service.filters_label')"
    class="flex flex-col lg:flex-row flex-wrap gap-3 items-stretch lg:items-center"
  >
    <slot />
    <!-- An icon in the filter row from lg, a worded button under the stacked fields below it. -->
    <div>
      <Button
        text
        icon="pi pi-times"
        severity="secondary"
        :label="isAtLeastLg ? undefined : t('search.service.clear_filters')"
        :aria-label="t('search.service.clear_filters')"
        v-tooltip.bottom="isAtLeastLg ? t('search.service.clear_filters') : undefined"
        @click="emit('clear')"
      />
    </div>
  </section>
</template>

<script setup>
import Button from 'primevue/button'
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useIsAtLeastLg } from '../../../composables/useIsPhone.js'

/** A pro search's filter row (#1456), laid out like the musician search's: the kind's own fields go in the slot. */
const props = defineProps({
  /** How many filters are set, which the folded button says. */
  activeCount: { type: Number, required: true }
})

const emit = defineEmits(['clear'])

const { t } = useI18n()
const isAtLeastLg = useIsAtLeastLg()
const isOpen = ref(false)

const toggleLabel = computed(() =>
  props.activeCount
    ? t('search.service.show_filters_count', { count: props.activeCount })
    : t('search.service.show_filters')
)
</script>
