import assert from 'node:assert/strict'
import { beforeEach, describe, it } from 'node:test'
import { settled } from '../composables/mountComposable.testHelper.js'
import { heldTimers } from './heldTimers.testHelper.js'
import { createOwnSends, OWN_ANSWER_WAIT_MS } from './ownSends.js'

describe('createOwnSends', () => {
  let limits
  let ownSends

  beforeEach(() => {
    const held = heldTimers()
    limits = held.limits
    ownSends = createOwnSends({ timers: held.timers })
  })

  it('knows a message whose send was answered, and gives the answer to whoever sent it', async () => {
    assert.deepEqual(await ownSends.track(Promise.resolve({ id: 'mine' })), { id: 'mine' })
    assert.equal(await ownSends.claim('mine'), true)
    // Signalled once: nothing is kept for the rest of the session.
    assert.equal(await ownSends.claim('mine'), false)
  })

  it('waits for the answer when the signal comes first', async () => {
    const send = Promise.withResolvers()
    ownSends.track(send.promise)
    const claimed = ownSends.claim('mine')
    send.resolve({ id: 'mine' })
    assert.equal(await claimed, true)
    assert.equal(limits.size, 0)
  })

  it('does not wait long: it may be somebody else’s, during the upload of a photo', async () => {
    ownSends.track(new Promise(() => {}))
    const claimed = ownSends.claim('theirs')
    await settled()
    const [limit] = limits.values()
    assert.equal(limit.delayMs, OWN_ANSWER_WAIT_MS)
    limit.callback()
    assert.equal(await claimed, false)
  })

  it('does not wait at all with nothing being sent, or for a signal that names no message', async () => {
    assert.equal(await ownSends.claim('theirs'), false)
    ownSends.track(new Promise(() => {}))
    assert.equal(await ownSends.claim(null), false)
    assert.equal(limits.size, 0)
  })

  it('leaves a refused send to whoever sent it', async () => {
    const send = ownSends.track(Promise.reject(new Error('409')))
    await assert.rejects(send, /409/)
    assert.equal(await ownSends.claim('mine'), false)
    assert.equal(limits.size, 0)
  })
})
