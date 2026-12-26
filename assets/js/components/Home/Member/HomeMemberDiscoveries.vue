<template>
  <HomeMemberPanel
    :title="t('home.member.discoveries.title')"
    :link-label="t('home.member.discoveries.link')"
    :link-to="{ name: 'app_publications_by_category', params: { slug: DISCOVERIES_SLUG } }"
    :load-error="discoveries.failed ? t('home.member.discoveries.load_error') : null"
    @retry="discoveries.read()"
  >
    <div v-if="discoveries.isLoading" class="flex flex-col gap-3" aria-busy="true">
      <div v-for="i in shownCount" :key="i" class="h-16 rounded-lg bg-surface-100 dark:bg-surface-800 animate-pulse" />
    </div>
    <ul v-else-if="shownDiscoveries.length > 0" class="m-0 -mx-2 p-0 list-none flex flex-col gap-2">
      <li v-for="discovery in shownDiscoveries" :key="discovery.id">
        <PublicationRow
          :to="{ name: 'app_publication_show', params: { slug: discovery.slug } }"
          :cover="discovery.cover"
          :title="discovery.title"
          :author="discovery.author"
          class="rounded-xl p-2 hover:bg-surface-50 dark:hover:bg-surface-800/60"
        >
          <template #aside>
            <span v-if="discovery.upvotes > 0" class="inline-flex shrink-0 items-center gap-1 text-sm tabular-nums text-surface-600 dark:text-surface-300">
              <i class="pi pi-thumbs-up text-xs" aria-hidden="true" />
              <span aria-hidden="true">{{ discovery.upvotes }}</span>
              <span class="sr-only">{{ t('home.member.discoveries.upvotes', discovery.upvotes) }}</span>
            </span>
          </template>
        </PublicationRow>
      </li>
    </ul>
    <p v-else class="m-0 text-sm text-surface-600 dark:text-surface-300">{{ t('home.member.discoveries.empty') }}</p>
  </HomeMemberPanel>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import publicationsApi from '../../../api/publication/publications.js'
import { useIsPhone } from '../../../composables/useIsPhone.js'
import { useResource } from '../../../composables/useResource.js'
import PublicationRow from '../../Publication/PublicationRow.vue'
import HomeMemberPanel from './HomeMemberPanel.vue'

/** The videos the community shared last (#1078). */
const DISCOVERIES_SLUG = 'decouvertes'
const DISCOVERIES_SHOWN = 4
const PHONE_DISCOVERIES_SHOWN = 3

const { t } = useI18n()
const isPhone = useIsPhone()
const discoveries = useResource(async () => {
  const data = await publicationsApi.getPublications({ page: 1, slug: DISCOVERIES_SLUG })
  return data.member
})
const shownCount = computed(() => (isPhone.value ? PHONE_DISCOVERIES_SHOWN : DISCOVERIES_SHOWN))
const shownDiscoveries = computed(() => discoveries.data?.slice(0, shownCount.value) ?? [])
</script>
