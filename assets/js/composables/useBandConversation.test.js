import '../store/browserGlobals.testHelper.js'
import assert from 'node:assert/strict'
import { afterEach, beforeEach, describe, it, mock } from 'node:test'
import { createPinia, setActivePinia } from 'pinia'
import ToastService from 'primevue/toastservice'
import { ref } from 'vue'
import bandSpaceChatApi from '../api/bandSpace/band-space-chat.js'
import { useBandSpaceChatStore } from '../store/bandSpace/bandSpaceChat.js'
import { useUserSecurityStore } from '../store/user/security.js'
import { clearUnsentDrafts } from '../utils/unsentDrafts.js'
import { mountComposable } from './mountComposable.testHelper.js'
import { useBandConversation } from './useBandConversation.js'

const SPACE_ID = 'space-1'
const ME = { user_id: 'u-me', username: 'max', role: 'user' }
const LEA = { user_id: 'u-lea', username: 'lea', role: 'admin' }

const messageOf = (id, author, overrides = {}) => ({
  '@id': `/messages/${id}`,
  id,
  author_id: author.user_id,
  author_username: author.username,
  author_display_name: author.username.toUpperCase(),
  author_profile_picture_url: `/${author.username}.webp`,
  content: id,
  creation_datetime: '2026-12-29T10:00:00+00:00',
  ...overrides
})
const mine = (id, overrides = {}) => messageOf(id, ME, { editable_content: id, ...overrides })
const theirs = (id, overrides = {}) => messageOf(id, LEA, overrides)
const readBy = (...members) => ({
  read_by_usernames: members.map(({ username }) => username),
  read_by_display_names: members.map(({ username }) => username.toUpperCase())
})

