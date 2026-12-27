import { choiceAfterTap, chosenOptionIds, withMyVotes, withPollChanged } from './chatPoll.js'

/**
 * The tap on an answer of a poll (#1644): shown at once, put back if the server refuses it.
 *
 * One request at a time per poll, each carrying the whole answer: ticking three answers in a row sends
 * the first, then the last state, and two requests can never land in the wrong order.
 *
 * @param {object} options
 * @param {(messageId: string) => object|undefined} options.findPoll the poll on screen, if still there
 * @param {(messageId: string, poll: object) => void} options.showPoll
 * @param {() => string|undefined} options.viewerId read at each tap, the profile arriving late
 * @param {(bandSpaceId: string, messageId: string, optionIds: string[]) => Promise<{poll: object}>} options.send
 * @param {ReturnType<import('./chatCardChanges.js').createCardChangeLedger>} options.changes keeps the
 *   vote on whatever is read while it is on its way
 */
export function createPollVoter({ findPoll, showPoll, viewerId, send, changes }) {
  /** message id => what the server last accepted, and what the viewer now wants */
  const pending = new Map()

  const answering = (messageId, optionIds) => (messages) =>
    withPollChanged(messages, messageId, (poll) => withMyVotes(poll, optionIds, viewerId()))

  /** Rejects when the server refused the vote, once it is put back, for the card to say why. */
  return async function vote(bandSpaceId, messageId, optionId) {
    const poll = findPoll(messageId)
    if (!poll || poll.closed_datetime) return

    const change = `poll:${messageId}`
    const wanted = choiceAfterTap(poll, optionId)
    changes.hold(change, answering(messageId, wanted))
    showPoll(messageId, withMyVotes(poll, wanted, viewerId()))
    const running = pending.get(messageId)
    if (running) {
      running.wanted = wanted
      return
    }

    const answer = { accepted: chosenOptionIds(poll), wanted }
    pending.set(messageId, answer)
    try {
      let message
      do {
        const sent = answer.wanted
        message = await send(bandSpaceId, messageId, sent)
        answer.accepted = sent
      } while (answer.wanted !== answer.accepted)
      showPoll(messageId, message.poll)
    } catch (error) {
      const live = findPoll(messageId)
      // An error about a poll no longer on screen would land on whatever replaced it.
      if (!live) return
      showPoll(messageId, withMyVotes(live, answer.accepted, viewerId()))
      throw error
    } finally {
      changes.record(change, answering(messageId, answer.accepted))
      pending.delete(messageId)
    }
  }
}
