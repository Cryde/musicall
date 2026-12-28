import { chosenOptionIds, isDatePoll, pollMemberCount } from './chatPoll.js'

/** What the open polls bar of the band chat works out (#1647), from what the `open_polls` endpoint lists. */

/**
 * The bar once a poll changed on its card, without waiting for the server to be asked again. A poll closed,
 * or gone with its message, leaves it.
 *
 * @param {object[]} openPolls
 * @param {string} messageId
 * @param {object|null} poll the message's `poll`, as it now stands
 */
export function withOpenPollChanged(openPolls, messageId, poll) {
  if (!poll || poll.closed_datetime) {
    return openPolls.filter((openPoll) => openPoll.message_id !== messageId)
  }

  return openPolls.map((openPoll) =>
    openPoll.message_id === messageId
      ? {
          ...openPoll,
          answered_count: poll.answered.length,
          member_count: pollMemberCount(poll),
          has_answered: chosenOptionIds(poll).length > 0
        }
      : openPoll
  )
}

/** How many still wait for the viewer's answer: what the folded bar says first. */
export function waitingPollCount(openPolls) {
  return openPolls.filter((openPoll) => !openPoll.has_answered).length
}

/** A date poll leaves the bar once its last slot has passed (#1646), though it stays open. */
function belongsOnBar(poll) {
  return (
    !poll.closed_datetime &&
    (!isDatePoll(poll) || poll.options.some((option) => option.slot && !option.slot.is_past))
  )
}

/** Whether the conversation holds a poll the bar should list and does not, which is how a new one shows. */
export function holdsUnlistedPoll(messages, openPolls) {
  const listedIds = new Set(openPolls.map((openPoll) => openPoll.message_id))

  return messages.some(
    (message) => message.poll && belongsOnBar(message.poll) && !listedIds.has(message.id)
  )
}
