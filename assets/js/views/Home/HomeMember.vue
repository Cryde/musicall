<template>
  <div class="flex flex-col gap-7 sm:gap-10 lg:gap-14">
    <HomeMemberGreeting
      :intro="layout === MEMBER_LAYOUT_SEARCH ? t('home.member.intro_search') : (bandSentence ?? '')"
      :is-welcome="questions !== null && questions.asksInstrument && questions.asksCity"
      :is-posting-secondary="isStartShown || isOfferingToPost"
      @post-announce="openAnnounceModal()"
      @post-discovery="videoStore.openModal()"
      @new-topic="showTopicModal = true"
    />

    <!-- Nothing until the spaces are known, as the layout depends on them. As tall as the screen, or the
         footer would show, then jump away. -->
    <div v-if="isWaiting" class="flex flex-col gap-5 min-h-screen" aria-busy="true">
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
        <!-- The messages alone take the row, as there is no activity block without a notification. -->
        <div class="grid grid-cols-1 lg:grid-cols-2 lg:[&>:only-child]:col-span-2 gap-7 sm:gap-5">
          <HomeMemberMessages />
          <HomeMemberActivity />
        </div>
      </div>
      <HomeMemberAnnounces :key="announcesKey" :member-profile="memberProfile" @contact-announce="openMessageTo" />
    </template>

    <!-- No band yet: most likely still looking, so the search first, once the home knows what for. -->
    <template v-else>
      <div v-if="memberProfile.isLoading" class="h-56 rounded-2xl bg-surface-100 dark:bg-surface-900 animate-pulse" aria-busy="true" />
      <HomeMemberStart
        v-else-if="isStartShown"
        :questions="questions"
        :known-city="memberProfile.data.city"
        :is-saving="memberProfile.isSaving"
        :save-failed="hasStartFailed"
        @answer="saveStart"
        @skip="skipStart"
      />
      <HomeMemberSearch v-else :start="searchStart" />
      <div class="grid grid-cols-1 lg:grid-cols-[minmax(0,1.45fr)_minmax(0,0.55fr)] gap-7 sm:gap-5">
        <HomeMemberAnnounces
          :key="announcesKey"
          :member-profile="memberProfile"
          for-search
          :has-posted="hasPosted"
          :has-just-saved="hasJustSaved"
          :limit="SEARCH_LAYOUT_ANNOUNCES"
          :columns="2"
          @contact-announce="openMessageTo"
          @post-announce="openAnnounceModal(offeredAnnounce())"
          @offer="isOfferingToPost = $event"
        />
        <div class="flex flex-col gap-7 sm:gap-5">
          <HomeMemberMessages />
          <HomeMemberActivity />
          <HomeMemberBandSpaceStrip v-if="!isPhone" />
        </div>
      </div>
      <HomeMemberMyAnnounces :announces="ownAnnounces.data ?? []" />
    </template>

    <!-- Below the fold: asked for once it comes into view, not with the rest of the page. -->
    <div v-if="!isWaiting" ref="lowerBlocks" class="flex flex-col gap-7 sm:gap-5 min-h-64">
      <div v-if="showLowerBlocks" class="grid grid-cols-1 lg:grid-cols-2 gap-7 sm:gap-5">
        <HomeMemberDiscoveries :key="discoveriesKey" />
        <HomeMemberForum />
      </div>
      <HomeMemberBandSpaceStrip v-if="showLowerBlocks && layout === MEMBER_LAYOUT_SEARCH && isPhone" />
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
      v-bind="announceProps"
      @created="reloadAnnounces"
    />
    <AddTopicModal v-if="showTopicModal" v-model:visible="showTopicModal" @created="openTopic" />
  </div>
</template>

