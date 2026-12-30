import { useToast } from 'primevue/usetoast'
import { MESSAGES_ID } from '../constants/conversationLayout.js'
import { i18n } from '../i18n/index.js'
import { useBandSpaceChatStore } from '../store/bandSpace/bandSpaceChat.js'
import { chatActionErrorMessage } from '../utils/chatSendError.js'
import { useActionToast } from './useActionToast.js'

/** The text box and what stands over it, a reply or a long draft included: the toast would cover them. */
function heightBelowMessages() {
  const messages = document.getElementById(MESSAGES_ID)

  return messages ? window.innerHeight - messages.getBoundingClientRect().bottom : 0
}

/**
 * Pinning a chat message, shared by the message list and the pinned bar (#969).
 *
 * Both offer the same action on the same message, so the wording and the failure handling live here
 * rather than twice: the ten pin cap and a space pending deletion both answer 409 with a French
 * sentence meant to be shown as it is.
 *
 * Unpinning is for the whole band, so it can be undone (#1674). That is a new pin, on top of the others and
 * by whoever undid it: the server keeps nothing of the old one.
 *
 * @param {string} bandSpaceId
 */
export function useChatPin(bandSpaceId) {
  const chatStore = useBandSpaceChatStore()
  const toast = useToast()
  const actionToast = useActionToast()

  function isPending(message) {
    return chatStore.pendingPinMessageId === message.id
  }

  async function togglePin(message) {
    if (isPending(message)) return
    const { id, is_pinned: isUnpin } = message
    const isDone = await run(isUnpin ? chatStore.unpinMessage : chatStore.pinMessage, id)
    if (isUnpin && isDone) offerUndo(id)
  }

  /** @returns {Promise<boolean>} whether the server took it */
  async function run(call, messageId) {
    try {
      await call(bandSpaceId, messageId)

      return true
    } catch (e) {
      toast.add({
        severity: 'error',
        summary: chatActionErrorMessage(e, i18n.global.t('band_space_chat.pin.failed')),
        life: 5000
      })

      return false
    }
  }

  function offerUndo(messageId) {
    actionToast.show(
      i18n.global.t('band_space_chat.pin.unpinned'),
      {
        label: i18n.global.t('band_space_chat.pin.undo'),
        run: () => run(chatStore.pinMessage, messageId),
        // Not once somebody pinned it again.
        isAvailable: () => !chatStore.pinnedMessages.some((pinned) => pinned.id === messageId)
      },
      { raisedBy: heightBelowMessages() }
    )
  }

  return { isPending, togglePin }
}
