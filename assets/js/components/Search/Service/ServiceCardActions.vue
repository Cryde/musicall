<template>
  <div class="flex gap-2 mt-auto pt-3 md:pt-4">
    <router-link
      :to="pageRoute"
      :aria-label="t('search.service.view_page_aria', { name: result.name })"
      class="flex-1 inline-flex items-center justify-center gap-2 py-2.5 rounded-xl bg-surface-100 dark:bg-surface-800 max-md:bg-transparent max-md:border max-md:border-surface-300 max-md:dark:border-surface-600 text-surface-600 dark:text-surface-300 text-sm font-medium transition-all hover:bg-surface-200 dark:hover:bg-surface-700"
    >
      <i class="pi pi-id-card" aria-hidden="true" />{{ t('search.service.view_page') }}
    </router-link>
    <button
      v-if="!isOwn"
      type="button"
      :aria-label="t('search.service.contact_aria', { name: result.name })"
      class="flex-1 inline-flex items-center justify-center gap-2 py-2.5 rounded-xl bg-primary text-primary-contrast text-sm font-medium transition-all hover:bg-primary-emphasis cursor-pointer"
      @click="showMessageModal = true"
    >
      <i class="pi pi-envelope" aria-hidden="true" />{{ t('search.service.contact') }}
    </button>
  </div>

  <SendMessageModal
    v-if="showMessageModal"
    v-model:visible="showMessageModal"
    :selected-recipient="recipient"
    :contact-origin="contactOrigin"
    @sign-in-required="handleSignInRequired"
  />
  <AuthRequiredModal
    v-if="showAuthModal"
    v-model:visible="showAuthModal"
    variant="contact"
    :musician-name="result.name"
    :message="authModalMessage"
    :return-path="returnPath"
  />
</template>

<script setup>
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'
import { useKeepProfileContactDraft } from '../../../composables/useContactDraft.js'
import { useUserSecurityStore } from '../../../store/user/security.js'
import AuthRequiredModal from '../../Auth/AuthRequiredModal.vue'
import SendMessageModal from '../../Message/SendMessageModal.vue'

/**
 * « Voir la page » and « Contacter » under a pro card (#1456). A visitor's message is kept, and signing in leads to
 * the member's page, which offers it back like its own « Contacter » does.
 */
const props = defineProps({
  /** A search result: `user_id`, `username`, `name`, `profile_picture_url`. */
  result: { type: Object, required: true },
  /** The member's page for this kind. */
  pageRoute: { type: Object, required: true },
  /** What the message is sent from, as the member's page sends it. */
  contactOrigin: { type: Object, required: true }
})

const { t } = useI18n()
const router = useRouter()
const userSecurityStore = useUserSecurityStore()
const keepProfileContactDraft = useKeepProfileContactDraft()

const showMessageModal = ref(false)
const showAuthModal = ref(false)
const authModalMessage = ref('')

// The token's username: known at once, where the profile comes after the first page.
const isOwn = computed(() => userSecurityStore.user?.username === props.result.username)
// The member as the message box reads a recipient and the kept draft reads a profile.
const recipient = computed(() => ({
  id: props.result.user_id,
  user_id: props.result.user_id,
  username: props.result.username,
  display_name: props.result.name,
  profile_picture: props.result.profile_picture_url
    ? { small: props.result.profile_picture_url }
    : null
}))
const returnPath = computed(() => router.resolve(props.pageRoute).fullPath)

function handleSignInRequired({ content }) {
  authModalMessage.value = keepProfileContactDraft({
    profile: recipient.value,
    content,
    route: returnPath.value
  })
  showAuthModal.value = true
}
</script>
