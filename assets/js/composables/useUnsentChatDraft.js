import { onBeforeUnmount, readonly, ref, watch } from 'vue'
import { useUserSecurityStore } from '../store/user/security.js'
import { addToDraft } from '../utils/chatAttachmentDraft.js'
import { onReload } from '../utils/draftsOverReload.js'
import { unsentChatDrafts } from '../utils/unsentDrafts.js'

/**
 * Keeps what a conversation's composer holds when it is left, and gives it back on return.
 *
 * @param {object} options
 * @param {unknown[]} options.draftKey the conversation, see unsentDrafts
 * @param {() => boolean} options.isBlank
 * @param {() => object} options.currentDraft in the shape unsentChatDrafts holds
 * @param {(draft: object) => void} options.putBack
 * @param {(error: Error) => void} options.onFailedAfterLeaving the message was still on its way then
 */
export function useUnsentChatDraft({
  draftKey,
  isBlank,
  currentDraft,
  putBack,
  onFailedAfterLeaving
}) {
  const userSecurityStore = useUserSecurityStore()
  // Of this composer alone: a slow upload locks no other conversation (#1683).
  const isSending = ref(false)
  let hasLeft = false

  function keep(draft) {
    // The session has expired, which has just forgotten every draft.
    if (!userSecurityStore.isAuthenticated) return
    const waiting = unsentChatDrafts.read(draftKey)
    unsentChatDrafts.keep(draftKey, waiting ? joined(waiting, draft) : draft)
  }

  // At once for what was left here, and later for a message still being sent then, which comes back if it
  // fails. Never over something typed meanwhile: it waits until that is gone. Taken out of the drafts, or
  // it would come back once sent.
  watch(
    [() => unsentChatDrafts.read(draftKey), isBlank],
    ([draft, hasRoom]) => {
      if (!draft || !hasRoom) return
      unsentChatDrafts.forget(draftKey)
      putBack(draft)
    },
    { immediate: true }
  )

  function keepWhatIsHeld() {
    // On its way: kept below if it fails, or a message that went out would come back as a draft.
    if (!isSending.value && !isBlank()) keep(currentDraft())
  }

  const forgetReload = onReload(keepWhatIsHeld)
  onBeforeUnmount(() => {
    hasLeft = true
    forgetReload()
    keepWhatIsHeld()
  })

  /**
   * For what is only ready once the conversation has been left, such as the recording that ended there.
   *
   * @returns {boolean} whether it was too late to hold it here
   */
  function keepIfLeft(draft) {
    if (hasLeft) keep(draft)
    return hasLeft
  }

  /** Sends the draft, and keeps it if that fails with nobody left on the conversation to resend it. */
  async function whileSending(draft, send) {
    isSending.value = true
    try {
      await send()
    } catch (e) {
      if (hasLeft) {
        keep(draft)
        onFailedAfterLeaving(e)
      }
      throw e
    } finally {
      isSending.value = false
    }
  }

  return { isSending: readonly(isSending), whileSending, keepIfLeft }
}

/** Two messages that never went out, as one. It has room for one photo and one voice note: the first of each. */
function joined(first, second) {
  return {
    content: [first.content, second.content].filter((text) => text.trim() !== '').join('\n'),
    attachments: second.attachments.reduce(
      (attachments, next) => addToDraft(attachments, next).attachments,
      first.attachments
    ),
    image: first.image ?? second.image,
    voiceNote: first.voiceNote ?? second.voiceNote
  }
}
