<template>
  <BandHome
    v-if="isCompact && bandSpaceId"
    :band-space-id="bandSpaceId"
    :members="members"
    :invitations="invitations"
  >
    <InviteCard
      v-if="isInviteOffered"
      v-model:sending="isInviting"
      :band-space-id="bandSpaceId"
      :invitations="invitations.data"
      @invited="handleInvited"
    />
  </BandHome>
  <div v-else>
    <div class="mb-6 lg:mb-8 flex items-start justify-between gap-4">
      <div>
        <h1 class="text-2xl lg:text-3xl font-semibold text-surface-900 dark:text-surface-0">
          {{ t('band_space.dashboard.title') }}
        </h1>
        <p v-if="currentSpace?.name" class="text-surface-600 dark:text-surface-400 mt-1">
          {{ currentSpace.name }}
        </p>
      </div>
      <HowToVideoLink name="band_space_overview" placement="dashboard" class="-mr-2.5" />
    </div>

    <InviteCard
      v-if="isInviteOffered"
      v-model:sending="isInviting"
      :band-space-id="bandSpaceId"
      :invitations="invitations.data"
      class="mb-6"
      @invited="handleInvited"
    />

    <div v-if="bandSpaceId" class="grid grid-cols-1 lg:grid-cols-3 gap-6">
      <div class="lg:col-span-2 flex flex-col gap-6">
        <ActivityWidget :band-space-id="bandSpaceId" />
        <AgendaWidget :band-space-id="bandSpaceId" />
      </div>
      <div class="flex flex-col gap-6">
        <MobileAppWidget />
        <TasksWidget :band-space-id="bandSpaceId" />
        <StorageWidget :band-space-id="bandSpaceId" />
        <FinanceWidget :band-space-id="bandSpaceId" />
        <!-- Loading until the roster is known too, so it never says « none » just before the card replaces it. -->
        <InvitationsWidget
          v-if="isAdmin && !isInviteOffered"
          :band-space-id="bandSpaceId"
          :invitations="invitations"
          :is-loading="invitations.isLoading || members.isLoading"
        />
      </div>
    </div>
  </div>
</template>

<script setup>
import { useMediaQuery } from '@vueuse/core'
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute } from 'vue-router'
import bandSpaceSettingsApi from '../../api/bandSpace/band-space-settings.js'
import ActivityWidget from '../../components/BandSpace/Dashboard/ActivityWidget.vue'
import AgendaWidget from '../../components/BandSpace/Dashboard/AgendaWidget.vue'
import BandHome from '../../components/BandSpace/Dashboard/BandHome.vue'
import FinanceWidget from '../../components/BandSpace/Dashboard/FinanceWidget.vue'
import InvitationsWidget from '../../components/BandSpace/Dashboard/InvitationsWidget.vue'
import InviteCard from '../../components/BandSpace/Dashboard/InviteCard.vue'
import MobileAppWidget from '../../components/BandSpace/Dashboard/MobileAppWidget.vue'
import StorageWidget from '../../components/BandSpace/Dashboard/StorageWidget.vue'
import TasksWidget from '../../components/BandSpace/Dashboard/TasksWidget.vue'
import HowToVideoLink from '../../components/HowTo/HowToVideoLink.vue'
import { useBandSpaceNavigation } from '../../composables/useBandSpaceNavigation.js'
import { useBandSpaceResource } from '../../composables/useBandSpaceResource.js'
import { COMPACT_NAV_MEDIA_QUERY } from '../../composables/useCompactMenu.js'
import { withInvitation } from '../../utils/bandSpaceInvitation.js'
import { offersInvite } from '../../utils/inviteOffer.js'

const route = useRoute()
const { t } = useI18n()
// Below lg the sidebar is hidden, so the dashboard becomes the app's band home, whose tiles open the
// modules. One layout or the other, so each only makes its own requests, bar the ones both need.
const isCompact = useMediaQuery(COMPACT_NAV_MEDIA_QUERY)
const { currentSpace, isAdmin } = useBandSpaceNavigation()

const bandSpaceId = computed(() => route.params.id || null)

// Each invitation sent signals this page too: one refetch once they are all out.
const isInviting = ref(false)
const members = useBandSpaceResource({
  bandSpaceId,
  modules: ['settings'],
  load: (id) => bandSpaceSettingsApi.getMembers(id),
  // On a laptop only the invite card needs it, which a plain member never gets.
  enabled: () => isCompact.value || isAdmin.value,
  isBusy: isInviting
})
const invitations = useBandSpaceResource({
  bandSpaceId,
  modules: ['settings'],
  load: (id) => bandSpaceSettingsApi.getInvitations(id),
  enabled: isAdmin,
  isBusy: isInviting
})

const isInviteOffered = computed(() =>
  offersInvite({
    space: currentSpace.value,
    members: members.data,
    invitations: invitations.data
  })
)

function handleInvited(invitation) {
  invitations.set(withInvitation(invitations.data, invitation))
}
</script>
