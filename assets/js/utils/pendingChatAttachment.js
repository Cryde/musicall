/**
 * The chip « Envoyer dans la discussion » hands a space's chat composer (#1548), held while the chat
 * opens. One slot: whatever chat opens next takes it, so a later visit starts with an empty composer.
 */
let pending = null

/**
 * @param {string} bandSpaceId
 * @param {import('./chatAttachmentDraft.js').DraftAttachment} attachment
 */
export function holdChatAttachment(bandSpaceId, attachment) {
  pending = { bandSpaceId, attachment }
}

/**
 * The chip held for this space's chat, once.
 *
 * @param {string} bandSpaceId
 * @returns {import('./chatAttachmentDraft.js').DraftAttachment|null}
 */
export function takeChatAttachment(bandSpaceId) {
  const held = pending
  pending = null
  return held?.bandSpaceId === bandSpaceId ? held.attachment : null
}
