<template>
  <div class="flex flex-col gap-7 sm:gap-10 lg:gap-14">
    <HomeMemberGreeting
      :intro="layout === MEMBER_LAYOUT_SEARCH ? t('home.member.intro_search') : (bandSentence ?? '')"
      @post-announce="showAnnounceModal = true"
      @post-discovery="videoStore.openModal()"
      @new-topic="showTopicModal = true"
    />

    <!-- Nothing until the spaces are known, as the layout depends on them. -->
    <div v-if="isWaiting" class="flex flex-col gap-5" aria-busy="true">
      <div class="h-72 rounded-2xl bg-surface-100 dark:bg-surface-900 animate-pulse" />
    </div>

    <!-- A band first: what is next for it, then the rest. Also when the spaces could not be loaded:
         only the band block is missing then. -->
    <template v-else-if="layout !== MEMBER_LAYOUT_SEARCH">
      <div class="flex flex-col gap-7 sm:gap-5">
        <HomeMemberBandSpace v-if="layout === MEMBER_LAYOUT_BAND" @sentence="bandSentence = $event" />
        <HomeMemberPanel
          v-else
          :title="t('home.member.band_space.eyebrow')"
          :load-error="hasFailed ? t('home.member.band_space.list_load_error') : null"
          @retry="retryLayout"
        >
          <div class="h-12 rounded-lg bg-surface-100 dark:bg-surface-800 animate-pulse" aria-busy="true" />
        </HomeMemberPanel>
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-7 sm:gap-5">
          <HomeMemberMessages />
          <HomeMemberActivity />
        </div>
      </div>
      <HomeMemberAnnounces :key="announcesKey" @contact-announce="openMessageTo" />
    </template>

    <!-- No band yet: most likely still looking, so the search first and the Band Space as one line. -->
    <template v-else>
      <HomeMemberSearch />
      <div class="grid grid-cols-1 lg:grid-cols-[minmax(0,1.45fr)_minmax(0,0.55fr)] gap-7 sm:gap-5">
        <HomeMemberAnnounces
          :key="announcesKey"
          :limit="SEARCH_LAYOUT_ANNOUNCES"
          :columns="2"
          @contact-announce="openMessageTo"
        />
        <div class="flex flex-col gap-7 sm:gap-5">
          <HomeMemberMessages />
          <HomeMemberActivity />
        </div>
      </div>
      <HomeMemberMyAnnounces :key="announcesKey" />
    </template>

    <!-- Below the fold: asked for once it comes into view, not with the rest of the page. -->
    <div v-if="!isWaiting" ref="lowerBlocks" class="flex flex-col gap-7 sm:gap-5 min-h-64">
      <div v-if="showLowerBlocks" class="grid grid-cols-1 lg:grid-cols-2 gap-7 sm:gap-5">
        <HomeMemberDiscoveries :key="discoveriesKey" />
        <div class="flex flex-col gap-7 sm:gap-5">
          <HomeMemberForum />
          <HomeMemberTeacher />
        </div>
      </div>
      <HomeMemberBandSpaceStrip v-if="showLowerBlocks && layout === MEMBER_LAYOUT_SEARCH" />
    </div>

    <AddDiscoverModal @published="discoveriesKey++" />
    <SendMessageModal
      v-if="showMessageModal"
      v-model:visible="showMessageModal"
      :selected-recipient="contactedAnnounce.author"
      :contact-origin="{ musicianAnnounceId: contactedAnnounce.id }"
      :announce-summary="announceSummary(contactedAnnounce)"
      :initial-content="initialMessage"
    />
    <AddAnnounceModal
      v-if="showAnnounceModal"
      v-model:visible="showAnnounceModal"
      v-bind="resumedAnnounce ? { ...resumedAnnounce, isResumed: true } : {}"
      @created="announcesKey++"
    />
    <AddTopicModal v-if="showTopicModal" v-model:visible="showTopicModal" @created="openTopic" />
  </div>
</template>

