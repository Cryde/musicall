<template>
  <div class="flex flex-col gap-3 md:gap-8">
    <SearchPageHeader
      :title="t('search.directory.heading')"
      :intro="t('search.directory.intro')"
      :crumb="t('search.directory.heading')"
      :cta-label="t('search.service.offer_services')"
      :cta-lead="t('search.directory.cta')"
      :cta-link="t('search.service.cta_link')"
    />

    <section aria-labelledby="directory-kinds">
      <h2 id="directory-kinds" class="mb-2 md:mb-3 text-sm font-normal text-surface-600 dark:text-surface-400">
        {{ t('search.service.looking_for') }}
      </h2>
      <Message v-if="hasError" severity="error" :closable="false">{{ t('search.directory.error') }}</Message>
      <!-- Two per row on a phone, like « Un musicien / Un groupe ». -->
      <ul v-else class="grid grid-cols-2 lg:grid-cols-4 gap-2 md:gap-3" :aria-busy="isLoading">
        <li v-for="card in cards" :key="card.key">
          <Skeleton v-if="isLoading" height="4.25rem" border-radius="0.75rem" />
          <DirectoryKindTile v-else :kind="card.kind" :count="card.count" />
        </li>
      </ul>
    </section>

    <section aria-labelledby="directory-places">
      <h2 id="directory-places" class="mb-3 text-lg font-semibold text-surface-900 dark:text-surface-0">
        {{ t('search.directory.places') }}
      </h2>
      <div
        class="flex items-center gap-4 px-5 py-4 rounded-2xl border-2 border-dashed border-surface-300 dark:border-surface-600 text-surface-600 dark:text-surface-400"
      >
        <i class="pi pi-building text-xl" aria-hidden="true" />
        <div class="flex-1 min-w-0">
          <p class="font-semibold text-surface-900 dark:text-surface-0">{{ t('search.directory.places_title') }}</p>
          <p class="text-sm">{{ t('search.directory.places_text') }}</p>
        </div>
        <Tag :value="t('search.directory.soon')" severity="secondary" class="shrink-0" />
      </div>
    </section>

    <div class="flex flex-wrap sm:flex-nowrap items-center gap-4 p-5 rounded-2xl shadow-sm bg-surface-0 dark:bg-surface-900">
      <span
        class="w-10 h-10 rounded-[10px] inline-flex items-center justify-center shrink-0 bg-surface-100 dark:bg-surface-800 text-surface-600 dark:text-surface-300"
      >
        <i class="pi pi-question" aria-hidden="true" />
      </span>
      <div class="flex-1 min-w-0">
        <h2 class="font-semibold text-surface-900 dark:text-surface-0">{{ t('search.directory.trade_title') }}</h2>
        <p class="text-sm text-surface-600 dark:text-surface-400">{{ t('search.directory.trade_text') }}</p>
      </div>
      <Button
        :label="t('search.directory.trade_cta')"
        icon="pi pi-comment"
        severity="secondary"
        class="w-full sm:w-auto shrink-0"
        @click="handleSuggestTrade"
      />
    </div>
  </div>
</template>

<script setup>
import { useTitle } from '@vueuse/core'
import Button from 'primevue/button'
import Message from 'primevue/message'
import Skeleton from 'primevue/skeleton'
import Tag from 'primevue/tag'
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import serviceSearchApi from '../../api/service/serviceSearch.js'
import SearchPageHeader from '../../components/Search/Service/SearchPageHeader.vue'
import { SERVICE_KINDS } from '../../constants/serviceKinds.js'
import { useFeedbackStore } from '../../store/feedback.js'
import { useUserSecurityStore } from '../../store/user/security.js'
import { directoryCards } from '../../utils/directory.js'
import DirectoryKindTile from './DirectoryKindTile.vue'

const { t } = useI18n()
const userSecurityStore = useUserSecurityStore()
const feedbackStore = useFeedbackStore()

const counts = ref([])
const isLoading = ref(true)
const hasError = ref(false)

const cards = computed(() =>
  directoryCards(SERVICE_KINDS, counts.value, userSecurityStore.isTester)
)

useTitle(() => t('search.directory.title'), { restoreOnUnmount: false })

function handleSuggestTrade() {
  // The space leaves the cursor ready for the trade's name.
  feedbackStore.openDrawer({
    type: 'suggestion',
    message: `${t('search.directory.trade_message')} `
  })
}

onMounted(async () => {
  try {
    counts.value = await serviceSearchApi.getKindCounts()
  } catch {
    hasError.value = true
  } finally {
    isLoading.value = false
  }
})
</script>
