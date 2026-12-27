import assert from 'node:assert/strict'
import { beforeEach, describe, it } from 'node:test'
import { createCardChangeLedger } from './chatCardChanges.js'
import { chosenOptionIds } from './chatPoll.js'
import { LEA, MAX, NINA, pollOption, pollWith, VIEWER_ID } from './chatPoll.testHelper.js'
import { createPollVoter } from './chatPollVoter.js'

const SPACE_ID = 'space-1'
const MESSAGE_ID = 'm1'

describe('createPollVoter', () => {
  let poll
  let requests
  let changes
  let vote

  beforeEach(() => {
    poll = pollWith([pollOption('a', [LEA]), pollOption('b'), pollOption('c')])
    requests = []
    changes = createCardChangeLedger()
    const voteOn = createPollVoter({
      findPoll: () => poll,
      showPoll: (_messageId, shown) => {
        poll = shown
      },
      viewerId: () => VIEWER_ID,
      send: (...answer) => {
        const { promise, resolve, reject } = Promise.withResolvers()
        requests.push({ answer, resolve, reject })
        return promise
      },
      changes
    })
    vote = (optionId) => voteOn(SPACE_ID, MESSAGE_ID, optionId)
  })

  const answerWith = (options) => ({ poll: pollWith(options) })
  /** What a read that left at `mark` puts on screen. */
  const read = (options, mark = changes.mark()) =>
    changes.apply([{ id: MESSAGE_ID, poll: pollWith(options) }], mark)[0].poll

  it('shows the vote before the server has answered, then what the server says', async () => {
    const voted = vote('a')

    assert.deepEqual(chosenOptionIds(poll), ['a'])
    assert.equal(poll.options[0].vote_count, 2)
    assert.deepEqual(
      requests.map(({ answer }) => answer),
      [[SPACE_ID, MESSAGE_ID, ['a']]]
    )

    const answer = answerWith([pollOption('a', [MAX, LEA, NINA])])
    requests[0].resolve(answer)
    await voted

    assert.equal(poll, answer.poll)
  })

  it('puts the vote back when the server refuses it, and says why', async () => {
    const before = poll
    const refusal = new Error('Ce sondage est clôturé')
    const voted = vote('a')
    requests[0].reject(refusal)

    await assert.rejects(voted, refusal)

    assert.deepEqual(poll.options, before.options)
    assert.deepEqual(chosenOptionIds(poll), [])
  })

  it('takes back its own vote only, keeping one that arrived meanwhile', async () => {
    const voted = vote('a')
    poll = read([pollOption('a', [LEA, NINA])])
    assert.equal(poll.options[0].vote_count, 3)

    requests[0].reject(new Error('refused'))
    await assert.rejects(voted)

    assert.deepEqual(poll.options, [pollOption('a', [LEA, NINA])])
  })

  it('sends one request at a time, then the last state only', async () => {
    const voted = vote('a')
    await vote('b')
    await vote('c')
    assert.deepEqual(chosenOptionIds(poll), ['a', 'b', 'c'])
    assert.equal(requests.length, 1)

    requests[0].resolve(answerWith([pollOption('a', [MAX]), pollOption('b'), pollOption('c')]))
    await new Promise(setImmediate)

    // The first answer is not shown: it would untick what was tapped since.
    assert.deepEqual(chosenOptionIds(poll), ['a', 'b', 'c'])
    assert.deepEqual(requests[1].answer, [SPACE_ID, MESSAGE_ID, ['a', 'b', 'c']])

    requests[1].resolve(answerWith(['a', 'b', 'c'].map((id) => pollOption(id, [MAX]))))
    await voted
    assert.equal(requests.length, 2)
  })

  it('goes back to the last answer the server took when a later one is refused', async () => {
    const mark = changes.mark()
    const voted = vote('a')
    await vote('b')
    requests[0].resolve(answerWith([pollOption('a', [MAX]), pollOption('b')]))
    await new Promise(setImmediate)
    requests[1].reject(new Error('refused'))
    await assert.rejects(voted)

    assert.deepEqual(chosenOptionIds(poll), ['a'])
    assert.deepEqual(chosenOptionIds(read([pollOption('a'), pollOption('b')], mark)), ['a'])
  })

  it('votes again after a refusal', async () => {
    const refused = vote('a')
    requests[0].reject(new Error('refused'))
    await assert.rejects(refused)

    vote('a')

    assert.equal(requests.length, 2)
  })

  it('does nothing on a closed poll, nor on a message that left the screen', async () => {
    poll = pollWith([pollOption('a')], { closed_datetime: '2026-12-27T10:00:00+00:00' })
    await vote('a')
    poll = undefined
    await vote('a')

    assert.deepEqual(requests, [])
  })

  it('keeps quiet about a refusal once the poll is no longer on screen', async () => {
    const voted = vote('a')
    poll = undefined
    requests[0].reject(new Error('refused'))

    await voted
    assert.equal(poll, undefined)
  })

  it('stays on whatever left before the server had it, and on nothing read since', async () => {
    const before = changes.mark()
    const voted = vote('a')
    assert.deepEqual(chosenOptionIds(read([pollOption('a', [LEA])])), ['a'])

    requests[0].resolve(answerWith([pollOption('a', [MAX, LEA])]))
    await voted

    assert.deepEqual(chosenOptionIds(read([pollOption('a', [LEA])], before)), ['a'])
    assert.deepEqual(chosenOptionIds(read([pollOption('a', [LEA])])), [])
  })
})
