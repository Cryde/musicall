import { i18n } from '../i18n/index.js'
import { nameInSentence } from './chatReactors.js'
import { nameList } from './nameList.js'

/**
 * What a poll card in the chat works out (#1644), from the `poll` object the API puts on a message.
 * `vote_count` and `voters` are null while the results are hidden.
 */

/** The same bounds as the server's, see ChatPoll and ChatPollOption. */
export const POLL_MIN_OPTIONS = 2
export const POLL_MAX_OPTIONS = 20
export const POLL_QUESTION_MAX_LENGTH = 255
export const POLL_OPTION_MAX_LENGTH = 100

/** The result a message gives (#1645), null once its poll is deleted: only its text is then left. */
export function pollResultOf(message) {
  return message.reply_to?.is_deleted ? null : (message.poll_result ?? null)
}

/** Whether a message is a poll or the result of one: a card, in place of the bubble. */
export function isPollMessage(message) {
  return Boolean(message.poll || pollResultOf(message))
}

/** Whoever has not answered yet, all of them: nameList()'s « et 2 autres » would not say who to wait for. */
export function notAnsweredNames(poll, viewerId) {
  return poll.not_answered.map((member) => nameInSentence(member, viewerId)).join(', ')
}

/** How many members a poll asks: those who answered, then those who have not. */
export function pollMemberCount(poll) {
  return poll.answered.length + poll.not_answered.length
}

/**
 * How far an answer's row is filled, in percent of the members rather than of the votes: with several
 * answers each, the shares of the votes would say nothing of how many members agree.
 */
export function pollShare(poll, option) {
  return ((option.vote_count ?? 0) / pollMemberCount(poll)) * 100
}

/** The answers most chosen first. */
export function optionsByVotes(poll) {
  return poll.options.toSorted((a, b) => b.vote_count - a.vote_count)
}

/**
 * The answers of a closed poll most chosen first, each with its place (#1645): answers level on votes
 * share theirs, and none has one when nobody voted.
 */
export function rankedOptions(poll) {
  const options = optionsByVotes(poll)
  const hasVotes = options[0].vote_count > 0

  return options.map((option) => ({
    ...option,
    rank: hasVotes ? options.findIndex((other) => other.vote_count === option.vote_count) + 1 : null
  }))
}

export function addedByLabel(option, viewerId) {
  return option.added_by
    ? i18n.global.t('band_space_chat.poll.added_by', {
        name: nameInSentence(option.added_by, viewerId)
      })
    : null
}

/** An answer's accessible name: the bar, the pictures and the count, which only the eye reads. */
export function pollOptionLabel(option, viewerId) {
  const parts = [
    option.label,
    option.is_winner ? i18n.global.t('band_space_chat.poll_result.winner') : null,
    addedByLabel(option, viewerId)
  ]
  if (option.vote_count !== null) {
    const votes = i18n.global.t('band_space_chat.poll.votes', option.vote_count)
    const names = nameList(option.voters.map((voter) => nameInSentence(voter, viewerId)))
    parts.push(
      names ? i18n.global.t('band_space_chat.poll.votes_by', { votes, people: names }) : votes
    )
  }

  return parts.filter(Boolean).join(', ')
}

export function chosenOptionIds(poll) {
  return poll.options.filter((option) => option.is_my_vote).map((option) => option.id)
}

/** The viewer's whole answer once they tapped this one, which is what the server takes. */
export function choiceAfterTap(poll, optionId) {
  const chosen = chosenOptionIds(poll)
  if (chosen.includes(optionId)) {
    return chosen.filter((id) => id !== optionId)
  }

  return poll.allows_multiple ? [...chosen, optionId] : [optionId]
}

/**
 * The poll with the viewer's answer replaced by this one and everybody else's left alone, so it serves
 * the vote shown at once, its undoing, and a copy read before the vote reached the server.
 *
 * @param {object} poll
 * @param {string[]} optionIds
 * @param {string|undefined} viewerId unknown while the profile loads, which leaves the names as they are
 */
export function withMyVotes(poll, optionIds, viewerId) {
  const viewer = [...poll.answered, ...poll.not_answered].find((member) => member.id === viewerId)
  const isIn = (members) => members.some((member) => member.id === viewerId)
  const without = (members) => members.filter((member) => member.id !== viewerId)
  /** Kept in place when already there, or every tap would reorder the names. */
  const having = (members) => (viewer && !isIn(members) ? [...members, viewer] : members)

  const options = poll.options.map((option) => {
    const isMyVote = optionIds.includes(option.id)
    if (option.is_my_vote === isMyVote) return option
    // Hidden results stay hidden from the voter too.
    if (option.vote_count === null) return { ...option, is_my_vote: isMyVote }

    return {
      ...option,
      is_my_vote: isMyVote,
      vote_count: option.vote_count + (isMyVote ? 1 : -1),
      voters: isMyVote ? having(option.voters) : without(option.voters)
    }
  })
  const hasAnswered = optionIds.length > 0

  return {
    ...poll,
    options,
    answered: hasAnswered ? having(poll.answered) : without(poll.answered),
    not_answered: hasAnswered ? without(poll.not_answered) : having(poll.not_answered)
  }
}

/** The held messages with one poll changed. A closed one is final: whatever lands late leaves it alone. */
export function withPollChanged(messages, messageId, changePoll) {
  return messages.map((message) =>
    message.id === messageId && message.poll && !message.poll.closed_datetime
      ? { ...message, poll: changePoll(message.poll) }
      : message
  )
}
