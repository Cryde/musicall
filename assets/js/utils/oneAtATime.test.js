import assert from 'node:assert/strict'
import { beforeEach, describe, it } from 'node:test'
import { settled } from '../composables/mountComposable.testHelper.js'
import { heldTimers } from './heldTimers.testHelper.js'
import { createOneAtATime, MAX_RUN_MS } from './oneAtATime.js'

describe('createOneAtATime', () => {
  let runs
  let limits
  let request

  beforeEach(() => {
    runs = []
    const held = heldTimers()
    limits = held.limits
    request = createOneAtATime(
      () => {
        const run = Promise.withResolvers()
        runs.push(run)
        return run.promise
      },
      { timers: held.timers }
    )
  })

  it('runs at once when nothing is running', async () => {
    const asked = request()
    assert.equal(runs.length, 1)
    runs[0].resolve('first')
    assert.equal(await asked, 'first')

    request()
    assert.equal(runs.length, 1)
    await settled()
    assert.equal(runs.length, 2)
  })

  it('runs once more for all that asked during a run, after it', async () => {
    request()
    const burst = [request(), request(), request()]
    await settled()
    assert.equal(runs.length, 1)

    runs[0].resolve('before them')
    await settled()
    assert.equal(runs.length, 2)
    runs[1].resolve('after them')
    assert.deepEqual(await Promise.all(burst), ['after them', 'after them', 'after them'])
    await settled()
    assert.equal(runs.length, 2)
  })

  it('runs again for what is asked during the second run', async () => {
    request()
    request()
    runs[0].resolve()
    await settled()
    request()
    runs[1].resolve()
    await settled()
    assert.equal(runs.length, 3)
  })

  it('goes on after a run that failed, whose caller alone hears of it', async () => {
    const failed = request()
    const asked = request()
    runs[0].reject(new Error('Network Error'))
    await assert.rejects(failed, /Network Error/)
    await settled()
    runs[1].resolve('shown')
    assert.equal(await asked, 'shown')
  })

  it('does not wait for ever for a run that hangs', async () => {
    request()
    request()
    const [limit] = limits.values()
    assert.equal(limit.delayMs, MAX_RUN_MS)
    limit.callback()
    await settled()
    assert.equal(runs.length, 2)
  })

  it('leaves no timer behind once it has run', async () => {
    request()
    runs[0].resolve()
    await settled()
    assert.equal(limits.size, 0)
  })
})
