import { useToast } from 'primevue/usetoast'
import { i18n } from '../i18n/index.js'
import { useBandSpaceChatStore } from '../store/bandSpace/bandSpaceChat.js'
import { chatActionErrorMessage } from '../utils/chatSendError.js'

/**
 * Pinning a chat message, shared by the message list and the pinned bar (#969).
 *
 * Both offer the same action on the same message, so the wording and the failure handling live here
 * rather than twice: the ten pin cap and a space pending deletion both answer 409 with a French
 * sentence meant to be shown as it is.
 *
 * @param {string} bandSpaceId
 */
export function useChatPin(bandSpaceId) {
  const chatStore = useBandSpaceChatStore()
  const toast = useToast()

  function isPending(message) {
    return chatStore.pendingPinMessageId === message.id
  }

  function actionLabel(message) {
    return message.is_pinned
      ? i18n.global.t('band_space_chat.pin.unpin')
      : i18n.global.t('band_space_chat.pin.pin')
  }

  async function togglePin(message) {
    try {
      if (message.is_pinned) {
        await chatStore.unpinMessage(bandSpaceId, message.id)

        return
      }
      await chatStore.pinMessage(bandSpaceId, message.id)
    } catch (e) {
      toast.add({
        severity: 'error',
        summary: chatActionErrorMessage(e, i18n.global.t('band_space_chat.pin.failed')),
        life: 5000
      })
    }
  }

  return { isPending, actionLabel, togglePin }
}
