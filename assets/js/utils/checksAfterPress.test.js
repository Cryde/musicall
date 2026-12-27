import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { createChecksAfterPress } from './checksAfterPress.js'

const PRIMARY = { button: 0 }
const SECONDARY = { button: 2 }

function setUp() {
  const events = []
  const tasks = []
  const checks = createChecksAfterPress({ timers: { set: (callback) => tasks.push(callback) } })

  return {
    checks,
    events,
    blur: () => checks.run(() => events.push('check')),
    click: () => events.push('click'),
    nextTask: () => {
      for (const task of tasks.splice(0)) task()
    }
  }
}

describe('createChecksAfterPress', () => {
  it('checks at once when the keyboard leaves the field', () => {
    const { events, blur } = setUp()

    blur()

    assert.deepEqual(events, ['check'])
  })

  it('checks after the click of the press that left the field', () => {
    const { checks, events, blur, click, nextTask } = setUp()

    checks.press(PRIMARY)
    blur()
    checks.release()
    click()
    nextTask()

    assert.deepEqual(events, ['click', 'check'])
  })

  it('checks once per blur, and at once again when the press is over', () => {
    const { checks, events, blur, nextTask } = setUp()

    checks.press(PRIMARY)
    blur()
    checks.release()
    nextTask()
    checks.release()
    nextTask()
    assert.deepEqual(events, ['check'])

    blur()
    assert.deepEqual(events, ['check', 'check'])
  })

  it('does not wait on a press that makes no click', () => {
    const { checks, events, blur } = setUp()

    checks.press(SECONDARY)
    blur()

    assert.deepEqual(events, ['check'])
  })
})
