<template>
  <section class="flex flex-col gap-3 sm:gap-5" :aria-labelledby="MEMBER_ANNOUNCES_TITLE_ID">
    <!-- On a phone the header becomes a grid: the title and its link on the first line, the filters on
         a second line that scrolls sideways. From sm the filters' wrapper dissolves back into the row. -->
    <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-3 max-sm:grid max-sm:grid-cols-[minmax(0,1fr)_auto] max-sm:items-baseline max-sm:gap-y-2">
      <div class="flex flex-wrap items-center gap-3 max-sm:contents">
        <h2 :id="MEMBER_ANNOUNCES_TITLE_ID" tabindex="-1" :class="['m-0 outline-none text-[17px] sm:text-2xl font-semibold text-surface-900 dark:text-surface-0 max-sm:col-start-1 max-sm:row-start-1', !isTitleKnown && 'opacity-0']">
          {{ title }}
        </h2>
        <div
          v-if="criteria || (city && !isChangingCity)"
          class="flex items-center gap-3 sm:contents max-sm:col-span-2 max-sm:row-start-2 max-sm:-mx-6 max-sm:gap-2 max-sm:overflow-x-auto max-sm:px-6 max-sm:-my-1 max-sm:py-2 [scrollbar-width:none] [&::-webkit-scrollbar]:hidden"
        >
          <router-link
            v-if="criteria"
            :to="ownProfileRoute"
            :class="CHIP"
            :aria-label="t('home.member.announces.criteria_aria_label', { instrument: criteria.instrumentName })"
          >
            {{ isPhone ? t('home.member.announces.criteria_short', { instrument: criteria.instrumentName }) : t('home.member.announces.criteria', { instrument: criteria.instrumentName }) }}
          </router-link>
          <button
            v-if="city && !isChangingCity"
            :id="CITY_CHIP_ID"
            type="button"
            :class="[CHIP, 'cursor-pointer']"
            :aria-label="t('home.member.announces.city_aria_label', { city: city.name })"
            @click="changeCity"
          >
            <i class="pi pi-map-marker text-xs" aria-hidden="true" />
            {{ isPhone ? t('home.member.announces.city_short', { city: city.name }) : t('home.member.announces.city', { city: city.name }) }}
          </button>
        </div>
      </div>
      <router-link :to="allAnnouncesRoute" :class="['inline-flex shrink-0 items-center gap-1.5 font-semibold text-primary hover:underline max-sm:col-start-2 max-sm:row-start-1 max-sm:-my-3 max-sm:min-h-11 max-sm:text-sm', !isTitleKnown && 'invisible']">
        {{ criteria || city ? t('home.member.announces.see_more') : t('home.member.announces.see_all') }}
        <i class="pi pi-arrow-right text-sm max-sm:text-xs" aria-hidden="true" />
      </router-link>
    </div>

    <HomeMemberCityPrompt
      v-if="asksCity"
      :current-city="isChangingCity ? city : null"
      :cancellable="isChangingCity"
      :is-saving="memberProfile.isSaving"
      :save-failed="hasCityFailed"
      @answer="saveCity"
      @cancel="keepCity"
    />

    <i18n-t
      v-if="!forSearch && hasAnswered && !criteria"
      keypath="home.member.announces.profile_nudge"
      tag="p"
      class="m-0 text-surface-700 dark:text-surface-300"
    >
      <template #link>
        <router-link :to="ownProfileRoute" class="font-semibold text-primary hover:underline">{{ t('home.member.announces.profile_link') }}</router-link>
      </template>
    </i18n-t>

    <div v-if="offersToPost" class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 rounded-2xl border border-surface-200 dark:border-surface-700 bg-surface-0 dark:bg-surface-900 p-5">
      <div class="flex flex-col gap-1">
        <p class="m-0 font-semibold text-surface-900 dark:text-surface-0">{{ noAnnounceNearbyText(city.name) }}</p>
        <p class="m-0 text-sm text-surface-700 dark:text-surface-300">
          {{ t('home.member.announces.offer', { instrument: criteria.instrumentName.toLocaleLowerCase() }) }}
        </p>
      </div>
      <Button :label="t('home.member.post_announce')" icon="pi pi-plus" severity="info" class="shrink-0" @click="$emit('post-announce')" />
    </div>
    <p v-else-if="isNobodyNearby" class="m-0 text-surface-900 dark:text-surface-0">
      {{ noAnnounceNearbyText(city.name) }}
    </p>
    <p v-else-if="hasJustSaved && hasAnswered && announces.length > 0" role="status" class="m-0 text-surface-900 dark:text-surface-0">
      <i class="pi pi-check-circle mr-2 text-teal-700 dark:text-teal-300" aria-hidden="true" />{{ t('home.member.announces.just_saved') }}
    </p>

    <h3 v-if="isNobodyNearby" class="m-0 text-base sm:text-lg font-semibold text-surface-900 dark:text-surface-0">
      {{ t('home.member.announces.further') }}
    </h3>

    <HomeLoadError v-if="hasFailed" :message="t('home.announces.load_error')" :heading-id="MEMBER_ANNOUNCES_TITLE_ID" @retry="retry" />

    <!-- A phone gets lines rather than cards, as on the visitor's homepage. -->
    <HomePhoneList
      v-else-if="isPhone && isListShown"
      :is-loading="isLoading"
      :is-empty="announces.length === 0"
      :placeholders="phoneCount"
      :empty-text="t('home.member.announces.empty')"
    >
      <li v-for="announce in phoneAnnounces" :key="announce.id">
        <HomeAnnounceRow :announce="announce" @contact="$emit('contact-announce', $event)" />
      </li>
    </HomePhoneList>

    <div v-else-if="isListShown" :class="['grid grid-cols-1 md:grid-cols-2 gap-4', columns === 3 && 'lg:grid-cols-3']" :aria-busy="isLoading">
      <template v-if="isLoading">
        <AnnounceCardSkeleton v-for="i in limit" :key="i" />
      </template>
      <template v-else-if="announces.length > 0">
        <HomeAnnounceCard
          v-for="announce in announces"
          :key="announce.id"
          :announce="announce"
          @contact="$emit('contact-announce', $event)"
        />
      </template>
      <p v-else class="col-span-full m-0 py-8 text-center text-surface-600 dark:text-surface-300">
        {{ t('home.member.announces.empty') }}
      </p>
    </div>
  </section>
