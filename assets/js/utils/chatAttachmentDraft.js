import { i18n } from '../i18n/index.js'
import { attachmentTargetOf } from './chatAttachmentIdentifier.js'

/**
 * The chat composer's pending attachment list: the Band Space objects a message will point at, held
 * between the moment they are picked and the moment the message goes out (#971).
 *
 * Kept as plain functions over a plain array rather than inside the composer, because there is more
 * than one way in. The picker is the first; #972 adds a second by resolving a pasted Band Space URL,
 * and it has to answer a duplicate and a full list exactly the same way.
 */

/**
 * Mirrors ChatMessageCreate::MAX_ATTACHMENTS. Enforced here so the sixth pick is refused with a
 * sentence instead of being sent and answered with a 422.
 */
export const MAX_CHAT_ATTACHMENTS = 5

/** The refusal shown once the draft holds MAX_CHAT_ATTACHMENTS, by the composer and the picker alike. */
export function fullDraftMessage() {
  return i18n.global.t('band_space_chat.draft.full', { max: MAX_CHAT_ATTACHMENTS })
}

/**
 * @typedef {Object} DraftAttachment
 * @property {string} id the synthetic `<type>-<uuid>` identifier, which is what goes on the wire,
 *   with `@<Y-m-d>` for one date of a recurring agenda entry (#1547)
 * @property {string} type a BandSpaceSearchResultType value, for the chip's icon
 * @property {string} title what the chip reads
 * @property {string} [when] the date the picker chose, as the chip shows it
 */

/**
 * The draft with one more object in it, or the draft untouched and the reason why.
 *
 * Both refusals are the client half of a server rule: the cap is a 422 and a repeated reference is
 * a 422 too, since ChatMessageCreate refuses a duplicate rather than collapsing it. Catching them
 * here is what keeps those two 422s meaning « the client has a bug ».
 *
 * @param {ReadonlyArray<DraftAttachment>} draft
 * @param {{id?: string, type?: string, title?: string, when?: string}} candidate a
 *   BandSpaceSearchResult, or anything else carrying the same fields
 * @returns {{attachments: DraftAttachment[], error: string|null}}
 */
export function addToDraft(draft, candidate) {
  const attachments = [...draft]

  if (!candidate?.id || !candidate.type) {
    return { attachments, error: i18n.global.t('band_space_chat.draft.unusable') }
  }

  // One card per entry in a message, whatever its date: the server keys a duplicate the same way.
  const target = attachmentTargetOf(candidate.id)
  if (attachments.some((attachment) => attachmentTargetOf(attachment.id) === target)) {
    return { attachments, error: i18n.global.t('band_space_chat.draft.duplicate') }
  }

  if (attachments.length >= MAX_CHAT_ATTACHMENTS) {
    return { attachments, error: fullDraftMessage() }
  }

  const attachment = { id: candidate.id, type: candidate.type, title: candidate.title ?? '' }
  if (candidate.when) {
    attachment.when = candidate.when
  }
  attachments.push(attachment)

  return { attachments, error: null }
}

/**
 * @param {ReadonlyArray<DraftAttachment>} draft
 * @param {string} id
 * @returns {DraftAttachment[]}
 */
export function removeFromDraft(draft, id) {
  return draft.filter((attachment) => attachment.id !== id)
}

/**
 * What the draft holds after a send attempt.
 *
 * Emptied when the message went out, and kept exactly as it was when it did not. The composer
 * deliberately keeps the text on a failure so the member can retry, and references picked one by one
 * are worth more than the text: losing them would mean reopening the picker and searching for each
 * of them again.
 *
 * @param {ReadonlyArray<DraftAttachment>} draft
 * @param {boolean} wasSent
 * @returns {DraftAttachment[]}
 */
export function draftAfterSend(draft, wasSent) {
  return wasSent ? [] : [...draft]
}

/**
 * The identifiers the POST carries, which are the synthetic ones the search endpoint handed out in
 * the first place: no translation, which is why the picker can write what the palette reads.
 *
 * @param {ReadonlyArray<DraftAttachment>} draft
 * @returns {string[]}
 */
export function draftIdentifiers(draft) {
  return draft.map((attachment) => attachment.id)
}

/**
 * What the draft points at, dates left out: a search row whose object is already in the draft reads
 * « Joint », whichever date of it was taken.
 *
 * @param {ReadonlyArray<DraftAttachment>} draft
 * @returns {string[]}
 */
export function draftTargets(draft) {
  return draft.map((attachment) => attachmentTargetOf(attachment.id))
}

/**
 * Whether the composer has anything to send: some text, or at least one attachment, since a message
 * may carry references alone. The same rule ChatMessageCreate applies to `content`.
 *
 * @param {string} content the composer's text, in the stored format
 * @param {ReadonlyArray<DraftAttachment>} draft
 * @returns {boolean}
 */
export function canSendDraft(content, draft) {
  return content.trim() !== '' || draft.length > 0
}
