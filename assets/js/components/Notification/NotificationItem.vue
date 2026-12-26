<template>
  <div
    class="flex gap-3 px-2 py-3 rounded-md cursor-pointer transition-colors hover:bg-surface-50 dark:hover:bg-surface-800/50"
    :role="isActionable ? undefined : 'button'"
    :tabindex="isActionable ? undefined : 0"
    @click="handleBodyClick"
    @keydown.enter="handleBodyClick"
    @keydown.space.prevent="handleBodyClick"
  >
    <div
      class="flex items-center justify-center w-10 h-10 rounded-full shrink-0"
      :class="config.avatarClass"
    >
      <i :class="config.icon" aria-hidden="true" />
    </div>

    <div class="flex-1 min-w-0">
      <div class="flex items-center justify-between gap-2">
        <span class="text-sm truncate" :class="isUnread ? 'font-bold' : 'font-medium'">
          {{ config.title }}
        </span>
        <div class="flex items-center gap-2 shrink-0">
          <span class="text-xs text-surface-600 dark:text-surface-400 whitespace-nowrap">
            {{ relativeDate(notification.creation_datetime) }}
          </span>
          <template v-if="isUnread">
            <span class="w-2 h-2 rounded-full bg-red-600 dark:bg-red-400" aria-hidden="true" />
            <span class="sr-only">{{ t('notification.item.unread') }}</span>
          </template>
        </div>
      </div>

      <p v-if="config.preview" class="text-sm text-surface-500 dark:text-surface-400 line-clamp-2">
        {{ config.preview }}
      </p>

      <div
        v-if="staleMessage"
        class="mt-2 flex items-start gap-2 rounded-md border border-amber-500/40 bg-amber-500/10 px-3 py-2 text-xs text-amber-700 dark:text-amber-400"
      >
        <i class="pi pi-exclamation-triangle mt-0.5" aria-hidden="true" />
        <span>{{ staleMessage }}</span>
      </div>

      <div v-else-if="isActionable" class="flex gap-2 mt-2" @click.stop>
        <Button :label="t('notification.item.accept')" size="small" :loading="isProcessing" @click="handleAccept" />
        <Button
          :label="t('notification.item.decline')"
          size="small"
          severity="secondary"
          outlined
          :disabled="isProcessing"
          @click="handleDecline"
        />
      </div>

      <div
        v-else-if="resolvedLabel"
        class="mt-2 flex items-center gap-1.5 text-xs text-surface-500 dark:text-surface-400"
      >
        <i class="pi pi-check-circle text-green-500" aria-hidden="true" />
        <span>{{ resolvedLabel }}</span>
      </div>
    </div>
  </div>
</template>

<script setup>
import Button from 'primevue/button'
import { useToast } from 'primevue/usetoast'
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'
import bandSpaceSettingsApi from '../../api/bandSpace/band-space-settings.js'
import { BAND_SPACE_ROUTES } from '../../constants/bandSpace.js'
import relativeDate from '../../helper/date/relative-date.js'
import { useUserNotificationStore } from '../../store/notification/userNotification.js'
import { agendaEntryCreatedPreview, agendaEventDay } from '../../utils/agendaNotification.js'
import { formatDateLong } from '../../utils/date.js'
import { reportSubject } from '../../utils/reportTarget.js'

const props = defineProps({
  notification: { type: Object, required: true }
})

const emit = defineEmits(['navigate'])

const { t } = useI18n()
const router = useRouter()
const toast = useToast()
const store = useUserNotificationStore()

const isProcessing = ref(false)
const staleMessage = ref(null)

const isUnread = computed(() => props.notification.read_datetime === null)

// Publication and course comments deep-link to the same page by slug; is_course picks the route.
function publicationTarget(payload) {
  const name = payload.is_course ? 'app_course_show' : 'app_publication_show'
  return { name, params: { slug: payload.publication_slug } }
}

// A wall post has no page of its own: the profile opens it, when it is on the first page, its comments shown down
// to the one notified (#1331).
function wallPostTarget(payload) {
  return {
    name: 'app_user_public_profile',
    params: { username: payload.wall_username },
    query: { post: payload.post_id, ...(payload.comment_id ? { comment: payload.comment_id } : {}) }
  }
}

