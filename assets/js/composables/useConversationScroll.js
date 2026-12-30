import { useDocumentVisibility, useEventListener, useResizeObserver } from '@vueuse/core'
import { computed, nextTick, ref, watch } from 'vue'
import {
  endApproached,
  followsAfterScroll,
  isNearBottom,
  unseenCount
} from '../utils/conversationFollower.js'
import { useMessageFocus } from './useMessageFocus.js'

/**
 * Where the reader of a conversation is, in the band chat and in a direct conversation. At the bottom,
 * they stay there whatever changes height: a message, a « Vu », a reaction, the composer or a bar above.
 * Higher up they are never moved, and what lands below is counted until they reach it.
 *
 * @param {object} options
 * @param {import('vue').Ref<HTMLElement|null>} options.container the element that scrolls
 * @param {import('vue').Ref<HTMLElement|null>} options.content what it holds, watched for its height
 * @param {() => ReadonlyArray<{id: string}>} options.messages oldest first
 * @param {() => boolean} options.isAtTail whether they run to the newest one, or stop up the history
 * @param {(message: object) => boolean} options.isMine
 * @param {(isSeeing: boolean) => void} options.onSeeingLatest whether the newest message is in view, with
 *   the tab in front: said at once, then each time it changes
 * @param {(end: 'older'|'newer') => void} options.onApproachingEnd the reader scrolls to an end of what is held, and is
 *   close to it. Never while something else decides where they land
 * @param {() => {messageId: string}|null} options.focusRequest see useMessageFocus()
 * @param {(messageId: string) => string} options.elementIdOf
 */
export function useConversationScroll({
  container,
  content,
  messages,
  isAtTail,
  isMine,
  onSeeingLatest,
  onApproachingEnd,
  focusRequest,
  elementIdOf
}) {
  // Not when it opens on a message it was asked to show: where that one is says whether they follow.
  const isFollowing = ref(!focusRequest())
  // Loads, jumps and overlays in progress, each of which decides where the reader lands.
  const holds = ref(0)
  // What it opens on is not new, seen or not.
  const lastSeenId = ref(messages().at(-1)?.id ?? null)
  const visibility = useDocumentVisibility()
  let previousScrollTop = 0

  const isAtLatest = computed(() => isFollowing.value && holds.value === 0 && isAtTail())
  const isSeeingLatest = computed(() => isAtLatest.value && visibility.value === 'visible')
  const newestId = computed(() => messages().at(-1)?.id ?? null)
  const newBelowCount = computed(() =>
    isAtTail() && !isAtLatest.value ? unseenCount(messages(), lastSeenId.value, isMine) : 0
  )

  watch(isSeeingLatest, onSeeingLatest, { immediate: true })
  watch(
    [isSeeingLatest, newestId],
    ([isSeeing, newest]) => {
      if (isSeeing) lastSeenId.value = newest
    },
    { immediate: true }
  )

  function stayAtBottom() {
    const element = container.value
    if (!element || !isAtLatest.value) return
    element.scrollTop = element.scrollHeight
    previousScrollTop = element.scrollTop
  }

  useResizeObserver([container, content], stayAtBottom)
  useEventListener(
    container,
    'scroll',
    ({ currentTarget }) => {
      isFollowing.value = followsAfterScroll({
        wasFollowing: isFollowing.value,
        previousScrollTop,
        view: currentTarget
      })
      const end = holds.value === 0 ? endApproached(previousScrollTop, currentTarget) : null
      previousScrollTop = currentTarget.scrollTop
      if (end) onApproachingEnd(end)
    },
    { passive: true }
  )

  function hold() {
    holds.value++
  }

  /** Where the reader landed says whether they follow, not where they were. */
  function release() {
    const element = container.value
    if (element) {
      isFollowing.value = isNearBottom(element)
      previousScrollTop = element.scrollTop
    }
    holds.value--
  }

  function scrollToLatest() {
    isFollowing.value = true
    nextTick(stayAtBottom)
  }

  /**
   * Keeps the first message held where it is on screen. Not by how much taller the list got, which counts what arrived
   * below (#1665), and as the messages are drawn, not once the load ends: the reader goes on scrolling (#1681).
   */
  async function loadAbove(load) {
    const firstId = messages()[0]?.id
    // A deleted message can join the row of the ones above it.
    let rowId = elementIdOf(firstId)
    let topBefore = null
    const stopMeasuring = watch(messages, () => {
      topBefore = topOf(rowId)
    })
    const stopKeeping = watch(
      messages,
      () => {
        rowId = elementIdOf(firstId)
        const top = topOf(rowId)
        // A browser that keeps the place by itself has left nothing to correct, and would stop a scroll under way.
        if (topBefore !== null && top !== null && top !== topBefore) {
          container.value.scrollTop += top - topBefore
        }
      },
      { flush: 'post' }
    )
    hold()
    try {
      await load()
      await nextTick()
    } finally {
      stopMeasuring()
      stopKeeping()
      release()
    }
  }

  function topOf(elementId) {
    return document.getElementById(elementId)?.getBoundingClientRect().top ?? null
  }

  /** Newer messages land below the reader, who reads on from where they are. */
  async function loadBelow(load) {
    hold()
    try {
      await load()
      await nextTick()
    } finally {
      release()
    }
  }

  /** What opens over a message, a menu or the emoji picker, closes as soon as the messages move: they wait. */
  function holdForOverlay(isOpen) {
    if (isOpen) {
      hold()
      return
    }
    release()
    stayAtBottom()
  }

  const { highlightedMessageId, focusMessage } = useMessageFocus(
    container,
    focusRequest,
    elementIdOf,
    { onStart: hold, onLanded: release }
  )

  return {
    newBelowCount,
    scrollToLatest,
    loadAbove,
    loadBelow,
    holdForOverlay,
    highlightedMessageId,
    focusMessage
  }
}
