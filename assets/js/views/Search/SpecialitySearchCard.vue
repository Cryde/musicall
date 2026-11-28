<template>
  <article class="bg-surface-0 dark:bg-surface-900 shadow-sm rounded-2xl overflow-hidden h-full flex flex-col">
    <div class="p-4 flex flex-col flex-1">
      <div class="flex gap-3 md:gap-4">
        <router-link :to="memberPage" class="shrink-0" tabindex="-1" aria-hidden="true">
          <MemberAvatar :page="avatarPage" size="!w-12 !h-12 md:!w-16 md:!h-16" />
        </router-link>
        <div class="flex-1 min-w-0">
          <h3 class="m-0">
            <router-link
              :to="memberPage"
              class="block truncate font-medium text-base md:text-lg leading-tight text-surface-900 dark:text-surface-0 hover:text-primary transition-colors"
            >
              {{ result.name }}
            </router-link>
          </h3>
          <!-- What the speciality filter searches, the searched one first. -->
          <p v-if="specialitiesLine" class="mt-0.5 mb-0 truncate text-sm text-surface-500 dark:text-surface-400">{{ specialitiesLine }}</p>
        </div>
      </div>

      <p v-if="result.headline" class="mt-2.5 mb-0 text-sm text-surface-600 dark:text-surface-400 line-clamp-2">{{ result.headline }}</p>

      <p v-if="result.price != null" class="mt-2.5 mb-0 flex flex-wrap items-baseline gap-x-2 gap-y-1 text-sm text-surface-600 dark:text-surface-400">
        <span class="text-lg font-bold text-surface-900 dark:text-surface-0">
          {{ t('search.service.price_from', { price: formatLessonPrice(result.price) }) }}
        </span>
        <span>{{ t(unitKeys[result.price_unit]) }}</span>
      </p>

      <StylePills :styles="result.styles" :searched-id="searchedStyleId" />
      <ResultPlaceLine :result="result" remote-word="remote" />
      <p v-if="days" class="mt-1 mb-0 flex items-center gap-1.5 text-sm text-surface-500 dark:text-surface-400">
        <i class="pi pi-clock text-xs" aria-hidden="true" />{{ t('search.service.days', days) }}
      </p>

      <ServiceCardActions
        :result="result"
        :page-route="memberPage"
        :contact-origin="{ serviceId: result.service_id }"
      />
    </div>
  </article>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import ResultPlaceLine from '../../components/Search/Service/ResultPlaceLine.vue'
import ServiceCardActions from '../../components/Search/Service/ServiceCardActions.vue'
import StylePills from '../../components/Search/Service/StylePills.vue'
import MemberAvatar from '../../components/Service/Page/MemberAvatar.vue'
import { formatLessonPrice } from '../../utils/teacherPage.js'

/** One member of a search by speciality (#1410, #1411), on the musician card's model (#1456). */
const props = defineProps({
  /** One result, straight from the API. */
  result: { type: Object, required: true },
  /** The route of the kind's page. */
  pageRoute: { type: String, required: true },
  specialityKeys: { type: Object, required: true },
  /** Each unit's words after a price, « le titre ». */
  unitKeys: { type: Object, required: true },
  /** The turnaround or the delivery time the kind names, in days. */
  days: { type: Number, default: null },
  /** The style the list was searched with, first among the card's styles. */
  searchedStyleId: { type: String, default: null }
})

const { t } = useI18n()

const memberPage = computed(() => ({
  name: props.pageRoute,
  params: { username: props.result.username },
  query: { from: 'search' }
}))
const avatarPage = computed(() => ({
  profile_picture_url: props.result.profile_picture_url,
  display_name: props.result.name,
  username: props.result.username
}))
const specialitiesLine = computed(() =>
  props.result.specialities.map((speciality) => t(props.specialityKeys[speciality])).join(', ')
)
</script>
