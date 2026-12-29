<template>
  <div :class="CARD_AREA">
    <div class="flex flex-col" :class="[CARD, PHONE_SCREEN]">
      <BandChatPanel
        :band-space-id="bandSpaceId"
        :band-name="space?.name ?? ''"
        :focus-message-id="focusMessageId"
        :space="space"
        is-band-page
        :back-label="t('band_space_chat.view.back')"
        @back="goBackOr(router, dashboard)"
      />
    </div>
  </div>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import BandChatPanel from '../../components/BandSpace/Chat/BandChatPanel.vue'
import { useWholeScreenOnPhone } from '../../composables/useWholeScreenOnPhone.js'
import { BAND_SPACE_ROUTES } from '../../constants/bandSpace.js'
import { CARD, CARD_AREA, PHONE_SCREEN } from '../../constants/conversationLayout.js'
import { useBandSpaceStore } from '../../store/bandSpace/bandSpace.js'
import { goBackOr } from '../../utils/goBack.js'

const { t } = useI18n()
const route = useRoute()
const router = useRouter()
const bandSpaceStore = useBandSpaceStore()
// Read once: AppBandLayout keys <router-view> on the space id, so this view is remounted rather than
// reused when the member switches band.
const bandSpaceId = route.params.id
const dashboard = { name: BAND_SPACE_ROUTES.DASHBOARD, params: { id: bandSpaceId } }

const space = computed(() => bandSpaceStore.getById(bandSpaceId))
const focusMessageId = computed(() =>
  typeof route.query.message === 'string' ? route.query.message : null
)

useWholeScreenOnPhone()
</script>
