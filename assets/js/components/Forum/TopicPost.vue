<template>
  <Card :id="`post-${post.id}`" class="mb-4">
    <template #content>
      <div class="flex flex-col md:flex-row gap-4">
        <div class="flex md:flex-col items-center gap-3 md:w-24 shrink-0">
          <Avatar
            v-if="post.creator.profile_picture?.small && !post.creator.deletion_datetime"
            :image="post.creator.profile_picture.small"
            :pt="{ image: { alt: t('forum.post.creator_photo', { name: creatorName }) } }"
            size="large"
            shape="circle"
            role="img"
            :aria-label="t('forum.post.creator_photo', { name: creatorName })"
          />
          <Avatar
            v-else
            :label="creatorName.charAt(0).toUpperCase()"
            :style="getAvatarStyle(post.creator.username)"
            size="large"
            shape="circle"
            role="img"
            :aria-label="t('forum.post.creator_avatar', { name: creatorName })"
          />
          <UserName
            v-if="!post.creator.deletion_datetime"
            :username="post.creator.username"
            :display-name="creatorName"
            :to="{ name: 'app_user_public_profile', params: { username: post.creator.username } }"
            class="font-medium text-sm hover:text-primary transition-colors"
            :aria-label="
              creatorHandle
                ? t('forum.post.view_profile_with_handle', { name: creatorName, handle: creatorHandle })
                : t('forum.post.view_profile', { name: creatorName })
            "
          />
          <span v-else class="font-medium text-sm text-surface-500">{{ creatorName }}</span>
          <Button
            v-if="canContact && !post.creator.deletion_datetime"
            icon="pi pi-envelope"
            size="small"
            severity="secondary"
            text
            rounded
            v-tooltip.bottom="t('forum.post.contact')"
            :aria-label="t('forum.post.contact_user', { name: creatorName })"
            @click="handleContact"
          />
        </div>

        <!-- `min-w-0`: a long line of code scrolls inside the post instead of widening the page. -->
        <div class="flex-1 min-w-0">
          <div class="text-sm text-surface-500 dark:text-surface-400 mb-3 flex items-center gap-2">
            <span>{{ formatDate(post.creation_datetime) }}</span>
            <span v-if="post.update_datetime" class="italic">
              {{ t('forum.post.edited_on', { date: formatDate(post.update_datetime) }) }}
            </span>
            <span v-if="canEdit" class="ml-auto">
              <Button
                v-if="!isEditing"
                v-tooltip.bottom="t('forum.post.edit')"
                icon="pi pi-pencil"
                size="small"
                severity="secondary"
                text
                rounded
                :aria-label="t('forum.post.edit_message')"
                @click="startEdit"
              />
            </span>
          </div>

          <template v-if="isEditing">
            <MessageEditor
              ref="editorRef"
              :previous-content="post.content"
              :placeholder="t('forum.post.edit_placeholder')"
              @content-update="handleContentUpdate"
            />
            <div class="flex justify-end gap-2 mt-3">
              <Button :label="t('forum.common.cancel')" severity="secondary" text :disabled="isSaving" @click="cancelEdit" />
              <Button :label="t('forum.post.save')" :loading="isSaving" :disabled="!isContentValid" @click="saveEdit" />
            </div>
          </template>
          <template v-else>
            <div class="forum-post-content prose dark:prose-invert max-w-none" v-html="post.content" />
            <div class="flex items-center gap-1 mt-3">
              <Button
                icon="pi pi-thumbs-up"
                text
                rounded
                size="small"
                :severity="localUserVote === 1 ? 'success' : 'secondary'"
                :loading="isVoting"
                :aria-label="t('forum.post.like')"
                @click="handleVote(1)"
              />
              <span class="text-sm font-semibold min-w-6 text-center">{{ score }}</span>
              <Button
                icon="pi pi-thumbs-down"
                text
                rounded
                size="small"
                :severity="localUserVote === -1 ? 'danger' : 'secondary'"
                :loading="isVoting"
                :aria-label="t('forum.post.dislike')"
                @click="handleVote(-1)"
              />
              <Button
                v-if="canQuote"
                icon="pi pi-comment"
                :label="t('forum.post.quote')"
                text
                size="small"
                severity="secondary"
                class="ml-2"
                :aria-label="t('forum.post.quote_message_of', { name: creatorName })"
                @click="handleQuote"
              />
              <ReportButton
                target-type="forum_post"
                :target-id="String(post.id)"
                :author-id="post.creator.id"
                :aria-label="t('forum.post.report_message_of', { name: creatorName })"
                class="ml-auto"
              />
            </div>
          </template>
        </div>
      </div>
    </template>
  </Card>

  <SendMessageModal
    v-model:visible="showMessageModal"
    :selected-recipient="post.creator"
  />

  <AuthRequiredModal
    v-model:visible="showAuthModal"
    :message="t('forum.post.login_to_message')"
  />
