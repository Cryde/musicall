import assert from 'node:assert/strict'
import { beforeEach, describe, it } from 'node:test'
import { heldTimers } from './heldTimers.testHelper.js'
import { settledWithin } from './settledWithin.js'

describe('settledWithin', () => {
  let limits
  let timers

  beforeEach(() => {
    ;({ limits, timers } = heldTimers())
  })

  it('ends with the promise, kept or broken, and leaves no timer behind', async () => {
    await settledWithin(Promise.resolve('shown'), 500, timers)
    await settledWithin(Promise.reject(new Error('Network Error')), 500, timers)
    assert.equal(limits.size, 0)
  })

  it('ends at the limit when the promise hangs', async () => {
    const waited = settledWithin(new Promise(() => {}), 500, timers)
    const [limit] = limits.values()
    assert.equal(limit.delayMs, 500)
    limit.callback()
    await waited
  })
})
