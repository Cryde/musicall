/**
 * Where a live signal on the user's own topic goes. One topic carries every kind of update and the SSE
 * frame never says which topic matched, so the payload's `type` is the only router.
 *
 * Out of the store so the routing tests without Pinia: the store supplies the handlers, this decides
 * which of them run.
 *
 * @param {object | null} payload the update's body, or null on a reconnect, where anything published
 *   while we were down is gone for good and everything is refreshed
 * @param {object} handlers
 * @param {() => unknown} handlers.refreshBell
 * @param {(message: {threadId: string | null, messageId: string | null}) => unknown} handlers.inboxMessage
 * @param {() => unknown} handlers.refreshInbox
 * @param {(message: {bandSpaceId: string | null, messageId: string | null}) => unknown} handlers.chatMessage
 * @param {(bandSpaceId: string) => unknown} handlers.chatRead
 * @param {(change: {bandSpaceId: string, messageId: string, change: string}) => unknown} handlers.chatMessageChanged
 * @param {(typing: {bandSpaceId: string, userId: string}) => unknown} handlers.chatTyping
 * @param {(typing: {threadId: string, userId: string}) => unknown} handlers.inboxTyping
 * @param {(threadId: string) => unknown} handlers.inboxRead
 * @param {(change: {threadId: string, messageId: string, change: string}) => unknown} handlers.inboxMessageChanged
 * @param {(bandSpaceId: string) => unknown} handlers.chatPresence
 * @param {(threadId: string) => unknown} handlers.inboxPresence
 * @param {(change: {bandSpaceId: string, module: string} | null) => unknown} handlers.bandSpaceChanged
 */
export function routeLiveSignal(payload, handlers) {
  const type = payload?.type ?? null

  if (type === null || type === 'notification') {
    handlers.refreshBell()
  }
  if (type === null || type === 'band_space_message') {
    // A Band Space channel. The band chat refetches it wherever it is shown, the Band Space tab or
    // « Messages » (#1244).
    //
    // The chat store refreshes the sidebar badge itself, because whether the member is looking at
    // the conversation is also what decides whether the signal marks it read.
    handlers.chatMessage({
      bandSpaceId: payload?.band_space_id ?? null,
      messageId: payload?.message_id ?? null
    })
  }
  if (type === null || type === 'message') {
    // The message store refreshes the badges itself, for the same reason as the chat store.
    handlers.inboxMessage({
      threadId: payload?.thread_id ?? null,
      messageId: payload?.message_id ?? null
    })
  }
  if (type === 'band_space_message') {
    // The inbox lists the channels too, and what the reader sent comes back without the preview its row shows.
    // Not on a reconnect, where the branch above has read the list (#1611).
    handlers.refreshInbox()
  }
  // Somebody else read a channel (#977). Only the band space tab draws « Vu par », so the inbox never
  // hears it, and nothing here touches a badge: their read is not new content for you. Not part of
  // a reconnect either, which already refetches the chat through the message branch above.
  if (type === 'band_space_chat_read' && payload.band_space_id) {
    handlers.chatRead(payload.band_space_id)
  }
  // A message on screen changed in place: a reaction, an edit, a delete, a pin (#1056). Like a read,
  // nothing here touches a badge or marks anything read, since none of it is new content.
  // Somebody is writing (#1040): the chat tab alone shows it, and it is not new content either.
  // Somebody opened or closed the chat (#1040): ask again who is online, and nothing else.
  if (type === 'band_space_presence' && payload.band_space_id) {
    handlers.chatPresence(payload.band_space_id)
  }
  if (type === 'band_space_typing' && payload.band_space_id && payload.user_id) {
    handlers.chatTyping({ bandSpaceId: payload.band_space_id, userId: payload.user_id })
  }
  // The same for a direct conversation (#1242), which only the inbox shows.
  if (type === 'message_typing' && payload.thread_id && payload.user_id) {
    handlers.inboxTyping({ threadId: payload.thread_id, userId: payload.user_id })
  }
  // The other person read a direct conversation (#1243): « Vu » may have changed. Like a channel read,
  // no badge and no message handler, which would mark the conversation read and answer the signal.
  if (type === 'message_read' && payload.thread_id) {
    handlers.inboxRead(payload.thread_id)
  }
  // A message of a direct conversation changed in place (#1245), the band chat's change below for two.
  if (type === 'message_changed' && payload.thread_id && payload.message_id) {
    handlers.inboxMessageChanged({
      threadId: payload.thread_id,
      messageId: payload.message_id,
      change: payload.change ?? null
    })
  }
  // The other person opened or closed a direct conversation (#1246): the band chat's presence, for two.
  if (type === 'message_presence' && payload.thread_id) {
    handlers.inboxPresence(payload.thread_id)
  }
  // A module of a space changed (#1102, #1157): the screen showing it refetches. A reconnect reaches
  // every screen, since whatever was published while we were down is gone.
  if (type === null) {
    handlers.bandSpaceChanged(null)
  }
  if (type === 'band_space_changed' && payload.band_space_id && payload.module) {
    handlers.bandSpaceChanged({ bandSpaceId: payload.band_space_id, module: payload.module })
  }
  if (type === 'band_space_message_changed' && payload.band_space_id && payload.message_id) {
    handlers.chatMessageChanged({
      bandSpaceId: payload.band_space_id,
      messageId: payload.message_id,
      change: payload.change ?? null
    })
  }
}
