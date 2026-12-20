import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { holdChatAttachment, takeChatAttachment } from './pendingChatAttachment.js'

const CHIP = { id: 'agenda-3f2504e0-4f89-41d3-9a0c-0305e82c3301', type: 'agenda', title: 'Concert' }

describe('pendingChatAttachment', () => {
  it('hands the chip held for a space to its chat, once', () => {
    holdChatAttachment('space-1', CHIP)

    assert.deepEqual(takeChatAttachment('space-1'), CHIP)
    assert.equal(takeChatAttachment('space-1'), null)
  })

  it('drops a chip when another space opens its chat first', () => {
    holdChatAttachment('space-1', CHIP)

    assert.equal(takeChatAttachment('space-2'), null)
    assert.equal(takeChatAttachment('space-1'), null)
  })

  it('keeps only the last chip held', () => {
    const later = { ...CHIP, title: 'Répétition' }
    holdChatAttachment('space-1', CHIP)
    holdChatAttachment('space-1', later)

    assert.deepEqual(takeChatAttachment('space-1'), later)
  })
})