</template>

<script setup>
import Button from 'primevue/button'
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import musicianAnnounceApi from '../../../api/announce/musician.js'
import searchApi from '../../../api/search/musician.js'
import { useIsPhone } from '../../../composables/useIsPhone.js'
import { useResource } from '../../../composables/useResource.js'
import { useUserSecurityStore } from '../../../store/user/security.js'
import { areAllFar } from '../../../utils/announceDistance.js'
import { LOOKING_FOR_BAND, musicianSearchRoute } from '../../../utils/homeSearch.js'
import { focusWhenLost } from '../../../utils/lostFocus.js'
import {
  announcesToShow,
  MEMBER_ANNOUNCES_TITLE_ID,
  memberAnnouncesTitle
} from '../../../utils/memberHome.js'
import { noAnnounceNearbyText } from '../../../utils/nobodyNearby.js'
import AnnounceCardSkeleton from '../../Skeleton/AnnounceCardSkeleton.vue'
import HomeAnnounceCard from '../HomeAnnounceCard.vue'
import HomeAnnounceRow from '../HomeAnnounceRow.vue'
import HomeLoadError from '../HomeLoadError.vue'
import HomePhoneList from '../HomePhoneList.vue'
import HomeMemberCityPrompt from './HomeMemberCityPrompt.vue'

/**
 * « Annonces pour toi » (#1078): the bands looking for the member's instrument, the nearest first
 * when their profile has a city. Without an instrument, every announce near that city, or the latest
 * ones. What is missing is asked for here (#1079), unless the page does it above (`forSearch`).
 */
const CITY_CHIP_ID = 'home-member-city-chip'
// The part outside the chip only widens what a finger can press.
const CHIP =
  'relative after:absolute after:inset-x-0 after:-inset-y-2 inline-flex shrink-0 items-center gap-1.5 whitespace-nowrap rounded-full bg-primary-100 dark:bg-primary-400/15 px-3 py-1 text-sm text-primary-800 dark:text-primary-200 hover:underline'

// Five lines at most on a phone, where the search layout's six cards were two screens tall.
const PHONE_ANNOUNCES = 5

const props = defineProps({
  /** The page's `useMemberProfile()`. */
  memberProfile: { type: Object, required: true },
  /**
   * For a member without a band (#1608): the page asks for their instrument and city itself, and with
   * nobody nearby the block offers to post an ad of their own.
   */
  forSearch: { type: Boolean, default: false },
  /** Whether they already have an ad out for this instrument, null while that is not known. */
  hasPosted: { type: Boolean, default: null },
  /** Whether they just answered the page's questions, which these ads are the answer to. */
  hasJustSaved: { type: Boolean, default: false },
  /** Three next to the band, more when the search is what the page is about. */
  limit: { type: Number, default: 3 },
  /** Per row on a wide screen: two when the block shares its row with the messages. */
  columns: { type: Number, default: 3 }
})

