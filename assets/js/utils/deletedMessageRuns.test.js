import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { messageRows } from './deletedMessageRuns.js'

const said = (id) => ({ id, is_deleted: false })
const deleted = (id, overrides = {}) => ({ id, is_deleted: true, ...overrides })
const idsOf = (messages) => messageRows(messages).map(({ ids }) => ids)

describe('messageRows', () => {
  it('gives each message its row, and one to deleted messages in a row', () => {
    const messages = [said('a'), deleted('b'), deleted('c'), deleted('d'), said('e'), deleted('f')]

    assert.deepEqual(idsOf(messages), [['a'], ['b', 'c', 'd'], ['e'], ['f']])
  })

  it('shows a row by its first message', () => {
    const [first, second] = [deleted('b'), deleted('c')]

    assert.equal(messageRows([first, second])[0].message, first)
  })

  it('leaves the line about an ad above its own message', () => {
    const messages = [
      deleted('a'),
      deleted('b', { contact_origin: { type: 'announce' } }),
      deleted('c')
    ]

    assert.deepEqual(idsOf(messages), [['a'], ['b', 'c']])
  })

  it('has no row without a message', () => {
    assert.deepEqual(messageRows([]), [])
  })
})