// type -> row rendering. Each future producer adds its branch here.
const TYPE_CONFIG = {
  band_space_invitation: (payload) => ({
    icon: 'pi pi-users',
    avatarClass: 'bg-indigo-100 text-indigo-600 dark:bg-indigo-500/20 dark:text-indigo-300',
    title: payload.invited_by_username,
    preview: t('notification.preview.band_space_invitation', {
      band_space: payload.band_space_name
    }),
    actions: 'invitation',
    target: null
  }),
  band_space_invitation_accepted: (payload) => ({
    icon: 'pi pi-user-plus',
    avatarClass: 'bg-emerald-100 text-emerald-600 dark:bg-emerald-500/20 dark:text-emerald-300',
    title: payload.actor_username,
    preview: t('notification.preview.band_space_invitation_accepted', {
      band_space: payload.band_space_name
    }),
    actions: null,
    target: { name: BAND_SPACE_ROUTES.DASHBOARD, params: { id: payload.band_space_id } }
  }),
  band_space_invitation_declined: (payload) => ({
    icon: 'pi pi-times-circle',
    avatarClass: 'bg-rose-100 text-rose-600 dark:bg-rose-500/20 dark:text-rose-300',
    title: payload.actor_username,
    preview: t('notification.preview.band_space_invitation_declined', {
      band_space: payload.band_space_name
    }),
    actions: null,
    target: null
  }),
  band_space_task_assignment: (payload) => ({
    icon: 'pi pi-check-square',
    avatarClass: 'bg-emerald-100 text-emerald-600 dark:bg-emerald-500/20 dark:text-emerald-300',
    title: payload.actor_username,
    preview: t('notification.preview.band_space_task_assignment', { task: payload.task_title }),
    actions: null,
    target: { name: BAND_SPACE_ROUTES.TASKS, params: { id: payload.band_space_id } }
  }),
  forum_topic_reply: (payload) => ({
    icon: 'pi pi-comments',
    avatarClass: 'bg-sky-100 text-sky-600 dark:bg-sky-500/20 dark:text-sky-300',
    title: payload.actor_username,
    preview: t('notification.preview.forum_topic_reply', { topic: payload.topic_title }),
    actions: null,
    target: { name: 'forum_topic_item', params: { slug: payload.topic_slug } }
  }),
  publication_comment: (payload) => ({
    icon: 'pi pi-comment',
    avatarClass: 'bg-rose-100 text-rose-600 dark:bg-rose-500/20 dark:text-rose-300',
    title: payload.actor_username,
    preview: t('notification.preview.publication_comment', {
      publication: payload.publication_title
    }),
    actions: null,
    target: publicationTarget(payload)
  }),
  comment_reply: (payload) => ({
    icon: 'pi pi-reply',
    avatarClass: 'bg-violet-100 text-violet-600 dark:bg-violet-500/20 dark:text-violet-300',
    title: payload.actor_username,
    preview: t('notification.preview.comment_reply', { publication: payload.publication_title }),
    actions: null,
    target: publicationTarget(payload)
  }),
  profile_post_comment: (payload) => ({
    icon: 'pi pi-comment',
    avatarClass: 'bg-rose-100 text-rose-600 dark:bg-rose-500/20 dark:text-rose-300',
    title: payload.actor_username,
    preview: t('notification.preview.profile_post_comment'),
    actions: null,
    target: wallPostTarget(payload)
  }),
  profile_post_comment_reply: (payload) => ({
    icon: 'pi pi-reply',
    avatarClass: 'bg-violet-100 text-violet-600 dark:bg-violet-500/20 dark:text-violet-300',
    title: payload.actor_username,
    preview: t('notification.preview.profile_post_comment_reply'),
    actions: null,
    target: wallPostTarget(payload)
  }),
  publication_approved: (payload) => ({
    icon: 'pi pi-check-circle',
    avatarClass: 'bg-emerald-100 text-emerald-600 dark:bg-emerald-500/20 dark:text-emerald-300',
    title: payload.publication_title,
    preview: payload.is_course
      ? t('notification.preview.course_approved')
      : t('notification.preview.publication_approved'),
    actions: null,
    target: publicationTarget(payload)
  }),
  publication_rejected: (payload) => ({
    icon: 'pi pi-times-circle',
    avatarClass: 'bg-rose-100 text-rose-600 dark:bg-rose-500/20 dark:text-rose-300',
    title: payload.publication_title,
    preview: payload.is_course
      ? t('notification.preview.course_rejected')
      : t('notification.preview.publication_rejected'),
    actions: null,
    target: null
  }),
  // One row per publication until read (#1081): each new up vote bumps vote_count and brings it back up.
  publication_voted: (payload) => ({
    icon: 'pi pi-thumbs-up',
    avatarClass: 'bg-emerald-100 text-emerald-600 dark:bg-emerald-500/20 dark:text-emerald-300',
    title: payload.publication_title,
    preview: t('notification.preview.publication_voted', payload.vote_count),
    actions: null,
    target: publicationTarget(payload)
  }),
  gallery_approved: (payload) => ({
    icon: 'pi pi-check-circle',
    avatarClass: 'bg-emerald-100 text-emerald-600 dark:bg-emerald-500/20 dark:text-emerald-300',
    title: payload.gallery_title,
    preview: t('notification.preview.gallery_approved'),
    actions: null,
    target: { name: 'app_gallery_show', params: { slug: payload.gallery_slug } }
  }),
  gallery_rejected: (payload) => ({
    icon: 'pi pi-times-circle',
    avatarClass: 'bg-rose-100 text-rose-600 dark:bg-rose-500/20 dark:text-rose-300',
    title: payload.gallery_title,
    preview: t('notification.preview.gallery_rejected'),
    actions: null,
    target: null
  }),
  band_space_role_changed: (payload) => ({
    icon: 'pi pi-shield',
    avatarClass: 'bg-indigo-100 text-indigo-600 dark:bg-indigo-500/20 dark:text-indigo-300',
    title: payload.actor_username,
    preview:
      payload.to === 'admin'
        ? t('notification.preview.band_space_role_admin', { band_space: payload.band_space_name })
        : t('notification.preview.band_space_role_member', { band_space: payload.band_space_name }),
    actions: null,
    target: { name: BAND_SPACE_ROUTES.DASHBOARD, params: { id: payload.band_space_id } }
  }),
  band_space_member_removed: (payload) => ({
    icon: 'pi pi-user-minus',
    avatarClass: 'bg-rose-100 text-rose-600 dark:bg-rose-500/20 dark:text-rose-300',
    title: payload.actor_username,
    preview: t('notification.preview.band_space_member_removed', {
      band_space: payload.band_space_name
    }),
    actions: null,
    target: null
  }),
  // Sent to the remaining admins, so it deep-links to the roster they will want to look at. A
  // different icon and colour from band_space_member_removed on purpose: quitting and being removed
  // sit side by side in the same feed and must not read as the same event.
  band_space_member_left: (payload) => ({
    icon: 'pi pi-sign-out',
    avatarClass: 'bg-orange-100 text-orange-600 dark:bg-orange-500/20 dark:text-orange-300',
    title: payload.actor_username,
    preview: t('notification.preview.band_space_member_left', {
      band_space: payload.band_space_name
    }),
    actions: null,
    target: {
      name: BAND_SPACE_ROUTES.PARAMETERS,
      params: { id: payload.band_space_id },
      query: { section: 'members' }
    }
  }),
  task_mention: (payload) => ({
    icon: 'pi pi-at',
    avatarClass: 'bg-amber-100 text-amber-600 dark:bg-amber-500/20 dark:text-amber-300',
    title: payload.actor_username,
    preview: t('notification.preview.task_mention', { task: payload.task_title }),
    actions: null,
    target: { name: BAND_SPACE_ROUTES.TASKS, params: { id: payload.band_space_id } }
  }),
  // The only thing in a Band Space chat that writes a notification: an ordinary message moves an
  // unread badge and nothing else (#948, concern 10). Amber and `pi pi-at` to match task_mention,
  // because being named is the same event wherever it happens.
  band_space_chat_mention: (payload) => ({
    icon: 'pi pi-at',
    avatarClass: 'bg-amber-100 text-amber-600 dark:bg-amber-500/20 dark:text-amber-300',
    title: payload.actor_username,
    preview: t('notification.preview.band_space_chat_mention', {
      band_space: payload.band_space_name
    }),
    actions: null,
    // Straight to the message that names you, wherever it is in the history (#1039).
    target: {
      name: BAND_SPACE_ROUTES.CHAT,
      params: { id: payload.band_space_id },
      query: payload.message_id ? { message: payload.message_id } : {}
    }
  }),
  task_comment: (payload) => ({
    icon: 'pi pi-comment',
    avatarClass: 'bg-teal-100 text-teal-600 dark:bg-teal-500/20 dark:text-teal-300',
    title: payload.actor_username,
    preview: t('notification.preview.task_comment', { task: payload.task_title }),
    actions: null,
    target: { name: BAND_SPACE_ROUTES.TASKS, params: { id: payload.band_space_id } }
  }),
  band_space_agenda_entry_created: (payload) => ({
    icon: 'pi pi-calendar-plus',
    avatarClass: 'bg-sky-100 text-sky-600 dark:bg-sky-500/20 dark:text-sky-300',
    title: payload.actor_username,
    preview: agendaEntryCreatedPreview(payload),
    actions: null,
    target: { name: BAND_SPACE_ROUTES.AGENDA, params: { id: payload.band_space_id } }
  }),
  band_space_agenda_availability_requested: (payload) => ({
    icon: 'pi pi-question-circle',
    avatarClass: 'bg-sky-100 text-sky-600 dark:bg-sky-500/20 dark:text-sky-300',
    title: payload.actor_username,
    preview: t('notification.preview.band_space_agenda_availability_requested', {
      entry: payload.entry_title,
      date: agendaEventDay(payload)
    }),
    actions: null,
    target: {
      name: BAND_SPACE_ROUTES.AGENDA,
      params: { id: payload.band_space_id },
      query: { entry: payload.agenda_entry_id, occurrence: payload.occurrence_date }
    }
  }),
  band_space_finance_split_assigned: (payload) => ({
    icon: 'pi pi-wallet',
    avatarClass: 'bg-amber-100 text-amber-600 dark:bg-amber-500/20 dark:text-amber-300',
    title: payload.actor_username,
    preview: t('notification.preview.band_space_finance_split_assigned', {
      entry: payload.entry_label
    }),
    actions: null,
    target: { name: BAND_SPACE_ROUTES.FINANCE, params: { id: payload.band_space_id } }
  }),
  band_space_deletion_scheduled: (payload) => ({
    icon: 'pi pi-trash',
    avatarClass: 'bg-rose-100 text-rose-600 dark:bg-rose-500/20 dark:text-rose-300',
    title: payload.actor_username,
    preview: payload.scheduled_for
      ? t('notification.preview.band_space_deletion_scheduled_on', {
          band_space: payload.band_space_name,
          date: formatDateLong(payload.scheduled_for)
        })
      : t('notification.preview.band_space_deletion_scheduled', {
          band_space: payload.band_space_name
        }),
    actions: null,
    target: { name: BAND_SPACE_ROUTES.DASHBOARD, params: { id: payload.band_space_id } }
  }),
  band_space_deletion_cancelled: (payload) => ({
    icon: 'pi pi-undo',
    avatarClass: 'bg-emerald-100 text-emerald-600 dark:bg-emerald-500/20 dark:text-emerald-300',
    title: payload.actor_username,
    preview: t('notification.preview.band_space_deletion_cancelled', {
      band_space: payload.band_space_name
    }),
    actions: null,
    target: { name: BAND_SPACE_ROUTES.DASHBOARD, params: { id: payload.band_space_id } }
  }),
  report_received: (payload) => ({
    icon: 'pi pi-flag',
    avatarClass: 'bg-indigo-100 text-indigo-600 dark:bg-indigo-500/20 dark:text-indigo-300',
    title: t('notification.report.received'),
    preview: t('notification.preview.report_received', {
      subject: reportSubject(payload.target_type, payload.target_label)
    }),
    actions: null,
    target: null
  }),
  // The decision a reporter is owed (#1125). It leads to §7.4 of the terms, which says how to contest it.
  report_resolved: (payload) => {
    const subject = reportSubject(payload.target_type, payload.target_label)
    const dismissed = payload.outcome === 'dismissed'

    return {
      icon: dismissed ? 'pi pi-check-circle' : 'pi pi-shield',
      avatarClass: dismissed
        ? 'bg-surface-200 text-surface-600 dark:bg-surface-700 dark:text-surface-300'
        : 'bg-emerald-100 text-emerald-600 dark:bg-emerald-500/20 dark:text-emerald-300',
      title: dismissed ? t('notification.report.dismissed') : t('notification.report.suspended'),
      preview: dismissed
        ? t('notification.preview.report_dismissed', { subject })
        : t('notification.preview.report_suspended', { subject }),
      actions: null,
      target: { name: 'app_terms', hash: '#recours' }
    }
  }
}