const emit = defineEmits(['contact-announce', 'post-announce', 'offer'])

const { t } = useI18n()
const userSecurityStore = useUserSecurityStore()
const isPhone = useIsPhone()

const criteria = computed(() => props.memberProfile.data?.criteria ?? null)
const city = computed(() => props.memberProfile.data?.city ?? null)
const isChangingCity = ref(false)
const hasCityFailed = ref(false)

const results = useResource(
  () => (criteria.value || city.value ? loadMatching() : loadLatest()),
  // Not before the profile, which says what to search for.
  { enabled: () => props.memberProfile.data !== null }
)
watch(
  () => props.memberProfile.data,
  (profile, previous) => {
    // The first one is what `enabled` waits for.
    if (profile && previous) results.read()
  }
)

const isLoading = computed(() => props.memberProfile.isLoading || results.isLoading)
const hasFailed = computed(() => props.memberProfile.failed || results.failed)
const announces = computed(() => results.data ?? [])
// A failure asks nothing: the member may well have a city and an instrument.
const hasAnswered = computed(() => !isLoading.value && !hasFailed.value)
// Never while the list loads: two cities saved in a row would answer in any order.
const asksCity = computed(() =>
  isChangingCity.value ? !isLoading.value : !props.forSearch && hasAnswered.value && !city.value
)
const isNobodyNearby = computed(() => areAllFar(announces.value))
const offersToPost = computed(
  () =>
    props.forSearch &&
    hasAnswered.value &&
    criteria.value !== null &&
    city.value !== null &&
    (isNobodyNearby.value || announces.value.length === 0) &&
    props.hasPosted === false
)
watch(offersToPost, (isOffering) => emit('offer', isOffering), { immediate: true })
// The offer already says there is nothing, when there is nothing at all.
const isListShown = computed(() => !offersToPost.value || announces.value.length > 0)

// Until the profile says what the ads are searched on, the title and its link could only change at once. The title is
// transparent rather than hidden, as it takes the focus on a retry.
const isTitleKnown = computed(() => props.memberProfile.data !== null || hasFailed.value)
const title = computed(() =>
  memberAnnouncesTitle({
    criteria: criteria.value,
    city: city.value,
    isNobodyNearby: isNobodyNearby.value
  })
)

const phoneCount = computed(() => Math.min(props.limit, PHONE_ANNOUNCES))
const phoneAnnounces = computed(() => announces.value.slice(0, phoneCount.value))

// Instruments are edited on the member's profile, which also creates the musician profile (#1317).
const ownProfileRoute = computed(() => ({
  name: 'app_user_public_profile',
  params: { username: userSecurityStore.user?.username }
}))
const allAnnouncesRoute = computed(() => {
  if (criteria.value) {
    return musicianSearchRoute({
      lookingFor: LOOKING_FOR_BAND,
      instrument: { id: criteria.value.instrumentId },
      city: city.value
    })
  }
  if (!city.value) return { name: 'app_search_musician' }
  const { name, latitude, longitude } = city.value
  return {
    name: 'app_search_musician',
    query: { lat: String(latitude), lng: String(longitude), location: name }
  }
})

function retry() {
  return props.memberProfile.failed ? props.memberProfile.read() : results.read()
}

function changeCity() {
  hasCityFailed.value = false
  isChangingCity.value = true
}

async function keepCity() {
  isChangingCity.value = false
  await focusWhenLost(CITY_CHIP_ID)
}

async function saveCity(pickedCity) {
  hasCityFailed.value = false
  if (!(await props.memberProfile.save({ city: pickedCity }))) {
    hasCityFailed.value = true
    return
  }
  isChangingCity.value = false
  await focusWhenLost(MEMBER_ANNOUNCES_TITLE_ID)
}

// Every kind of announce near the member when their musician profile names no instrument.
async function loadMatching() {
  // Flagged as a landing list: the home asking on the member's behalf is not a search they ran (#1075).
  // The search sorts by distance from the city, it does not bound it.
  const data = await searchApi.searchAnnounces({
    type: criteria.value?.type ?? null,
    instrument: criteria.value?.instrumentId ?? null,
    latitude: city.value?.latitude ?? null,
    longitude: city.value?.longitude ?? null,
    location: city.value?.name ?? null,
    landing: true,
    page: 1
  })
  return announcesToShow(data.member, props.limit)
}

async function loadLatest() {
  const { member } = await musicianAnnounceApi.getLastAnnounces()
  return member.slice(0, props.limit)
}
</script>
