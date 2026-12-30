/**
 * Whether the reader of a conversation follows its newest message, and what they have not seen below.
 * Shared by the band chat and the direct conversations through useConversationScroll().
 */

/** Within a screenful of the end, which is close enough to count as following the conversation. */
const FOLLOWING_THRESHOLD_PX = 120

/** @param {{scrollTop: number, scrollHeight: number, clientHeight: number}} view the scrolling element */
export function isNearBottom(view) {
  return distanceToBottom(view) < FOLLOWING_THRESHOLD_PX
}

function distanceToBottom({ scrollTop, scrollHeight, clientHeight }) {
  return scrollHeight - scrollTop - clientHeight
}

/**
 * The end of what is held that the reader scrolls to, once within a screen of it. Being near is not enough, or a
 * conversation that opens near its first message would load without being read.
 *
 * @param {number} previousScrollTop
 * @param {{scrollTop: number, scrollHeight: number, clientHeight: number}} view
 * @returns {'older'|'newer'|null}
 */
export function endApproached(previousScrollTop, view) {
  if (view.scrollTop < previousScrollTop && view.scrollTop < view.clientHeight) return 'older'
  if (view.scrollTop > previousScrollTop && distanceToBottom(view) < view.clientHeight)
    return 'newer'

  return null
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

/** The list's own padding: at the first or the last message, the scroll goes all the way. */
const REVEAL_MARGIN_PX = 16

/**
 * The scroll that brings what takes the focus into the list, by the least it takes. A message taller than
 * the list shows its start.
 *
 * @param {number} scrollTop the list's now
 * @param {{top: number, height: number}} view the list's box on screen
 * @param {{top: number, height: number}} target
 */
export function scrollTopRevealing(scrollTop, view, target) {
  const pastTop = target.top - view.top - REVEAL_MARGIN_PX
  const pastBottom = target.top + target.height - (view.top + view.height) + REVEAL_MARGIN_PX
  if (pastTop < 0) return scrollTop + pastTop

  return scrollTop + Math.max(0, Math.min(pastBottom, pastTop))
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
