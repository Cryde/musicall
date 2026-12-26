<template>
  <section class="flex flex-col gap-3 sm:gap-5" aria-labelledby="home-member-announces-title">
    <!-- On a phone the header becomes a grid: the title and its link on the first line, the filters on
         a second line that scrolls sideways. From sm the filters' wrapper dissolves back into the row. -->
    <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-3 max-sm:grid max-sm:grid-cols-[minmax(0,1fr)_auto] max-sm:items-baseline max-sm:gap-y-2">
      <div class="flex flex-wrap items-center gap-3 max-sm:contents">
        <h2 id="home-member-announces-title" tabindex="-1" class="m-0 text-[17px] sm:text-2xl font-semibold text-surface-900 dark:text-surface-0 max-sm:col-start-1 max-sm:row-start-1">
          {{ title }}
        </h2>
        <div
          v-if="criteria || (city && !isChangingCity)"
          class="flex items-center gap-3 sm:contents max-sm:col-span-2 max-sm:row-start-2 max-sm:-mx-6 max-sm:gap-2 max-sm:overflow-x-auto max-sm:px-6 max-sm:py-1 [scrollbar-width:none] [&::-webkit-scrollbar]:hidden"
        >
          <router-link
            v-if="criteria"
            :to="ownProfileRoute"
            :class="CHIP"
            :aria-label="t('home.member.announces.criteria_aria_label', { instrument: criteria.instrumentName })"
          >
            {{ t('home.member.announces.criteria', { instrument: criteria.instrumentName }) }}
          </router-link>
          <button
            v-if="city && !isChangingCity"
            type="button"
            :class="[CHIP, 'cursor-pointer']"
            :aria-label="t('home.member.announces.city_aria_label', { city: city.name })"
            @click="isChangingCity = true"
          >
            <i class="pi pi-map-marker text-xs" aria-hidden="true" />
            {{ t('home.member.announces.city', { city: city.name }) }}
          </button>
        </div>
      </div>
      <router-link :to="allAnnouncesRoute" class="inline-flex shrink-0 items-center gap-1.5 font-semibold text-primary hover:underline max-sm:col-start-2 max-sm:row-start-1 max-sm:text-sm">
        {{ t('home.member.announces.see_all') }}
        <i class="pi pi-arrow-right text-sm max-sm:text-xs" aria-hidden="true" />
      </router-link>
    </div>

    <HomeMemberCityPrompt
      v-if="asksCity"
      :current-city="isChangingCity ? city : null"
      :cancellable="isChangingCity"
      @saved="handleCitySaved"
      @cancel="isChangingCity = false"
    />

    <i18n-t
      v-if="hasAnswered && !criteria"
      keypath="home.member.announces.profile_nudge"
      tag="p"
      class="m-0 text-surface-700 dark:text-surface-300"
    >
      <template #link>
        <router-link :to="ownProfileRoute" class="font-semibold text-primary hover:underline">{{ t('home.member.announces.profile_link') }}</router-link>
      </template>
    </i18n-t>

    <p v-if="isNobodyNearby" class="m-0 font-semibold text-surface-900 dark:text-surface-0">
      {{ noAnnounceNearbyText(city.name) }}
    </p>

    <HomeLoadError v-if="results.failed" :message="t('home.announces.load_error')" heading-id="home-member-announces-title" @retry="results.read()" />

    <!-- A phone gets lines rather than cards, as on the visitor's homepage. -->
    <HomePhoneList
      v-else-if="isPhone"
      :is-loading="results.isLoading"
      :is-empty="announces.length === 0"
      :placeholders="phoneCount"
      :empty-text="t('home.member.announces.empty')"
    >
      <li v-for="announce in phoneAnnounces" :key="announce.id">
        <HomeAnnounceRow :announce="announce" @contact="$emit('contact-announce', $event)" />
      </li>
    </HomePhoneList>

    <div v-else :class="['grid grid-cols-1 md:grid-cols-2 gap-4', columns === 3 && 'lg:grid-cols-3']" :aria-busy="results.isLoading">
      <template v-if="results.isLoading">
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
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import musicianAnnounceApi from '../../../api/announce/musician.js'
import searchApi from '../../../api/search/musician.js'
import musicianProfileApi from '../../../api/user/musicianProfile.js'
import profileApi from '../../../api/user/profile.js'
import { useIsPhone } from '../../../composables/useIsPhone.js'
import { useResource } from '../../../composables/useResource.js'
import { useUserSecurityStore } from '../../../store/user/security.js'
import { areAllFar } from '../../../utils/announceDistance.js'
import { LOOKING_FOR_BAND, musicianSearchRoute } from '../../../utils/homeSearch.js'
import {
  announceCriteriaFor,
  announcesToShow,
  memberAnnouncesTitle
} from '../../../utils/memberHome.js'
import { noAnnounceNearbyText } from '../../../utils/nobodyNearby.js'
import { nullWhenMissing } from '../../../utils/nullWhenMissing.js'
import { profileCity } from '../../../utils/profileLocation.js'
import AnnounceCardSkeleton from '../../Skeleton/AnnounceCardSkeleton.vue'
import HomeAnnounceCard from '../HomeAnnounceCard.vue'
import HomeAnnounceRow from '../HomeAnnounceRow.vue'
import HomeLoadError from '../HomeLoadError.vue'
import HomePhoneList from '../HomePhoneList.vue'
import HomeMemberCityPrompt from './HomeMemberCityPrompt.vue'

/**
 * « Annonces pour toi » (#1078): the bands looking for the member's instrument, the nearest first
 * when their profile has a city, which the block asks for otherwise (#1079). Without an instrument,
 * every announce near that city, or the latest ones, and a nudge to fill in a musician profile.
 */
const CHIP =
  'inline-flex shrink-0 items-center gap-1.5 whitespace-nowrap rounded-full bg-primary-100 dark:bg-primary-400/15 px-3 py-1 text-sm text-primary-800 dark:text-primary-200 hover:underline'

// Five lines at most on a phone, where the search layout's six cards were two screens tall.
const PHONE_ANNOUNCES = 5

const props = defineProps({
  /** Three next to the band, more when the search is what the page is about. */
  limit: { type: Number, default: 3 },
  /** Per row on a wide screen: two when the block shares its row with the messages. */
  columns: { type: Number, default: 3 }
})

defineEmits(['contact-announce'])

const { t } = useI18n()
const userSecurityStore = useUserSecurityStore()
const isPhone = useIsPhone()

const criteria = ref(null)
const city = ref(null)
const isChangingCity = ref(false)
const results = useResource(loadAnnounces)
const announces = computed(() => results.data ?? [])
// A failure asks nothing: the member may well have a city and an instrument.
const hasAnswered = computed(() => !results.isLoading && !results.failed)
// Never while the list loads: two cities saved in a row would answer in any order.
const asksCity = computed(() =>
  isChangingCity.value ? !results.isLoading : hasAnswered.value && !city.value
)
const isNobodyNearby = computed(() => areAllFar(announces.value))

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

async function loadAnnounces() {
  const [musicianProfile, profile] = await Promise.all([
    // None yet for a member who never filled it in.
    nullWhenMissing(musicianProfileApi.getMyMusicianProfile()),
    profileApi.getMyProfile()
  ])
  criteria.value = announceCriteriaFor(musicianProfile)
  city.value = profileCity(profile)
  return criteria.value || city.value ? loadMatching() : loadLatest()
}

function handleCitySaved(savedCity) {
  city.value = savedCity
  isChangingCity.value = false
  return results.read()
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
