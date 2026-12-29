/**
 * Whether the reader of a conversation follows its newest message, and what they have not seen below.
 * Shared by the band chat and the direct conversations through useConversationScroll().
 */

/** Within a screenful of the end, which is close enough to count as following the conversation. */
const FOLLOWING_THRESHOLD_PX = 120

/** @param {{scrollTop: number, scrollHeight: number, clientHeight: number}} view the scrolling element */
export function isNearBottom({ scrollTop, scrollHeight, clientHeight }) {
  return scrollHeight - scrollTop - clientHeight < FOLLOWING_THRESHOLD_PX
}

/**
 * Only scrolling up stops the following. The distance alone cannot say it: content growing below, or a
 * composer growing over it, puts the bottom out of reach of a reader who never moved.
 *
 * @param {object} state
 * @param {boolean} state.wasFollowing
 * @param {number} state.previousScrollTop
 * @param {{scrollTop: number, scrollHeight: number, clientHeight: number}} state.view
 */
export function followsAfterScroll({ wasFollowing, previousScrollTop, view }) {
  return isNearBottom(view) || (wasFollowing && view.scrollTop >= previousScrollTop)
}

/**
 * The scroll that puts a message in the middle of the list, or its top at the top when it is taller.
 * The list only: `scrollIntoView` scrolls the page around it as well.
 *
 * @param {number} scrollTop the list's now
 * @param {{top: number, height: number}} view the list's box on screen
 * @param {{top: number, height: number}} message the message's
 */
export function scrollTopCentring(scrollTop, view, message) {
  const spaceAbove = Math.max(0, (view.height - message.height) / 2)
  return scrollTop + message.top - view.top - spaceAbove
}

/**
 * How many messages somebody else wrote after the last one the reader saw. None when that one is not
 * held: nothing has been seen yet, or the pane shows another part of the history.
 *
 * @param {ReadonlyArray<{id: string, is_deleted?: boolean}>} messages oldest first
 * @param {string|null} lastSeenId
 * @param {(message: object) => boolean} isMine
 */
export function unseenCount(messages, lastSeenId, isMine) {
  const lastSeenIndex = messages.findIndex((message) => message.id === lastSeenId)
  if (lastSeenIndex === -1) return 0

  return messages
    .slice(lastSeenIndex + 1)
    .filter((message) => !message.is_deleted && !isMine(message)).length
}
