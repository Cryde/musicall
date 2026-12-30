import { colon } from '../i18n/formatLocale.js'
import { i18n } from '../i18n/index.js'
import { absentLabel, slotLabel } from './chatPollSlot.js'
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

/** Whether it asks for a date (#1646): the answers of such a poll, and of its result, all carry a `slot`. */
export function isDatePoll(poll) {
  return poll.options[0].slot !== undefined
}

/** An answer in the reader's language, « Aucune ne me va » and the slots being the server's own words. */
export function optionText(option) {
  if (option.is_none) return i18n.global.t('band_space_chat.poll.none')

  return option.slot ? slotLabel(option.slot) : option.label
}

/** Whether a member can propose one more answer. « Aucune ne me va » takes nobody's place. */
export function canAddOption(poll) {
  return (
    poll.allows_member_options &&
    poll.options.filter((option) => !option.is_none).length < POLL_MAX_OPTIONS
  )
}

/** The answer a result puts first, or null on a tie and when nobody voted. */
export function onlyWinner(result) {
  const winners = result.options.filter((option) => option.is_winner)

  return winners.length === 1 ? winners[0] : null
}

/** A poll or its result in words, for whoever hears the message rather than its card. */
export function pollText(message) {
  const result = pollResultOf(message)
  if (result) return pollResultText(result)

  const { poll } = message
  const kind = isDatePoll(poll) ? 'band_space_chat.poll.kind_dates' : 'band_space_chat.poll.kind'
  const answers = poll.closed_datetime
    ? i18n.global.t('band_space_chat.poll.closed_count', poll.answered.length)
    : i18n.global.t(
        'band_space_chat.poll.answered_count',
        { total: pollMemberCount(poll) },
        poll.answered.length
      )

  return `${i18n.global.t(kind)}${colon()} ${poll.question}, ${answers}`
}

function pollResultText(result) {
  return `${i18n.global.t('band_space_chat.poll_result.label', { question: result.question })}, ${pollOutcome(result)}`
}

/** What was kept says more than what came first: the band may have kept another date. */
function pollOutcome(result) {
  const kept = result.options.filter((option) => option.slot?.is_kept)
  if (kept.length > 0) return outcomeText('band_space_chat.poll.kept', kept)

  const winners = result.options.filter((option) => option.is_winner)
  if (winners.length > 0) return outcomeText('band_space_chat.poll_result.winner', winners)

  return i18n.global.t('band_space_chat.poll_result.none')
}

function outcomeText(labelKey, options) {
  return `${i18n.global.t(labelKey)}${colon()} ${options.map(optionText).join(', ')}`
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

/** The answers most chosen first, « Aucune ne me va » after them all: it cannot win. */
export function optionsByVotes(poll) {
  return poll.options.toSorted(
    (a, b) => Boolean(a.is_none) - Boolean(b.is_none) || b.vote_count - a.vote_count
  )
}

/**
 * The answers of a closed poll most chosen first, each with its place (#1645): answers level on votes
 * share theirs, and none has one when nobody voted. Neither has a slot kept, which says so instead, nor
 * « Aucune ne me va », left out when nobody chose it.
 */
export function rankedOptions(poll) {
  const options = optionsByVotes(poll).filter((option) => !option.is_none || option.vote_count > 0)
  const hasVotes = options[0].vote_count > 0

  return options.map((option) => ({
    ...option,
    rank:
      hasVotes && !option.is_none && !option.slot?.is_kept
        ? options.findIndex((other) => other.vote_count === option.vote_count) + 1
        : null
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
    optionText(option),
    option.slot ? absentLabel(option.slot.absent) : null,
    option.slot?.is_kept ? i18n.global.t('band_space_chat.poll.kept') : null,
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

/**
 * The viewer's whole answer once they tapped this one, which is what the server takes. « Aucune ne me va »
 * and a slot take each other's place.
 */
export function choiceAfterTap(poll, optionId) {
  const chosen = chosenOptionIds(poll)
  if (chosen.includes(optionId)) {
    return chosen.filter((id) => id !== optionId)
  }

  const noneId = poll.options.find((option) => option.is_none)?.id
  if (!poll.allows_multiple || optionId === noneId) return [optionId]

  return [...chosen.filter((id) => id !== noneId), optionId]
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