describe('a band chat, as the list shows it', () => {
  let store
  let conversation
  let unmount
  let members
  let isReadOnly

  beforeEach(() => {
    setActivePinia(createPinia())
    clearUnsentDrafts()
    members = ref([ME, LEA])
    isReadOnly = false
    // Read only on the store, and its own sign-in asks for a session.
    Object.defineProperties(useUserSecurityStore(), {
      user: { value: { username: ME.username } },
      userProfile: { value: { id: ME.user_id } }
    })
    store = useBandSpaceChatStore()
    const mounted = mountComposable(
      () =>
        useBandConversation({
          bandSpaceId: SPACE_ID,
          members: () => members.value,
          isReadOnly: () => isReadOnly
        }),
      { plugins: [ToastService] }
    )
    conversation = mounted.result
    unmount = mounted.unmount
  })

  afterEach(() => {
    unmount()
    store.clear()
    mock.restoreAll()
  })

  function show(...messages) {
    mock.method(bandSpaceChatApi, 'getMessages', async () => ({
      member: messages.toReversed(),
      totalItems: messages.length
    }))
    return store.loadMessages(SPACE_ID)
  }

  describe('who wrote a message', () => {
    it('names the author, with their picture', () => {
      assert.equal(conversation.isMine(mine('m1')), true)
      assert.equal(conversation.isMine(theirs('m2')), false)
      assert.equal(conversation.showsAuthors, true)
      assert.deepEqual(conversation.authorOf(theirs('m2')), {
        id: LEA.user_id,
        username: 'lea',
        displayName: 'LEA',
        pictureUrl: '/lea.webp',
        isOnline: false
      })
    })

    it('says who has the chat open', async () => {
      mock.method(bandSpaceChatApi, 'beatPresence', async () => [LEA.user_id])
      await store.beatPresence(SPACE_ID)
      assert.equal(conversation.authorOf(theirs('m1')).isOnline, true)
      assert.equal(conversation.authorOf(mine('m2')).isOnline, false)
    })
  })

  describe('what the reader may do', () => {
    const allowed = (message, isEditing = false) => conversation.allowedActions(message, isEditing)

    it('edits and deletes their own message, and pins it or makes a task of it', () => {
      assert.deepEqual(allowed(mine('m1')), {
        canReact: true,
        canCopy: true,
        canReply: true,
        canEdit: true,
        canDelete: true,
        canReport: false,
        canPin: true,
        isPinPending: false,
        canCreateTask: true,
        isTaskPending: false
      })
    })

    it('reports somebody else’s message, and deletes it only as an administrator', () => {
      const asMember = {
        canReact: true,
        canCopy: true,
        canReply: true,
        canEdit: false,
        canDelete: false,
        canReport: true,
        canPin: true,
        isPinPending: false,
        canCreateTask: true,
        isTaskPending: false
      }
      assert.deepEqual(allowed(theirs('m1')), asMember)

      members.value = [{ ...ME, role: 'admin' }, LEA]
      assert.deepEqual(allowed(theirs('m1')), { ...asMember, canDelete: true })
    })

    it('does nothing of a deleted one', () => {
      const none = {
        canReact: false,
        canCopy: false,
        canReply: false,
        canEdit: false,
        canDelete: false,
        canReport: false,
        canPin: false,
        isPinPending: false,
        canCreateTask: false,
        isTaskPending: false
      }
      assert.deepEqual(allowed(mine('m1', { is_deleted: true })), none)
      assert.deepEqual(allowed(theirs('m2', { is_deleted: true })), none)
    })

    it('does not reply with an edit box open', () => {
      assert.equal(allowed(theirs('m1'), true).canReply, false)
    })

    it('only copies and reports in a space pending deletion', () => {
      isReadOnly = true
      assert.deepEqual(allowed(mine('m1')), { canCopy: true, canReport: false })
      assert.deepEqual(allowed(theirs('m2')), { canCopy: true, canReport: true })
    })

    it('waits for the pin or the task already asked for', async () => {
      await show(theirs('m1'))
      const pinned = Promise.withResolvers()
      const created = Promise.withResolvers()
      mock.method(bandSpaceChatApi, 'getPinnedMessages', async () => [])
      mock.method(bandSpaceChatApi, 'pinMessage', () => pinned.promise)
      mock.method(bandSpaceChatApi, 'createTaskFromMessage', () => created.promise)

      const pin = conversation.togglePin(store.messages[0])
      const task = conversation.createTask(store.messages[0])
      assert.equal(allowed(theirs('m1')).isPinPending, true)
      assert.equal(allowed(theirs('m1')).isTaskPending, true)
      assert.equal(allowed(theirs('m2')).isPinPending, false)
      assert.equal(allowed(theirs('m2')).isTaskPending, false)

      pinned.resolve(theirs('m1', { is_pinned: true }))
      created.resolve({ id: 'task-1', title: 'Louer la salle', status: 'todo', assignees: [] })
      await Promise.all([pin, task])
      assert.equal(allowed(theirs('m1')).isPinPending, false)
      assert.equal(allowed(theirs('m1')).isTaskPending, false)
      assert.equal(store.messages[0].attachments.length, 1)
    })
  })

  describe('the receipt', () => {
    it('is under the last message whoever wrote it, and leaves the reader out', async () => {
      await show(theirs('m1', readBy(ME, LEA)))
      assert.equal(conversation.receipt, 'Vu par LEA')
      await show(theirs('m1', readBy(LEA)), mine('m2', readBy(ME)))
      assert.equal(conversation.receipt, '')
    })

    it('is not there in a window up the history, whose last message is not the newest', async () => {
      await show(mine('m9', readBy(LEA)))
      mock.method(bandSpaceChatApi, 'getMessageWindow', async () => ({
        messages: [mine('m1', readBy(LEA))],
        has_older: false,
        has_newer: true
      }))
      await conversation.jumpTo('m1')
      assert.equal(conversation.isAtTail, false)
      assert.equal(conversation.hasNewer, true)
      assert.equal(conversation.receipt, '')
    })
  })

  it('offers everybody to `@`, `@tous` first', () => {
    assert.deepEqual(
      conversation.mentionableMembers.map(({ username }) => username),
      ['tous', 'max', 'lea']
    )
  })
})