const config = computed(() => {
  const builder = TYPE_CONFIG[props.notification.type]
  if (builder) {
    return builder(props.notification.payload ?? {})
  }
  return {
    icon: 'pi pi-bell',
    avatarClass: 'bg-surface-200 text-surface-600 dark:bg-surface-700 dark:text-surface-300',
    title: t('notification.item.fallback_title'),
    preview: '',
    actions: null,
    target: null
  }
})

// Live invitation status, resolved server-side by the feed enricher (and updated
// optimistically by the store on action). Actions show only while it is pending.
const invitationStatus = computed(() => props.notification.payload?.invitation_status ?? 'pending')
const isActionable = computed(
  () => config.value.actions === 'invitation' && invitationStatus.value === 'pending'
)
const resolvedLabel = computed(() => {
  if (config.value.actions !== 'invitation' || invitationStatus.value === 'pending') {
    return null
  }
  if (invitationStatus.value === 'accepted') {
    return t('notification.item.invitation_accepted')
  }
  if (invitationStatus.value === 'declined') {
    return t('notification.item.invitation_declined')
  }
  if (invitationStatus.value === 'revoked') {
    return t('notification.item.invitation_revoked')
  }
  return t('notification.item.invitation_expired')
})

function handleBodyClick() {
  store.markRead(props.notification.id)
  if (config.value.target) {
    emit('navigate')
    router.push(config.value.target)
  }
}

