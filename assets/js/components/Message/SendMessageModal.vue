<template>
  <Dialog
    v-model:visible="visible"
    modal
    :style="{ width: '500px' }"
    :breakpoints="{ '575px': '95vw' }"
    :pt="{
      header: { class: 'pb-0 border-0' },
      content: { class: 'pt-4' }
    }"
    @hide="reset"
  >
    <template #header>
      <div class="flex items-center gap-3">
        <div class="flex items-center justify-center w-10 h-10 rounded-full bg-primary-100 dark:bg-primary-900/30">
          <i class="pi pi-envelope text-primary-600 dark:text-primary-400 text-lg" />
        </div>
        <div>
          <h2 class="text-xl font-semibold text-surface-900 dark:text-surface-0 m-0">
            {{ t('message.send_modal.title') }}
          </h2>
          <p class="text-sm text-surface-500 dark:text-surface-400 m-0">
            {{ t('message.send_modal.subtitle') }}
          </p>
        </div>
      </div>
    </template>

    <div class="flex flex-col gap-4">
      <!-- Recipient selection -->
      <div v-if="!selectedRecipient">
        <label for="message-recipient" class="sr-only">{{ t('message.send_modal.recipient') }}</label>
        <AutoComplete
          inputId="message-recipient"
          :model-value="recipient"
          :suggestions="recipientsOptions"
          :disabled="isSending"
          optionLabel="username"
          :placeholder="t('message.send_modal.recipient_placeholder')"
          fluid
          @update:model-value="writeRecipient"
          @complete="searchUsers"
        >
          <template #option="{ option }">
            <div class="flex items-center gap-3 py-1">
              <Avatar
                v-if="option.profile_picture?.small"
                :image="option.profile_picture.small"
                :pt="{ image: { alt: t('message.avatar.photo', { name: option.username }) } }"
                shape="circle"
                size="normal"
                role="img"
                :aria-label="t('message.avatar.photo', { name: option.username })"
              />
              <Avatar
                v-else
                :label="option.username.charAt(0).toUpperCase()"
                :style="getAvatarStyle(option.username)"
                shape="circle"
                size="normal"
                role="img"
                :aria-label="t('message.avatar.initial', { name: option.username })"
              />
              <div class="font-medium">{{ displayName(option) }}</div>
            </div>
          </template>
        </AutoComplete>
      </div>

      <!-- Selected recipient card -->
      <div v-else class="flex items-center gap-3 p-3 bg-gradient-to-r from-primary-50 to-primary-100/50 dark:from-primary-900/20 dark:to-primary-800/10 rounded-lg border border-primary-200 dark:border-primary-800">
        <Avatar
          v-if="selectedRecipient.profile_picture?.small && !selectedRecipient.deletion_datetime"
          :image="selectedRecipient.profile_picture.small"
          :pt="{ image: { alt: t('message.avatar.photo', { name: displayName(selectedRecipient) }) } }"
          shape="circle"
          size="large"
          role="img"
          :aria-label="t('message.avatar.photo', { name: displayName(selectedRecipient) })"
        />
        <Avatar
          v-else
          :label="displayName(selectedRecipient).charAt(0).toUpperCase()"
          :style="getAvatarStyle(selectedRecipient.username)"
          shape="circle"
          size="large"
          role="img"
          :aria-label="t('message.avatar.initial', { name: displayName(selectedRecipient) })"
        />
        <div class="flex-1">
          <div class="font-semibold text-surface-900 dark:text-surface-0">{{ displayName(selectedRecipient) }}</div>
          <div v-if="announceSummary" class="text-sm text-surface-700 dark:text-surface-200">
            {{ t('message.send_modal.about_announce', { announce: announceSummary }) }}
          </div>
        </div>
        <i class="pi pi-check-circle text-primary-500 text-xl" />
      </div>

      <!-- Message input -->
      <Textarea
        :model-value="content"
        :aria-label="t('message.send_modal.content_aria_label')"
        :disabled="isSending"
        rows="5"
        fluid
        :placeholder="t('message.send_modal.content_placeholder')"
        @update:model-value="writeContent"
      />

      <!-- Error message -->
      <Message v-if="errorMessage" severity="error" :closable="false">
        {{ errorMessage }}
      </Message>
    </div>

    <template #footer>
      <div class="flex justify-end gap-2 w-full">
        <Button
          :label="t('message.send_modal.cancel')"
          severity="secondary"
          text
          @click="forgetAndClose"
        />
        <Button
          :label="t('message.send_modal.send')"
          icon="pi pi-send"
          :loading="isSending"
          :disabled="!canSend"
          class="px-5"
          @click="sendMessage"
        />
      </div>
    </template>
  </Dialog>
</template>

