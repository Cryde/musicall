/** PrimeIcons draws it pointing right, and an answer points back at what it answers. */
export const REPLY_ICON = 'pi-reply -scale-x-100'

/**
 * What the reader can do with a message besides reacting to it, in the Android app's order. The « ⋮ »
 * menu and the sheet of a phone both draw this list, so an action cannot be in one and not in the other.
 *
 * @param {{is_pinned?: boolean}} message
 * @param {object} allowed what allowedActions() of the conversation answers for it
 * @returns {Array<{key: string, icon: string, labelKey: string, isDanger?: boolean, isDisabled?: boolean}>}
 */
export function messageActionItems(message, allowed) {
  return [
    allowed.canReply && {
      key: 'reply',
      icon: REPLY_ICON,
      labelKey: 'band_space_chat.reply.action'
    },
    allowed.canCopy && { key: 'copy', icon: 'pi-copy', labelKey: 'message.actions.copy' },
    allowed.canEdit && {
      key: 'edit',
      icon: 'pi-pencil',
      labelKey: 'band_space_chat.message_list.edit'
    },
    allowed.canPin && {
      key: 'pin',
      icon: message.is_pinned ? 'pi-bookmark-fill' : 'pi-bookmark',
      labelKey: message.is_pinned ? 'band_space_chat.pin.unpin' : 'band_space_chat.pin.pin',
      isDisabled: allowed.isPinPending
    },
    allowed.canCreateTask && {
      key: 'createTask',
      icon: 'pi-check-square',
      labelKey: 'band_space_chat.message_list.create_task',
      isDisabled: allowed.isTaskPending
    },
    allowed.canReport && {
      key: 'report',
      icon: 'pi-flag',
      labelKey: 'band_space_chat.message_list.report',
      isDanger: true
    },
    // Last, as in the app: the one action that cannot be taken back.
    allowed.canDelete && {
      key: 'delete',
      icon: 'pi-trash',
      labelKey: 'band_space_chat.message_list.delete',
      isDanger: true
    }
  ].filter(Boolean)
}

/** The same without the reply, which has a button of its own beside « ⋮ ». */
export function messageMenuItems(message, allowed) {
  return messageActionItems(message, allowed).filter(({ key }) => key !== 'reply')
}