async function handleAccept() {
  isProcessing.value = true
  try {
    const data = await bandSpaceSettingsApi.acceptInvitation(
      props.notification.payload.invitation_token
    )
    store.recordInvitationAction(props.notification.payload.invitation_token, 'accepted')
    await store.markRead(props.notification.id)
    toast.add({
      severity: 'success',
      summary: t('notification.item.invitation_accepted'),
      detail: t('notification.item.joined_band_space', {
        band_space: props.notification.payload.band_space_name
      }),
      life: 3000
    })
    emit('navigate')
    router.push({ name: BAND_SPACE_ROUTES.DASHBOARD, params: { id: data.band_space_id } })
  } catch (e) {
    handleStale()
  } finally {
    isProcessing.value = false
  }
}

async function handleDecline() {
  isProcessing.value = true
  try {
    await bandSpaceSettingsApi.declineInvitation(props.notification.payload.invitation_token)
    store.recordInvitationAction(props.notification.payload.invitation_token, 'declined')
    await store.markRead(props.notification.id)
    toast.add({
      severity: 'info',
      summary: t('notification.item.invitation_declined'),
      life: 3000
    })
  } catch (e) {
    handleStale()
  } finally {
    isProcessing.value = false
  }
}

// Graceful staleness (contract item 6): if the invite is no longer valid at click time
// (race vs the feed read), the endpoint errors - surface it inline, mark read, never crash.
function handleStale() {
  staleMessage.value = t('notification.item.invitation_stale')
  store.markRead(props.notification.id)
}
</script>
