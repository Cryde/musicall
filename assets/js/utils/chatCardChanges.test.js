import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { createCardChangeLedger, holdsCard, withCardsChanged } from './chatCardChanges.js'

/**
 * Changes made from a chat card survive a read that left before them (#1547, #1550). Run with
 * `npm test`.
 */

const stale = [{ id: 'm1', status: 'todo' }]
const toStatus = (status) => (messages) => messages.map((message) => ({ ...message, status }))
const taskCard = { type: 'task', target_id: 't1', is_available: true, task: { status: 'todo' } }

describe('holdsCard', () => {
  it('tells a message carrying a card of that kind from one that does not', () => {
    assert.equal(holdsCard({ attachments: [taskCard] }, 'task'), true)
    assert.equal(holdsCard({ attachments: [taskCard] }, 'agenda'), false)
    assert.equal(
      holdsCard({ attachments: [{ type: 'task', target_id: 't1', is_available: false }] }, 'task'),
      false
    )
    assert.equal(holdsCard({ attachments: [] }, 'task'), false)
    assert.equal(holdsCard({}, 'task'), false)
  })
})

describe('withCardsChanged', () => {
  const done = (attachment) =>
    attachment.task ? { ...attachment, task: { status: 'done' } } : attachment

  it('copies a message only when one of its cards changed', () => {
    const text = { id: 'm2', attachments: [] }
    const bare = { id: 'm3' }
    const chip = { id: 'm4', attachments: [{ type: 'note', target_id: 'n1', is_available: true }] }
    const messages = [{ id: 'm1', attachments: [taskCard] }, text, bare, chip]

    const changed = withCardsChanged(messages, done)

    assert.equal(changed[0].attachments[0].task.status, 'done')
    assert.equal(changed[1], text)
    assert.equal(changed[2], bare)
    assert.equal(changed[3], chip)
  })
})

describe('createCardChangeLedger', () => {
  it('puts a change back on a read that left before it landed', () => {
    const ledger = createCardChangeLedger()
    const mark = ledger.mark()
    ledger.record('task:1', toStatus('done'))

    assert.equal(ledger.apply(stale, mark)[0].status, 'done')
  })

  it('trusts a read that left after the change', () => {
    const ledger = createCardChangeLedger()
    ledger.record('task:1', toStatus('done'))
    const mark = ledger.mark()

    assert.equal(ledger.apply(stale, mark), stale)
  })

  it('keeps only the latest change under one key', () => {
    const ledger = createCardChangeLedger()
    const mark = ledger.mark()
    ledger.record('task:1', toStatus('done'))
    ledger.record('task:1', toStatus('in_progress'))

    assert.equal(ledger.apply(stale, mark)[0].status, 'in_progress')
  })

  it('puts a held change back on every read, until it is recorded', () => {
    const ledger = createCardChangeLedger()
    ledger.hold('task:1', toStatus('done'))
    assert.equal(ledger.apply(stale, ledger.mark())[0].status, 'done')

    ledger.record('task:1', toStatus('done'))
    assert.equal(ledger.apply(stale, ledger.mark()), stale)
  })

  it('forgets its changes once cleared, without reusing a mark', () => {
    const ledger = createCardChangeLedger()
    const mark = ledger.mark()
    ledger.record('task:1', toStatus('done'))
    ledger.clear()

    assert.equal(ledger.apply(stale, mark), stale)
    assert.ok(ledger.mark() > mark)
  })
})
