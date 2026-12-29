import { useMediaQuery } from '@vueuse/core'
import { computed, ref, watch } from 'vue'

/**
 * What is open over a message of the conversation, one thing on one message at a time: its « ⋮ » menu, the
 * emoji picker, or where there is no hover to reveal their buttons, the sheet that holds both.
 *
 * The message is read back from the list by id, so what is open follows it as it changes (a reaction, an
 * edit, a pin), and closes with it.
 *
 * @param {() => ReadonlyArray<{id: string, is_deleted?: boolean}>} messages the conversation's messages
 */
export function useMessageOverlay(messages) {
  const actionsInSheet = useMediaQuery('(hover: none)')
  /** @type {import('vue').Ref<'menu'|'picker'|'sheet'|null>} */
  const overlay = ref(null)
  // Kept once closed: the sheet still shows the message while it slides away.
  const overlayMessageId = ref(null)
  const overlayMessage = computed(
    () =>
      messages().find((message) => message.id === overlayMessageId.value && !message.is_deleted) ??
      null
  )

  function openOverlay(kind, message) {
    overlayMessageId.value = message.id
    overlay.value = kind
  }

  /** Only what it names: a menu that finishes closing must not close what was opened since. */
  function closeOverlay(kind, messageId) {
    if (overlay.value === kind && overlayMessageId.value === messageId) overlay.value = null
  }

  /** What is open over this message, or null. */
  function overlayOf(message) {
    return message.id === overlayMessageId.value ? overlay.value : null
  }

  // Gone from the list (a refetch, another conversation) or deleted: its actions would point at nothing.
  watch(overlayMessage, (message) => {
    if (!message) overlay.value = null
  })
  // A mouse plugged in or taken away: the buttons and the sheet replace each other.
  watch(actionsInSheet, () => {
    overlay.value = null
  })

  return { actionsInSheet, overlay, overlayMessage, openOverlay, closeOverlay, overlayOf }
}