<script setup>
import { useDebounceFn } from '@vueuse/core'
import AutoComplete from 'primevue/autocomplete'
import Avatar from 'primevue/avatar'
import Button from 'primevue/button'
import Dialog from 'primevue/dialog'
import Message from 'primevue/message'
import Textarea from 'primevue/textarea'
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import userSearchApi from '../../api/search/user.js'
import { useSendMessage } from '../../composables/useSendMessage.js'
import { displayName } from '../../helper/user/displayName.js'
import { useUserSecurityStore } from '../../store/user/security.js'
import { getAvatarStyle } from '../../utils/avatar.js'
import { unsentMessages } from '../../utils/unsentMessages.js'

const props = defineProps({
  selectedRecipient: {
    type: Object,
    default: null
  },
  // What the message is sent from (#998), passed to the API as is: `{ musicianAnnounceId }` or
  // `{ fromTeacherProfile: true }`. Only meaningful with a selectedRecipient, whose announce it is.
  contactOrigin: {
    type: Object,
    default: null
  },
  /** The announce the message is about, in one line. */
  announceSummary: {
    type: String,
    default: null
  },
  /** A message written before signing in (#1306), back in the box when it opens. */
  initialContent: {
    type: String,
    default: ''
  }
})

// `sign-in-required` carries what a visitor wrote when they click « Envoyer »: nothing is sent for them.
const emit = defineEmits(['sign-in-required'])
const visible = defineModel('visible', { type: Boolean, default: false })

const { t } = useI18n()
const userSecurityStore = useUserSecurityStore()

const recipient = ref(null)
const content = ref('')
const recipientsOptions = ref([])
const { isSending, errorMessage, send, resetError } = useSendMessage()

const isRecipientDeleted = computed(() => {
  const target = props.selectedRecipient || recipient.value
  return !!target?.deletion_datetime
})

// Not while the session is checked: a visitor's click would reach the API, and its 401 would lose the message.
const canSend = computed(() => {
  const hasRecipient = props.selectedRecipient || recipient.value
  return (
    !userSecurityStore.isAuthenticatedLoading &&
    content.value.trim().length > 0 &&
    hasRecipient &&
    !isSending.value &&
    !isRecipientDeleted.value
  )
})

// Nobody for the inbox, whose recipient is picked in the box: it has one unsent message, whoever that is for.
const unsentKey = computed(() => [props.selectedRecipient?.id ?? null, props.contactOrigin])

// Kept as it is typed rather than on closing: some pages unmount the dialog at once, with no closing event.
function keepUnsent() {
  unsentMessages.keep(unsentKey.value, { recipient: recipient.value, content: content.value })
}

function writeContent(text) {
  content.value = text
  keepUnsent()
}

function writeRecipient(picked) {
  recipient.value = picked
  keepUnsent()
}

function forgetAndClose() {
  unsentMessages.forget(unsentKey.value)
  visible.value = false
}

watch(
  () => props.selectedRecipient,
  (newVal) => {
    recipient.value = newVal
  },
  { immediate: true }
)

watch(
  visible,
  (isVisible) => {
    if (!isVisible) return
    const unsent = unsentMessages.read(unsentKey.value)
    if (!props.selectedRecipient) recipient.value = unsent?.recipient ?? null
    writeContent(unsent?.content ?? props.initialContent)
  },
  { immediate: true }
)

const debouncedSearch = useDebounceFn(async (query) => {
  try {
    recipientsOptions.value = await userSearchApi.searchUsers(query)
  } catch (e) {
    console.error('Failed to search users:', e)
    recipientsOptions.value = []
  }
}, 300)

function searchUsers(event) {
  const query = event.query
  if (query.length >= 3) {
    debouncedSearch(query)
  }
}

async function sendMessage() {
  if (!canSend.value) return
  const targetRecipient = props.selectedRecipient || recipient.value
  if (!userSecurityStore.isAuthenticatedLoading && !userSecurityStore.isAuthenticated) {
    emit('sign-in-required', { content: content.value })
    return
  }

  // Forgotten before it leaves, not after: the box can be closed and reopened while the message is on its way.
  const sentKey = unsentKey.value
  const sentMessage = { recipient: recipient.value, content: content.value }
  unsentMessages.forget(sentKey)
  const sent = await send({
    recipientId: targetRecipient.id,
    content: sentMessage.content,
    contactOrigin: props.selectedRecipient ? props.contactOrigin : null
  })
  if (sent) visible.value = false
  // A session that expired on this very request has just cleared everything.
  else if (userSecurityStore.isAuthenticated) unsentMessages.keep(sentKey, sentMessage)
}

function reset() {
  content.value = ''
  recipient.value = null
  recipientsOptions.value = []
  resetError()
}
</script>
