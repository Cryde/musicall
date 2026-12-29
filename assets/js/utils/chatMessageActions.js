/**
 * Which chat message the delete endpoint will accept, decided on what the list already holds.
 *
 * The server still has the last word; working it out here is only what lets the bubble show a bin
 * on the messages that can take one, instead of every member hovering a control that answers 403.
 */

/**
 * Mirrors ChatMessageDeleteProcessor: the author, or an administrator of the band space. A direct
 * conversation has no administrator, so MessageDeleteProcessor is the author alone (#1245). A message
 * that is already a tombstone takes nobody's delete, which is the 404 both endpoints answer with.
 *
 * Authorship is decided by the caller rather than by comparing ids here, and deliberately. The chat
 * pane already has one notion of « mine », the one that colours the bubble, and the profile that
 * carries the viewer's id arrives asynchronously: checkAuthInfo() fills `user` from the token and
 * calls fetchUserProfile() without awaiting it, so on a first render an id comparison finds nothing
 * and hides the author's own bin until the fetch lands.
 *
 * @param {{is_deleted?: boolean}} message
 * @param {boolean} isAuthor Whether the viewer wrote this message.
 * @param {boolean} isAdmin Whether the viewer administrates the band space.
 * @returns {boolean}
 */
export function canDeleteChatMessage(message, isAuthor, isAdmin) {
  if (!message || message.is_deleted) {
    return false
  }

  return isAuthor || isAdmin
}

/**
 * « Répondre » (#1377): any member, on any message still there. Not while an edit box is open, since
 * a reply and an edit would share the composer's attention.
 *
 * @param {{is_deleted?: boolean}} message
 * @param {boolean} isEditing Whether the viewer has an edit box open in this conversation.
 * @returns {boolean}
 */
export function canReplyToChatMessage(message, isEditing) {
  return Boolean(message) && !message.is_deleted && !isEditing
}

/**
 * Reading, so allowed even where nothing can be written: a photo or a card alone has no text to take.
 *
 * @param {{is_deleted?: boolean, content?: string}} message
 * @returns {boolean}
 */
export function canCopyChatMessage(message) {
  return !message.is_deleted && Boolean(message.content)
}

/**
 * The server sends `editable_content` only on the messages it will accept a PATCH for, so asking it is
 * asking the one authority there is. A message deleted on screen keeps it until the next refetch.
 *
 * @param {{is_deleted?: boolean, editable_content?: string}} message
 * @returns {boolean}
 */
export function canEditChatMessage(message) {
  return !message.is_deleted && typeof message.editable_content === 'string'
}

/**
 * Anybody else's message, as long as there is still something to report.
 *
 * @param {{is_deleted?: boolean}} message
 * @param {boolean} isAuthor Whether the viewer wrote this message.
 * @returns {boolean}
 */
export function canReportChatMessage(message, isAuthor) {
  return !message.is_deleted && !isAuthor
}
