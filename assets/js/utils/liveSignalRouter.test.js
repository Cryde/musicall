import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { routeLiveSignal } from './liveSignalRouter.js'

/** Which handlers a signal reaches, in order, with what. Run with `npm test`. */
function route(payload) {
  const calls = []
  const record =
    (name) =>
    (...args) =>
      calls.push([name, ...args])
  routeLiveSignal(payload, {
    refreshBell: record('refreshBell'),
    inboxMessage: record('inboxMessage'),
    refreshInbox: record('refreshInbox'),
    chatMessage: record('chatMessage'),
    chatRead: record('chatRead'),
    chatMessageChanged: record('chatMessageChanged'),
    chatTyping: record('chatTyping'),
    inboxTyping: record('inboxTyping'),
    inboxRead: record('inboxRead'),
    inboxMessageChanged: record('inboxMessageChanged'),
    chatPresence: record('chatPresence'),
    inboxPresence: record('inboxPresence'),
    bandSpaceChanged: record('bandSpaceChanged')
  })

  return calls
}

describe('routeLiveSignal', () => {
  it('sends a chat read to the chat read handler and nowhere else', () => {
    // Nowhere else is the third rule against the cascade: no badge refresh, no inbox refetch, and
    // above all not the message handler, which marks the conversation read and would publish again.
    assert.deepEqual(route({ type: 'band_space_chat_read', band_space_id: 'space-1' }), [
      ['chatRead', 'space-1']
    ])
  })

  it('sends a changed message to its own handler and nowhere else', () => {
    // No badge refresh and no message handler: a reaction is not new content, and the message
    // handler would mark the conversation read.
    assert.deepEqual(
      route({
        type: 'band_space_message_changed',
        band_space_id: 'space-1',
        thread_id: 'thread-1',
        message_id: 'message-1',
        change: 'reaction'
      }),
      [
        [
          'chatMessageChanged',
          { bandSpaceId: 'space-1', messageId: 'message-1', change: 'reaction' }
        ]
      ]
    )
  })

  it('drops a changed message that names no space or no message', () => {
    assert.deepEqual(route({ type: 'band_space_message_changed', message_id: 'message-1' }), [])
    assert.deepEqual(route({ type: 'band_space_message_changed', band_space_id: 'space-1' }), [])
  })

  it('sends a presence signal to its own handler and nowhere else', () => {
    assert.deepEqual(route({ type: 'band_space_presence', band_space_id: 'space-1' }), [
      ['chatPresence', 'space-1']
    ])
    assert.deepEqual(route({ type: 'band_space_presence' }), [])
  })

  it('sends a typing signal to its own handler and nowhere else', () => {
    assert.deepEqual(
      route({
        type: 'band_space_typing',
        band_space_id: 'space-1',
        thread_id: 't',
        user_id: 'lea'
      }),
      [['chatTyping', { bandSpaceId: 'space-1', userId: 'lea' }]]
    )
    assert.deepEqual(route({ type: 'band_space_typing', band_space_id: 'space-1' }), [])
  })

  it('sends a direct conversation typing signal to the inbox and nowhere else', () => {
    // No badge refresh and no message handler: somebody writing is not new content.
    assert.deepEqual(route({ type: 'message_typing', thread_id: 'thread-1', user_id: 'lea' }), [
      ['inboxTyping', { threadId: 'thread-1', userId: 'lea' }]
    ])
    assert.deepEqual(route({ type: 'message_typing', thread_id: 'thread-1' }), [])
    assert.deepEqual(route({ type: 'message_typing', user_id: 'lea' }), [])
  })

  it('sends a direct conversation read to the inbox read handler and nowhere else', () => {
    // Above all not inboxMessage, which marks the open conversation read and would signal back.
    assert.deepEqual(route({ type: 'message_read', thread_id: 'thread-1' }), [
      ['inboxRead', 'thread-1']
    ])
    assert.deepEqual(route({ type: 'message_read' }), [])
  })

  it('sends a changed direct message to the inbox and nowhere else', () => {
    // Not inboxMessage: an edit or a reaction is not new content, so nothing is marked read.
    assert.deepEqual(
      route({ type: 'message_changed', thread_id: 'thread-1', message_id: 'm1', change: 'edit' }),
      [['inboxMessageChanged', { threadId: 'thread-1', messageId: 'm1', change: 'edit' }]]
    )
    assert.deepEqual(route({ type: 'message_changed', thread_id: 'thread-1' }), [])
  })

  it('sends a direct conversation presence to the inbox presence handler and nowhere else', () => {
    // Somebody opening a conversation is not new content: no badge, nothing marked read.
    assert.deepEqual(route({ type: 'message_presence', thread_id: 'thread-1' }), [
      ['inboxPresence', 'thread-1']
    ])
    assert.deepEqual(route({ type: 'message_presence' }), [])
  })

  it('drops a chat read that names no space', () => {
    assert.deepEqual(route({ type: 'band_space_chat_read' }), [])
  })

  it('refreshes everything once on a reconnect, without the chat read handler', () => {
    // The inbox above all: its list of conversations is the most expensive request of the site (#1611).
    assert.deepEqual(route(null), [
      ['refreshBell'],
      ['chatMessage', { bandSpaceId: null, messageId: null }],
      ['inboxMessage', { threadId: null, messageId: null }],
      ['bandSpaceChanged', null]
    ])
  })

  it('treats a payload with no type as a reconnect', () => {
    assert.deepEqual(route({}), route(null))
  })

  it('routes a notification to the bell only', () => {
    assert.deepEqual(route({ type: 'notification' }), [['refreshBell']])
  })

  it('routes a direct message to the message store alone, which refreshes the badges', () => {
    assert.deepEqual(route({ type: 'message', thread_id: 'thread-1', message_id: 'm1' }), [
      ['inboxMessage', { threadId: 'thread-1', messageId: 'm1' }]
    ])
  })

  it('routes a channel message to the chat, and to the list of conversations', () => {
    assert.deepEqual(
      route({
        type: 'band_space_message',
        band_space_id: 'space-1',
        thread_id: 'thread-1',
        message_id: 'm1'
      }),
      [['chatMessage', { bandSpaceId: 'space-1', messageId: 'm1' }], ['refreshInbox']]
    )
  })

  it('still routes a message that does not say which one it is', () => {
    // Published by the version before this one, while a deploy is under way.
    assert.deepEqual(route({ type: 'message', thread_id: 'thread-1' }), [
      ['inboxMessage', { threadId: 'thread-1', messageId: null }]
    ])
  })

  it('sends a module change to its own handler and nowhere else', () => {
    // No badge and no bell: the change is not new content, only a stale screen.
    assert.deepEqual(
      route({ type: 'band_space_changed', band_space_id: 'space-1', module: 'task' }),
      [['bandSpaceChanged', { bandSpaceId: 'space-1', module: 'task' }]]
    )
  })

  it('drops a module change that names no space or no module', () => {
    assert.deepEqual(route({ type: 'band_space_changed', module: 'task' }), [])
    assert.deepEqual(route({ type: 'band_space_changed', band_space_id: 'space-1' }), [])
  })

  it('ignores a type it does not know', () => {
    assert.deepEqual(route({ type: 'something_new' }), [])
  })
})
