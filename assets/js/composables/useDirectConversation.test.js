import '../store/browserGlobals.testHelper.js'
import assert from 'node:assert/strict'
import { afterEach, beforeEach, describe, it, mock } from 'node:test'
import { createPinia, setActivePinia } from 'pinia'
import messageApi from '../api/message/message.js'
import { useMessageStore } from '../store/message/message.js'
import { useUserSecurityStore } from '../store/user/security.js'
import { clearUnsentDrafts } from '../utils/unsentDrafts.js'
import { useDirectConversation } from './useDirectConversation.js'

const ME = { id: 'u-me', username: 'max' }
const LEA = { id: 'u-lea', username: 'lea' }

const messageOf = (id, author, overrides = {}) => ({
  '@id': `/messages/${id}`,
  id,
  author,
  content: id,
  creation_datetime: '2026-12-29T10:00:00+00:00',
  ...overrides
})
const mine = (id, overrides = {}) => messageOf(id, ME, { editable_content: id, ...overrides })
const theirs = (id, overrides = {}) => messageOf(id, LEA, overrides)

describe('a direct conversation, as the list shows it', () => {
  let store
  let conversation
  let isRecipientDeleted

  beforeEach(() => {
    setActivePinia(createPinia())
    clearUnsentDrafts()
    isRecipientDeleted = false
    // Read only on the store, and its own sign-in asks for a session.
    Object.defineProperty(useUserSecurityStore(), 'user', { value: { username: ME.username } })
    store = useMessageStore()
    conversation = useDirectConversation({ isRecipientDeleted: () => isRecipientDeleted })
  })

  afterEach(() => mock.restoreAll())

  function show(...messages) {
    mock.method(messageApi, 'getMessages', async () => ({
      member: messages.toReversed(),
      totalItems: messages.length
    }))
    return store.selectThread({ id: 'meta', thread: { id: 'thread' } })
  }

  describe('who wrote a message', () => {
    it('tells the reader’s own from the other’s, and leaves the name to the header', () => {
      assert.equal(conversation.isMine(mine('m1')), true)
      assert.equal(conversation.isMine(theirs('m2')), false)
      assert.equal(conversation.authorOf(theirs('m2')).id, LEA.id)
      assert.equal(conversation.showsAuthors, false)
    })

    it('takes a message whose author is unknown for somebody else’s', () => {
      const orphan = messageOf('m1', undefined)
      assert.equal(conversation.isMine(orphan), false)
      assert.equal(conversation.authorOf(orphan).id, undefined)
    })
  })

  describe('what the reader may do', () => {
    it('edits and deletes their own message', () => {
      assert.deepEqual(conversation.allowedActions(mine('m1'), false), {
        canReact: true,
        canCopy: true,
        canReply: true,
        canEdit: true,
        canDelete: true,
        canReport: false
      })
    })

    it('reports the other’s message', () => {
      assert.deepEqual(conversation.allowedActions(theirs('m1'), false), {
        canReact: true,
        canCopy: true,
        canReply: true,
        canEdit: false,
        canDelete: false,
        canReport: true
      })
    })

    it('does nothing of a deleted one', () => {
      for (const message of [
        mine('m1', { is_deleted: true }),
        theirs('m2', { is_deleted: true })
      ]) {
        assert.deepEqual(conversation.allowedActions(message, false), {
          canReact: false,
          canCopy: false,
          canReply: false,
          canEdit: false,
          canDelete: false,
          canReport: false
        })
      }
    })

    it('replies neither with an edit box open nor to a closed account', () => {
      assert.equal(conversation.allowedActions(theirs('m1'), true).canReply, false)

      isRecipientDeleted = true
      assert.deepEqual(conversation.allowedActions(mine('m1'), false), {
        canReact: true,
        canCopy: true,
        canReply: false,
        canEdit: true,
        canDelete: true,
        canReport: false
      })
    })
  })

  describe('the receipt', () => {
    it('is under the reader’s own newest message, once seen', async () => {
      await show(theirs('m1'), mine('m2', { is_seen: true }))
      assert.equal(conversation.receipt, 'Vu')
    })

    it('is not there before it is seen, nor once the other has answered', async () => {
      assert.equal(conversation.receipt, '')
      await show(mine('m1', { is_seen: true }), mine('m2', { is_seen: false }))
      assert.equal(conversation.receipt, '')
      await show(mine('m1', { is_seen: true }), theirs('m2', { is_seen: true }))
      assert.equal(conversation.receipt, '')
    })

    it('is not there in a window up the history, whose last message is not the newest', async () => {
      await show(mine('m9', { is_seen: true }))
      mock.method(messageApi, 'getMessageWindow', async () => ({
        messages: [mine('m1', { is_seen: true })],
        has_older: false,
        has_newer: true
      }))
      await conversation.jumpTo('m1')
      assert.equal(conversation.isAtTail, false)
      assert.equal(conversation.hasNewer, true)
      assert.equal(conversation.receipt, '')
    })
  })

  it('gives the list what the store holds, as it changes', async () => {
    await show(theirs('m1'))
    assert.deepEqual(
      conversation.messages.map(({ id }) => id),
      ['m1']
    )
    assert.equal(conversation.isAtTail, true)
    assert.equal(conversation.hasOlder, false)

    conversation.jumpTo('m1')
    assert.equal(conversation.focusRequest.messageId, 'm1')
  })
})
