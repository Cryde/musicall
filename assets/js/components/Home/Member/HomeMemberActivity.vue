<template>
  <HomeMemberPanel
    v-if="isWaiting || hasFailed || items.length > 0"
    :title="t('home.member.activity.title')"
    :link-label="t('home.member.activity.link')"
    :link-to="{ name: 'app_notifications_index' }"
    :load-error="hasFailed ? t('home.member.activity.load_error') : null"
    @retry="retry"
  >
    <div v-if="isWaiting" class="flex flex-col gap-3" aria-busy="true">
      <div v-for="i in 2" :key="i" class="h-12 rounded-lg bg-surface-100 dark:bg-surface-800 animate-pulse" />
    </div>
    <div v-else class="flex flex-col -mx-2">
      <NotificationItem v-for="notification in items" :key="notification.id" :notification="notification" />
    </div>
  </HomeMemberPanel>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useUserNotificationStore } from '../../../store/notification/userNotification.js'
import { focusWhenLost } from '../../../utils/lostFocus.js'
import { MEMBER_HOME_TITLE_ID } from '../../../utils/memberHome.js'
import NotificationItem from '../../Notification/NotificationItem.vue'
import HomeMemberPanel from './HomeMemberPanel.vue'

/** The latest notifications (#1078), the bell's own feed and rendering; no block without one (#1608). */
const ITEMS_SHOWN = 3

const { t } = useI18n()
const userNotificationStore = useUserNotificationStore()
const items = computed(() => userNotificationStore.items.slice(0, ITEMS_SHOWN))
// True until the first answer: the store is not loading yet when the block is first drawn.
const isFirstRead = ref(true)
const isWaiting = computed(
  () => items.value.length === 0 && (isFirstRead.value || userNotificationStore.isLoading)
)
const hasFailed = computed(
  () => !isWaiting.value && items.value.length === 0 && userNotificationStore.hasFeedFailed
)

onMounted(async () => {
  await userNotificationStore.loadFeed()
  isFirstRead.value = false
})

async function retry() {
  await userNotificationStore.loadFeed()
  await focusWhenLost(MEMBER_HOME_TITLE_ID)
}
</script>
