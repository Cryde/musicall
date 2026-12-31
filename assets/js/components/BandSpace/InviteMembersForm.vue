<template>
  <div>
    <form ref="form" @submit.prevent="handleSubmit" class="flex gap-2 md:gap-3">
      <InputText
        ref="field"
        v-model="typed"
        :placeholder="t('band_space.members.invite_placeholder')"
        :aria-label="t('band_space.members.invite_placeholder')"
        class="min-w-0 flex-1 max-md:!text-[0.9375rem]"
        :readonly="isSending"
        :autofocus="autofocus"
      />
      <BusyButton
        type="submit"
        :label="t('band_space.members.invite')"
        icon="pi pi-send"
        :busy="isSending"
        :disabled="parseInvitees(typed).length === 0"
      />
    </form>
    <div aria-live="polite" class="[overflow-wrap:anywhere]">
      <small v-for="invitee in sent" :key="invitee" class="text-green-600 mt-2 block">
        {{ t('band_space.members.invite_sent', { target: invitee }) }}
      </small>
      <small v-for="{ invitee, reason } in refused" :key="invitee" class="text-red-500 mt-2 block">
        {{ t('band_space.members.invite_refused', { target: invitee, reason }) }}
      </small>
    </div>
  </div>
</template>

<script setup>
import InputText from 'primevue/inputtext'
import { onBeforeUnmount, ref, useTemplateRef } from 'vue'
import { useI18n } from 'vue-i18n'
import bandSpaceSettingsApi from '../../api/bandSpace/band-space-settings.js'
import { parseInvitees, sendInvitations } from '../../utils/sendInvitations.js'
import BusyButton from '../Global/BusyButton.vue'

/**
 * Invites one or more people to a space, by email or username. Admin only server side, so the host shows it
 * to an admin. What was refused stays in the field, to correct or send again.
 */
const props = defineProps({
  bandSpaceId: { type: String, required: true },
  /** Keeps every invitation sent on screen, for a host with no list of invitations of its own. */
  keepSent: { type: Boolean, default: false },
  /** A dialog opened on this form would otherwise focus its close button. */
  autofocus: { type: Boolean, default: false }
})

const emit = defineEmits(['invited'])

/** True while invitations are going out, for a host that must not close meanwhile. */
const isSending = defineModel('sending', { type: Boolean, default: false })

const { t } = useI18n()

const form = useTemplateRef('form')
const field = useTemplateRef('field')
const typed = ref('')
const sent = ref([])
const refused = ref([])

async function handleSubmit() {
  if (isSending.value) return
  if (!props.keepSent) sent.value = []
  refused.value = []
  isSending.value = true

  const outcome = await sendInvitations(typed.value, inviteOne, {
    limitReachedReason: t('band_space.members.invite_limit_reached'),
    failedReason: t('errors.generic')
  })

  sent.value = [...sent.value, ...outcome.sent]
  refused.value = outcome.refused
  typed.value = outcome.left
  isSending.value = false
  // An empty field turns the button off, which would lose a keyboard's place. A finger's is left alone, or the
  // keyboard of the phone would cover the answer.
  if (typed.value === '' && form.value?.querySelector('button:focus-visible')) focus()
}

// Taken away while sending, by an admin demoted for instance: once unmounted, its events no longer reach the host,
// which would stay blocked.
onBeforeUnmount(() => {
  isSending.value = false
})

async function inviteOne(invitee) {
  const invitation = await bandSpaceSettingsApi.createInvitation(props.bandSpaceId, invitee)
  emit('invited', invitation)
}

function focus() {
  field.value?.$el.focus()
}

defineExpose({ focus })
</script>
