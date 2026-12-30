<template>
  <section
    v-if="openPolls.length > 0"
    class="flex min-h-9 flex-col border-b border-surface-200 dark:border-surface-700"
    :class="
      waitingCount > 0
        ? 'bg-primary-100 dark:bg-primary-400/20'
        : 'bg-surface-50 dark:bg-surface-800'
    "
  >
    <button
      type="button"
      class="flex w-full shrink-0 items-center gap-2 px-4 py-2 text-left text-sm pointer-coarse:min-h-11"
      :class="
        waitingCount > 0
          ? 'font-bold text-primary-800 hover:bg-primary-200/60 dark:text-primary-200 dark:hover:bg-primary-400/10'
          : 'font-medium text-surface-700 hover:bg-surface-100 dark:text-surface-200 dark:hover:bg-surface-700'
      "
      :aria-expanded="isExpanded"
      aria-controls="chat-open-polls"
      :aria-label="toggleLabel"
      @click="isExpanded = !isExpanded"
    >
      <i
        class="pi pi-chart-bar"
        :class="{ 'text-primary-700 dark:text-primary-300': waitingCount === 0 }"
        aria-hidden="true"
      />
      <span>{{ headline }}</span>
      <i
        class="pi ml-auto text-xs"
        :class="isExpanded ? 'pi-chevron-up' : 'pi-chevron-down'"
        aria-hidden="true"
      />
    </button>

    <!-- Nothing caps how many polls stay open, so the list scrolls rather than push the chat away. Opened
         under the pinned messages on a small screen, both shrink before the text box leaves it. -->
    <ul
      v-show="isExpanded"
      id="chat-open-polls"
      class="m-0 max-h-[40dvh] list-none space-y-1.5 overflow-y-auto px-2 pb-2"
    >
      <li v-for="openPoll in openPolls" :key="openPoll.message_id">
        <button
          type="button"
          class="flex min-h-12 w-full items-center gap-3 rounded-[0.5625rem] border border-surface-200 bg-surface-0 px-3 py-1.5 text-left text-sm text-surface-900 hover:border-surface-400 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-primary-500 dark:border-surface-700 dark:bg-surface-900 dark:text-surface-0 dark:hover:border-surface-500"
          :aria-busy="isJumpingTo(openPoll)"
          @click="chatStore.jumpToMessage(bandSpaceId, openPoll.message_id)"
        >
          <span class="min-w-0 flex-1">
            <span class="block truncate font-semibold">{{ openPoll.question }}</span>
            <small class="block truncate text-[0.78125rem] text-surface-600 dark:text-surface-300">
              {{ openPoll.author_display_name }}, {{ answersTo(openPoll) }}
            </small>
          </span>
          <i v-if="isJumpingTo(openPoll)" class="pi pi-spin pi-spinner shrink-0" aria-hidden="true" />
          <span
            v-else-if="openPoll.has_answered"
            class="inline-flex shrink-0 items-center gap-1.5 text-[0.8125rem] text-surface-600 dark:text-surface-300"
          >
            <i class="pi pi-check text-xs!" aria-hidden="true" />
            {{ t('band_space_chat.open_polls_bar.answered') }}
          </span>
          <span
            v-else
            class="shrink-0 rounded-full bg-primary px-2.5 py-1 text-[0.8125rem] font-semibold text-primary-contrast"
          >
            {{ t('band_space_chat.open_polls_bar.answer') }}
          </span>
        </button>
      </li>
    </ul>
  </section>
</template>

<script setup>
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useBandSpaceChatStore } from '../../../store/bandSpace/bandSpaceChat.js'
import { waitingPollCount } from '../../../utils/chatOpenPolls.js'

/** The polls that still take votes (#1647), under the pinned messages. It lists, the message is where people vote. */
defineProps({
  bandSpaceId: { type: String, required: true }
})

const { t } = useI18n()
const chatStore = useBandSpaceChatStore()

const openPolls = computed(() => chatStore.openPolls)
const waitingCount = computed(() => waitingPollCount(openPolls.value))

// Folded until the member opens it, and theirs alone from then on: a vote never moves it.
const isExpanded = ref(false)

const headline = computed(() =>
  waitingCount.value > 0
    ? t('band_space_chat.open_polls_bar.waiting', waitingCount.value)
    : t('band_space_chat.open_polls_bar.open', openPolls.value.length)
)

// From the visible text, for the reason ChatPinnedBar gives.
const toggleLabel = computed(() =>
  isExpanded.value
    ? t('band_space_chat.open_polls_bar.hide', { headline: headline.value })
    : t('band_space_chat.open_polls_bar.show', { headline: headline.value })
)

function answersTo(openPoll) {
  return t(
    'band_space_chat.poll.answered_count',
    { total: openPoll.member_count },
    openPoll.answered_count
  )
}

function isJumpingTo(openPoll) {
  return chatStore.jumpingTo === openPoll.message_id
}
</script>
