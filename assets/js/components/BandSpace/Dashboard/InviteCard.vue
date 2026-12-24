<template>
  <section
    class="flex flex-col gap-3 rounded-2xl bg-surface-0 p-4 lg:p-6 dark:bg-surface-900"
    :aria-labelledby="titleId"
  >
    <h2 :id="titleId" class="m-0 flex items-center gap-2 text-base font-semibold text-surface-900 lg:text-lg dark:text-surface-0">
      <i class="pi pi-user-plus text-xl text-primary" aria-hidden="true" />
      {{ t('band_space.alone.title') }}
    </h2>
    <p class="m-0 text-sm leading-relaxed text-surface-600 [overflow-wrap:anywhere] dark:text-surface-300">
      {{ t('band_space.alone.text') }}
      {{ invitations.length > 0 ? pendingInvitationsSentence(invitations) : t('band_space.alone.how') }}
    </p>
    <InviteMembersForm
      v-model:sending="isSending"
      :band-space-id="bandSpaceId"
      class="max-w-xl"
      @invited="emit('invited', $event)"
    />
  </section>
</template>

<script setup>
import { useId } from 'vue'
import { useI18n } from 'vue-i18n'
import { pendingInvitationsSentence } from '../../../utils/bandSpaceInvitation.js'
import InviteMembersForm from '../InviteMembersForm.vue'

/** First on the dashboard of an admin alone in the space (#1564); `offersInvite` decides when. */
defineProps({
  bandSpaceId: { type: String, required: true },
  /** The pending ones: who is expected. */
  invitations: { type: Array, required: true }
})

const emit = defineEmits(['invited'])

const isSending = defineModel('sending', { type: Boolean, default: false })

const { t } = useI18n()
const titleId = useId()
</script>
