import assert from 'node:assert/strict'
import { after, afterEach, before, beforeEach, describe, it, mock } from 'node:test'
import { watch } from 'vue'

// VueUse only starts a clock in a browser, which it looks for as it loads.
globalThis.window = { addEventListener() {}, removeEventListener() {} }
globalThis.document = { addEventListener() {}, removeEventListener() {} }
const { mountComposable } = await import('./mountComposable.testHelper.js')
const { useToday } = await import('./useToday.js')

const MINUTE = 60 * 1000

describe('useToday', () => {
  const original = process.env.TZ
  let unmount

  before(() => {
    process.env.TZ = 'Europe/Paris'
  })
  after(() => {
    process.env.TZ = original
  })
  beforeEach(() => {
    mock.timers.enable({
      apis: ['Date', 'setInterval'],
      now: new Date('2026-12-30T23:58:30+01:00')
    })
  })
  afterEach(() => {
    unmount()
    mock.timers.reset()
  })

  it('changes at midnight, and says nothing before', () => {
    const mounted = mountComposable(useToday)
    const today = mounted.result
    unmount = mounted.unmount
    const changes = []
    watch(today, (day) => changes.push(day), { flush: 'sync' })
    assert.equal(today.value, new Date('2026-12-30T00:00:00+01:00').getTime())

    mock.timers.tick(MINUTE)
    assert.deepEqual(changes, [])

    mock.timers.tick(MINUTE)
    assert.deepEqual(changes, [new Date('2026-12-31T00:00:00+01:00').getTime()])
  })
})
