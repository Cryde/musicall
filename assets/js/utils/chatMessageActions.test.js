import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import {
  canCopyChatMessage,
  canDeleteChatMessage,
  canEditChatMessage,
  canReplyToChatMessage,
  canReportChatMessage
} from './chatMessageActions.js'

/**
 * These pin the rule the chat pane reads off a message before offering a bin, so it cannot drift
 * from ChatMessageDeleteProcessor without a failing test.
 *
 * Run with `npm test`.
 */

function message(overrides = {}) {
  return {
    id: 'message-1',
    author_id: 'user-alice',
    content: 'on r\u00e9p\u00e8te mardi',
    is_deleted: false,
    ...overrides
  }
}

describe('canDeleteChatMessage', () => {
  it('lets the author delete their own message', () => {
    assert.equal(canDeleteChatMessage(message(), true, false), true)
  })

  it('refuses a plain member somebody else\u2019s message', () => {
    assert.equal(canDeleteChatMessage(message(), false, false), false)
  })

  it('lets an administrator delete somebody else\u2019s message', () => {
    assert.equal(canDeleteChatMessage(message(), false, true), true)
  })

  it('refuses an already deleted message, to the author and to an administrator alike', () => {
    const tombstone = message({ content: '', is_deleted: true })
    assert.equal(canDeleteChatMessage(tombstone, true, false), false)
    assert.equal(canDeleteChatMessage(tombstone, false, true), false)
  })

  it('refuses a missing message instead of throwing', () => {
    assert.equal(canDeleteChatMessage(null, true, true), false)
    assert.equal(canDeleteChatMessage(undefined, true, true), false)
  })
})

describe('canReplyToChatMessage', () => {
  it('lets anybody reply to a message', () => {
    assert.equal(canReplyToChatMessage(message(), false), true)
  })

  it('refuses a deleted message', () => {
    assert.equal(canReplyToChatMessage(message({ content: '', is_deleted: true }), false), false)
  })

  it('is not offered while an edit box is open', () => {
    assert.equal(canReplyToChatMessage(message(), true), false)
  })

  it('refuses a missing message instead of throwing', () => {
    assert.equal(canReplyToChatMessage(null, false), false)
    assert.equal(canReplyToChatMessage(undefined, false), false)
  })
})

describe('canEditChatMessage', () => {
  it('follows the server, which sends the text to edit only to whoever may', () => {
    assert.equal(canEditChatMessage(message({ editable_content: 'on répète mardi' })), true)
    assert.equal(canEditChatMessage(message()), false)
  })

  it('takes a message with no text, an image alone', () => {
    assert.equal(canEditChatMessage(message({ editable_content: '' })), true)
  })

  it('refuses a message deleted on screen, which still holds its text', () => {
    const tombstone = message({ content: '', editable_content: 'on répète', is_deleted: true })
    assert.equal(canEditChatMessage(tombstone), false)
  })
})

describe('canReportChatMessage', () => {
  it('takes somebody else’s message, never your own', () => {
    assert.equal(canReportChatMessage(message(), false), true)
    assert.equal(canReportChatMessage(message(), true), false)
  })

  it('refuses a deleted message', () => {
    assert.equal(canReportChatMessage(message({ is_deleted: true }), false), false)
  })
})

describe('canCopyChatMessage', () => {
  it('copies a text, and has nothing to take from a photo alone or a deleted message', () => {
    assert.equal(canCopyChatMessage(message()), true)
    assert.equal(canCopyChatMessage(message({ content: '' })), false)
    assert.equal(canCopyChatMessage(message({ content: undefined })), false)
    assert.equal(canCopyChatMessage(message({ is_deleted: true })), false)
  })
})
