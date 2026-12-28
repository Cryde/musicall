import { MAX_CHAT_ATTACHMENTS } from './chatAttachmentDraft.js'
import { optionsByVotes } from './chatPoll.js'

/** What « Quel créneau garder ? » works out (#1646), once the votes of a date poll can be read. */

/** One card each, in the message that says the result. */
export const MAX_KEPT_SLOTS = MAX_CHAT_ATTACHMENTS
/** The same bounds as the server's. */
export const EVENT_TITLE_MAX_LENGTH = 255
export const EVENT_LOCATION_MAX_LENGTH = 255

/** The slots that can still take place, most chosen first, then by date. */
export function slotsToChoose(poll) {
  return optionsByVotes(poll).filter((option) => option.slot && !option.slot.is_past)
}

/** The ticked slots still to choose from: one may begin, and leave the list, while the dialog is open. */
export function stillOffered(optionIds, slots) {
  return optionIds.filter((id) => slots.some((option) => option.id === id))
}

/** What the dialog opens on: the slot most chosen, or none when nobody can make any of them. */
export function closingDraft(poll) {
  const [best] = slotsToChoose(poll)

  return {
    optionIds: best?.vote_count > 0 ? [best.id] : [],
    title: poll.question.slice(0, EVENT_TITLE_MAX_LENGTH),
    location: ''
  }
}

/**
 * The slots to keep as the API takes them, or null while there is nothing to put in the agenda.
 *
 * @returns {{option_ids: string[], title: string, location: string|null}|null}
 */
export function keptSlotsFromDraft(draft) {
  const title = draft.title.trim()
  if (!title || draft.optionIds.length === 0) return null

  return { option_ids: draft.optionIds, title, location: draft.location.trim() || null }
}
