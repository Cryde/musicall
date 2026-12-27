import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { revealField } from './revealField.js'

function fakeInput() {
  const calls = []
  return {
    calls,
    matches: (selector) => selector === 'input',
    focus: (options) => calls.push(['focus', options]),
    scrollIntoView: (options) => calls.push(['scrollIntoView', options])
  }
}

const pageWith = (elements) => ({ getElementById: (id) => elements[id] ?? null })
const REVEALED = [
  ['focus', { preventScroll: true }],
  ['scrollIntoView', { block: 'center' }]
]

describe('revealField', () => {
  it('focuses a field and brings it in view', () => {
    const username = fakeInput()

    revealField('username', pageWith({ username }))

    assert.deepEqual(username.calls, REVEALED)
  })

  it('finds the input of a field whose id is on its wrapper', () => {
    const input = fakeInput()
    const password = { matches: () => false, querySelector: () => input }

    revealField('password', pageWith({ password }))

    assert.deepEqual(input.calls, REVEALED)
  })

  it('does nothing for a field that is not on the page', () => {
    assert.doesNotThrow(() => revealField('username', pageWith({})))
  })
})