<script setup>
import { useElementVisibility, useSessionStorage } from '@vueuse/core'
import { computed, defineAsyncComponent, nextTick, ref, useTemplateRef, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'
import musicianAnnounceApi from '../../api/announce/musician.js'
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
import HomeMemberStart from '../../components/Home/Member/HomeMemberStart.vue'
import AddDiscoverModal from '../../components/Publication/AddDiscoverModal.vue'
import { useAnnounceDraftResumer } from '../../composables/useAnnounceDraft.js'
import { useContactDraftResumer } from '../../composables/useContactDraft.js'
import { useFocusReturn } from '../../composables/useFocusReturn.js'
import { useIsPhone } from '../../composables/useIsPhone.js'
import { useMemberLayout } from '../../composables/useMemberLayout.js'
import { useMemberProfile } from '../../composables/useMemberProfile.js'
import { useResource } from '../../composables/useResource.js'
import { useInstrumentStore } from '../../store/attribute/instrument.js'
import { useVideoStore } from '../../store/publication/video.js'
import { useUserSecurityStore } from '../../store/user/security.js'
import { announceSummary } from '../../utils/homeSearch.js'
import { focusWhenLost } from '../../utils/lostFocus.js'
import {
  MEMBER_ANNOUNCES_TITLE_ID,
  MEMBER_HOME_TITLE_ID,
  MEMBER_LAYOUT_BAND,
  MEMBER_LAYOUT_SEARCH
} from '../../utils/memberHome.js'
import { hasPostedFor, searchStartFor, startQuestions } from '../../utils/memberStart.js'

/**
 * The homepage as a logged in member sees it (#1078): their band first when they have one, the
 * search first when they do not yet, or what it needs to know to search for them (#1608).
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
const instrumentStore = useInstrumentStore()
const userSecurityStore = useUserSecurityStore()
const isPhone = useIsPhone()
const { layout, isWaiting, hasFailed, load: loadLayout } = useMemberLayout()

// What the band block, which reads the band, has to say first (#1607).
const bandSentence = ref(null)

// The panel goes away once the spaces are there, and the focus with it when it was still on its heading.
async function retryLayout() {
  await loadLayout()
  await focusWhenLost(MEMBER_HOME_TITLE_ID)
}

const memberProfile = useMemberProfile()
const isSearchLayout = computed(() => layout.value === MEMBER_LAYOUT_SEARCH)
const questions = computed(() =>
  isSearchLayout.value && memberProfile.data ? startQuestions(memberProfile.data) : null
)
// For this visit only: nothing says the member will not look for a band another day.
const isStartSkipped = useSessionStorage(
  `home-start-skipped-${userSecurityStore.user?.username}`,
  false
)
const isStartShown = computed(() => questions.value !== null && !isStartSkipped.value)
const searchStart = computed(() =>
  searchStartFor(memberProfile.data, {
    isStartSkipped: questions.value !== null && isStartSkipped.value
  })
)

const hasStartFailed = ref(false)
const hasJustSaved = ref(false)

async function saveStart(answers) {
  hasStartFailed.value = false
  if (!(await memberProfile.save(answers))) {
    hasStartFailed.value = true
    return
  }
  hasJustSaved.value = true
  // The questions are gone: on to the ads they were about.
  await nextTick()
  document.getElementById(MEMBER_ANNOUNCES_TITLE_ID)?.focus()
}

async function skipStart() {
  isStartSkipped.value = true
  await focusWhenLost(MEMBER_HOME_TITLE_ID)
}

const ownAnnounces = useResource(
  async () => (await musicianAnnounceApi.getByCurrentUser()).member,
  { enabled: isSearchLayout }
)
const hasPosted = computed(() =>
  ownAnnounces.data && memberProfile.data?.criteria
    ? hasPostedFor(ownAnnounces.data, memberProfile.data.criteria)
    : null
)
const isOfferingToPost = ref(false)

const showAnnounceModal = ref(false)
// What the announce form starts from while it is open.
const announceProps = ref({})
const showTopicModal = ref(false)
const showMessageModal = ref(false)
const contactedAnnounce = ref(null)
const initialMessage = ref('')
useFocusReturn(
  () => showAnnounceModal.value || showTopicModal.value || showMessageModal.value,
  MEMBER_HOME_TITLE_ID
)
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

function openAnnounceModal(initialProps = {}) {
  announceProps.value = initialProps
  showAnnounceModal.value = true
}

// The ad of a member no band is near: the home already knows what they play, and where.
function offeredAnnounce() {
  const { criteria, city } = memberProfile.data
  return {
    initialType: 'band',
    initialInstrument:
      instrumentStore.instruments.find(({ id }) => id === criteria.instrumentId) ?? null,
    initialLocation: city
  }
}

// The form has a step that fills in the musician profile, published or not.
watch(showAnnounceModal, (isOpen) => {
  if (!isOpen) memberProfile.read({ quiet: true })
})

function reloadAnnounces() {
  announcesKey.value++
  ownAnnounces.read({ quiet: true })
}

// What a visitor wrote from the visitor home, given back after sign-in (#1306, #1305).
useAnnounceDraftResumer((initialProps) => {
  openAnnounceModal({ ...initialProps, isResumed: true })
})
useContactDraftResumer(({ announce, content }) => {
  contactedAnnounce.value = announce
  initialMessage.value = content
  showMessageModal.value = true
})
</script>
