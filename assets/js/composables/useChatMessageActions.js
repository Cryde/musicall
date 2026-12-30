import { useConfirm } from 'primevue/useconfirm'
import { useToast } from 'primevue/usetoast'
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { chatActionErrorMessage } from '../utils/chatSendError.js'
import { htmlToText } from '../utils/messageText.js'

/**
 * Editing, copying, deleting and reacting to a message, in the band chat (#966, #967) and in a direct conversation (#1245).
 * The store behind each list does the call; this holds what the screen needs around it.
 *
 * @param {object} options
 * @param {() => ReadonlyArray<object>} options.messages the messages on screen
 * @param {(messageId: string, content: string) => Promise<unknown>} options.edit
 * @param {(messageId: string) => Promise<unknown>} options.remove
 * @param {() => string|null} options.reactionError why the last reaction was put back, from the store
 */
export function useChatMessageActions({ messages, edit, remove, reactionError }) {
  const { t } = useI18n()
  const confirm = useConfirm()
  const toast = useToast()

  const editingId = ref(null)
  /** The stored `@[uuid]` format, which is what the editor reads and writes and what gets sent. */
  const editContent = ref('')
  const isSaving = ref(false)
  const saveError = ref('')

  /**
   * Both sides trimmed, not just the typed one: a contenteditable settles on whatever trailing
   * whitespace the browser wants, so comparing it against an untrimmed stored string would light up
   * « Enregistrer » on a message nobody touched and paint « modifié » for nothing.
   */
  const hasEditChanges = computed(() => {
    if (editingId.value === null) {
      return false
    }

    const trimmed = editContent.value.trim()
    if (trimmed === '') {
      return false
    }

    const held = messages().find((message) => message.id === editingId.value)

    return trimmed !== (held?.editable_content ?? '').trim()
  })

  function startEdit(message) {
    editingId.value = message.id
    editContent.value = message.editable_content
    saveError.value = ''
  }

  function cancelEdit() {
    editingId.value = null
    editContent.value = ''
    saveError.value = ''
  }

  /**
   * The box stays open when the save fails, which is the whole reason this awaits rather than closing
   * on the click: with mentions in it, losing the edit means picking every member again.
   */
  async function saveEdit() {
    if (!hasEditChanges.value || isSaving.value) {
      return
    }

    const savingId = editingId.value
    isSaving.value = true
    saveError.value = ''

    try {
      await edit(savingId, editContent.value.trim())
      // Unless another box was opened meanwhile, in another conversation: that one is not done.
      if (editingId.value === savingId) cancelEdit()
    } catch (e) {
      console.error('Failed to edit the message:', e)
      if (editingId.value === savingId) {
        saveError.value = chatActionErrorMessage(e, t('band_space_chat.message_list.edit_failed'))
      }
    } finally {
      isSaving.value = false
    }
  }

  // The rendered text, mentions as names: `editable_content` keeps the band chat's `@[uuid]` tokens.
  async function copyText(message) {
    try {
      await navigator.clipboard.writeText(htmlToText(message.content))
      toast.add({ severity: 'success', summary: t('message.actions.copied'), life: 2000 })
    } catch {
      toast.add({ severity: 'error', summary: t('message.actions.copy_failed'), life: 3000 })
    }
  }

  function confirmDelete(message) {
    confirm.require({
      message: t('band_space_chat.message_list.delete_confirm_message'),
      header: t('band_space_chat.message_list.delete_confirm_header'),
      icon: 'pi pi-exclamation-triangle',
      // On « Annuler » first: the Enter that chose « Supprimer » in the menu must not also confirm it.
      defaultFocus: 'reject',
      rejectProps: {
        label: t('band_space_chat.message_list.delete_confirm_reject'),
        severity: 'secondary',
        outlined: true
      },
      acceptLabel: t('band_space_chat.message_list.delete_confirm_accept'),
      acceptClass: 'p-button-danger',
      accept: () => handleDelete(message)
    })
  }

  /**
   * The failure is shown rather than swallowed: the bubble stays exactly as it was, so without a toast
   * a refused delete looks like a click that did nothing.
   */
  async function handleDelete(message) {
    try {
      await remove(message.id)
    } catch (e) {
      console.error('Failed to delete the message:', e)
      showError(chatActionErrorMessage(e, t('band_space_chat.message_list.delete_failed')))
    }
  }

  function showError(summary) {
    toast.add({ severity: 'error', summary, life: 5000 })
  }

  // A toast, since the message reacted to can be anywhere in the conversation.
  watch(reactionError, (message) => {
    if (message) showError(message)
  })

  return {
    editingId,
    editContent,
    isSaving,
    saveError,
    hasEditChanges,
    startEdit,
    cancelEdit,
    saveEdit,
    copyText,
    confirmDelete
  }
}