<script setup>
import { useElementVisibility } from '@vueuse/core'
import { defineAsyncComponent, nextTick, ref, useTemplateRef, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'
import HomeMemberActivity from '../../components/Home/Member/HomeMemberActivity.vue'
import HomeMemberAnnounces from '../../components/Home/Member/HomeMemberAnnounces.vue'
import HomeMemberBandSpace from '../../components/Home/Member/HomeMemberBandSpace.vue'
import HomeMemberBandSpaceStrip from '../../components/Home/Member/HomeMemberBandSpaceStrip.vue'
import HomeMemberDiscoveries from '../../components/Home/Member/HomeMemberDiscoveries.vue'
import HomeMemberForum from '../../components/Home/Member/HomeMemberForum.vue'
import HomeMemberGreeting from '../../components/Home/Member/HomeMemberGreeting.vue'
import HomeMemberMessages from '../../components/Home/Member/HomeMemberMessages.vue'
import HomeMemberMyAnnounces from '../../components/Home/Member/HomeMemberMyAnnounces.vue'
import HomeMemberPanel from '../../components/Home/Member/HomeMemberPanel.vue'
import HomeMemberSearch from '../../components/Home/Member/HomeMemberSearch.vue'
import HomeMemberTeacher from '../../components/Home/Member/HomeMemberTeacher.vue'
import AddDiscoverModal from '../../components/Publication/AddDiscoverModal.vue'
import { useAnnounceDraftResumer } from '../../composables/useAnnounceDraft.js'
import { useContactDraftResumer } from '../../composables/useContactDraft.js'
import { useMemberLayout } from '../../composables/useMemberLayout.js'
import { useVideoStore } from '../../store/publication/video.js'
import { announceSummary } from '../../utils/homeSearch.js'
import {
  MEMBER_HOME_TITLE_ID,
  MEMBER_LAYOUT_BAND,
  MEMBER_LAYOUT_SEARCH
} from '../../utils/memberHome.js'

/**
 * The homepage as a logged in member sees it (#1078): their band first when they have one, the
 * search first when they do not yet.
 */
const SEARCH_LAYOUT_ANNOUNCES = 6

// Only opened on a click: kept out of the page's first bundle.
const SendMessageModal = defineAsyncComponent(
  () => import('../../components/Message/SendMessageModal.vue')
)
const AddAnnounceModal = defineAsyncComponent(() => import('../User/Announce/AddAnnounceModal.vue'))
const AddTopicModal = defineAsyncComponent(() => import('../../components/Forum/AddTopicModal.vue'))

const { t } = useI18n()
const router = useRouter()
const videoStore = useVideoStore()
const { layout, isWaiting, hasFailed, load: loadLayout } = useMemberLayout()

// What the band block, which reads the band, has to say first (#1607).
const bandSentence = ref(null)

// The panel goes away once the spaces are there, and the focus with it when it was still on its heading.
async function retryLayout() {
  await loadLayout()
  await nextTick()
  if (document.activeElement === document.body) {
    document.getElementById(MEMBER_HOME_TITLE_ID)?.focus({ preventScroll: true })
  }
}

const showAnnounceModal = ref(false)
// The modal's props for an announce filled in on the visitor home, while it is open (#1305).
const resumedAnnounce = ref(null)
const showTopicModal = ref(false)
const showMessageModal = ref(false)
const contactedAnnounce = ref(null)
const initialMessage = ref('')
// Bumped to reload a block after the member posted to it.
const announcesKey = ref(0)
const discoveriesKey = ref(0)

const lowerBlocks = useTemplateRef('lowerBlocks')
const lowerBlocksVisible = useElementVisibility(lowerBlocks, { rootMargin: '200px' })
// Kept once shown: scrolling back up must not unmount and reload them.
const showLowerBlocks = ref(false)
watch(lowerBlocksVisible, (visible) => {
  if (visible) showLowerBlocks.value = true
})

// As from inside a forum: the new topic opens once created.
function openTopic(topic) {
  router.push({ name: 'forum_topic_item', params: { slug: topic.slug } })
}

function openMessageTo(announce) {
  contactedAnnounce.value = announce
  initialMessage.value = ''
  showMessageModal.value = true
}

watch(showAnnounceModal, (isOpen) => {
  if (!isOpen) resumedAnnounce.value = null
})

// What a visitor wrote from the visitor home, given back after sign-in (#1306, #1305).
useAnnounceDraftResumer((initialProps) => {
  resumedAnnounce.value = initialProps
  showAnnounceModal.value = true
})
useContactDraftResumer(({ announce, content }) => {
  contactedAnnounce.value = announce
  initialMessage.value = content
  showMessageModal.value = true
})
</script>