</template>

<script setup>
import Avatar from 'primevue/avatar'
import Button from 'primevue/button'
import Card from 'primevue/card'
import { useToast } from 'primevue/usetoast'
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import forumApi from '../../api/forum/forum.js'
import { displayName } from '../../helper/user/displayName.js'
import { useForumStore } from '../../store/forum/forum.js'
import { useUserSecurityStore } from '../../store/user/security.js'
import { getAvatarStyle } from '../../utils/avatar.js'
import { formatDate } from '../../utils/date.js'
import { userHandle } from '../../utils/userHandle.js'
import AuthRequiredModal from '../Auth/AuthRequiredModal.vue'
import SendMessageModal from '../Message/SendMessageModal.vue'
import ReportButton from '../Report/ReportButton.vue'
import UserName from '../User/UserName.vue'
import MessageEditor from './MessageEditor.vue'

const props = defineProps({
  post: {
    type: Object,
    required: true
  },
  isLocked: {
    type: Boolean,
    default: false
  }
})

const emit = defineEmits(['quote'])

const { t } = useI18n()
const userSecurityStore = useUserSecurityStore()
const forumStore = useForumStore()
const toast = useToast()

const creatorName = computed(() => displayName(props.post.creator))
const creatorHandle = computed(() => userHandle(props.post.creator.username, creatorName.value))

const showMessageModal = ref(false)
const showAuthModal = ref(false)

const localUpvotes = ref(props.post.upvotes ?? 0)
const localDownvotes = ref(props.post.downvotes ?? 0)
const localUserVote = ref(props.post.user_vote ?? null)
const isVoting = ref(false)

const isEditing = ref(false)
const isSaving = ref(false)
const editorRef = ref(null)
const editedHtml = ref(props.post.content)
const editedText = ref('')

const score = computed(() => localUpvotes.value - localDownvotes.value)

const canEdit = computed(() => {
  if (!userSecurityStore.isAuthenticated) return false
  if (userSecurityStore.isAdmin) return true
  return userSecurityStore.userProfile?.id === props.post.creator.id
})

const isContentValid = computed(() => editedText.value.trim().length >= 10)

function startEdit() {
  isEditing.value = true
  editedHtml.value = props.post.content
  editedText.value = ''
}

function cancelEdit() {
  isEditing.value = false
}

function handleContentUpdate({ html, text }) {
  editedHtml.value = html
  editedText.value = text
}

async function saveEdit() {
  if (!isContentValid.value || isSaving.value) return
  isSaving.value = true
  try {
    await forumStore.editPost(props.post.id, editedHtml.value)
    toast.add({ severity: 'success', summary: t('forum.post.edited_toast'), life: 3000 })
    isEditing.value = false
  } catch (e) {
    toast.add({
      severity: 'error',
      summary: t('forum.common.action_failed'),
      detail: e?.response?.data?.detail || t('forum.common.generic_error'),
      life: 4000
    })
  } finally {
    isSaving.value = false
  }
}

async function handleVote(value) {
  if (isVoting.value) return
  isVoting.value = true
  try {
    const data = await forumApi.voteForumPost(props.post.id, value)
    localUpvotes.value = data.upvotes
    localDownvotes.value = data.downvotes
    localUserVote.value = data.user_vote
  } finally {
    isVoting.value = false
  }
}

const canContact = computed(() => {
  // Don't show button if not logged in or if it's the current user's post
  if (!userSecurityStore.isAuthenticated) return true
  return userSecurityStore.user?.id !== props.post.creator.id
})

const canQuote = computed(
  () => userSecurityStore.isAuthenticated && !props.isLocked && !isEditing.value
)

function handleQuote() {
  emit('quote', {
    author: creatorName.value,
    html: props.post.content
  })
}

function handleContact() {
  if (!userSecurityStore.isAuthenticated) {
    showAuthModal.value = true
    return
  }
  showMessageModal.value = true
}
</script>
