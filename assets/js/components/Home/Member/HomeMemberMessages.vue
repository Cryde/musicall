<template>
  <HomeMemberPanel
    :title="t('home.member.messages.title')"
    :link-label="t('home.member.messages.link')"
    :link-to="threads.length > 0 ? { name: 'app_messages' } : null"
    :load-error="threads.length === 0 && messageStore.haveThreadsFailed ? t('home.member.messages.load_error') : null"
    @retry="messageStore.loadThreads()"
  >
    <template #aside>
      <span v-if="notificationStore.unreadMessages > 0" class="whitespace-nowrap text-sm font-medium tabular-nums text-red-700 dark:text-red-400">
        {{ t('home.member.messages.unread_count', notificationStore.unreadMessages) }}
      </span>
    </template>

    <div v-if="isWaiting" class="flex flex-col gap-3" aria-busy="true">
      <div v-for="i in 2" :key="i" class="h-12 rounded-lg bg-surface-100 dark:bg-surface-800 animate-pulse" />
    </div>
    <!-- Each row brings its own padding, so the list is that much wider and only the lines stay in the text's column. -->
    <ul v-else-if="threads.length > 0" class="m-0 -mx-4 p-0 list-none">
      <li v-for="(threadMeta, index) in threads" :key="threadMeta.id">
        <div v-if="index > 0" class="mx-4 border-t border-surface-200 dark:border-surface-700" />
        <ConversationRow :thread-meta="threadMeta" compact :now="now" />
      </li>
    </ul>
    <p v-else class="m-0 text-sm text-surface-600 dark:text-surface-300">{{ t('home.member.messages.empty') }}</p>
  </HomeMemberPanel>
</template>

<script setup>
import { useNow } from '@vueuse/core'
import { computed, onMounted } from 'vue'
import { useI18n } from 'vue-i18n'
import { useMessageStore } from '../../../store/message/message.js'
import { useNotificationStore } from '../../../store/notification/notification.js'
import ConversationRow from '../../Message/ConversationRow.vue'
import HomeMemberPanel from './HomeMemberPanel.vue'

/** The latest conversations (#1078); the unread total is the navbar's, kept live by the stream. */
const THREADS_SHOWN = 3

const { t } = useI18n()
const messageStore = useMessageStore()
const notificationStore = useNotificationStore()

const now = useNow({ interval: 60 * 1000 })
const threads = computed(() => messageStore.orderedThreads.slice(0, THREADS_SHOWN))
const isWaiting = computed(
  () => threads.value.length === 0 && (messageStore.isLoading || !messageStore.hasLoadedThreads)
)

onMounted(() => {
  messageStore.loadThreads({ silent: messageStore.hasLoadedThreads })
})
</script>
