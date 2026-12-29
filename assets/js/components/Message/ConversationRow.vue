<template>
  <RouterLink
    :to="{ name: 'app_messages', params: { threadId: threadMeta.thread.id } }"
    class="flex gap-3 px-4 py-3 transition-colors duration-150"
    :class="isCurrent ? 'bg-surface-100 dark:bg-surface-800' : 'hover:bg-surface-50 dark:hover:bg-surface-800/50'"
  >
    <ConversationAvatar
      :name="title"
      :participant="participant"
      :is-band="isChannel(threadMeta)"
      size="large"
    />

    <span class="flex min-w-0 flex-1 flex-col gap-0.5">
      <span class="flex items-baseline gap-2">
        <span
          class="truncate"
          :class="isUnread ? 'font-bold text-surface-900 dark:text-surface-0' : 'font-semibold text-surface-900 dark:text-surface-0'"
        >
          {{ title }}
        </span>
        <span
          v-if="time"
          class="ml-auto shrink-0 text-xs tabular-nums"
          :class="isUnread ? 'font-semibold text-primary' : 'text-surface-600 dark:text-surface-400'"
        >
          {{ time }}
        </span>
      </span>

      <ContactOrigin v-if="!compact && threadMeta.thread.latest_contact_origin" :origin="threadMeta.thread.latest_contact_origin" compact />

      <span class="flex items-center gap-2">
        <span
          class="min-w-0 flex-1 truncate text-sm"
          :class="isUnread ? 'font-medium text-surface-900 dark:text-surface-0' : 'text-surface-600 dark:text-surface-300'"
        >
          {{ preview }}
        </span>
        <template v-if="isUnread">
          <Badge :value="unreadCount > 99 ? '99+' : String(unreadCount)" severity="danger" aria-hidden="true" />
          <span class="sr-only">{{ t('message.thread_list.unread_aria_label', unreadCount) }}</span>
        </template>
      </span>
    </span>
  </RouterLink>
</template>

<script setup>
import Badge from 'primevue/badge'
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { RouterLink } from 'vue-router'
import { useMessageStore } from '../../store/message/message.js'
import { useNotificationStore } from '../../store/notification/notification.js'
import { useUserSecurityStore } from '../../store/user/security.js'
import { conversationTitle, isChannel } from '../../utils/conversationIdentity.js'
import { conversationPreview } from '../../utils/conversationPreview.js'
import { conversationTimeLabel } from '../../utils/conversationTime.js'
import ContactOrigin from './ContactOrigin.vue'
import ConversationAvatar from './ConversationAvatar.vue'

/**
 * One conversation, as the inbox and the envelope list it: who, when, and the last message, bold while
 * something is unread. The whole row opens it.
 */
const props = defineProps({
  threadMeta: { type: Object, required: true },
  // The envelope's short list leaves out where the contact came from.
  compact: { type: Boolean, default: false },
  isCurrent: { type: Boolean, default: false },
  // The clock of the list it sits in, so « 09:41 » becomes « Hier » on a page left open.
  now: { type: Date, default: () => new Date() }
})

const { t } = useI18n()
const messageStore = useMessageStore()
const notificationStore = useNotificationStore()
const userSecurityStore = useUserSecurityStore()

const participant = computed(() => messageStore.getOtherParticipant(props.threadMeta))
const title = computed(() => conversationTitle(props.threadMeta, participant.value))
const lastMessage = computed(() => props.threadMeta.thread.last_message)
// A channel's is the count of its band's badge, which the band chat refreshes once it has been read.
const unreadCount = computed(() =>
  isChannel(props.threadMeta)
    ? notificationStore.chatUnreadFor(props.threadMeta.thread.band_space_id)
    : props.threadMeta.unread_count
)
const isUnread = computed(() => unreadCount.value > 0)
const time = computed(() => conversationTimeLabel(lastMessage.value?.creation_datetime, props.now))

const preview = computed(() =>
  conversationPreview(props.threadMeta, userSecurityStore.user?.username)
)
</script>
