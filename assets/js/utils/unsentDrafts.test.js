import assert from 'node:assert/strict'
import { beforeEach, describe, it } from 'node:test'
import {
  bandChatKey,
  clearUnsentDrafts,
  directConversationKey,
  unsentAnnounces,
  unsentChatDrafts,
  unsentMessages,
  unsentReplies,
  unsentTopics
} from './unsentDrafts.js'

const ABOUT_DRUMS = ['aoife', { musicianAnnounceId: 'drums' }]
const FROM_INBOX = [null, null]
const AOIFE = { id: 'aoife', username: 'aoife' }
const ZOE = { id: 'zoe', username: 'zoe' }

const messageTo = (recipient, content) => ({ recipient, content })

beforeEach(clearUnsentDrafts)

describe('unsent messages', () => {
  it('gives back what was typed, as often as the box reopens', () => {
    unsentMessages.keep(ABOUT_DRUMS, messageTo(AOIFE, 'Salut'))
    unsentMessages.keep(ABOUT_DRUMS, messageTo(AOIFE, 'Salut Aoife '))
    assert.deepEqual(unsentMessages.read(ABOUT_DRUMS), messageTo(AOIFE, 'Salut Aoife '))
    assert.deepEqual(
      unsentMessages.read(['aoife', { musicianAnnounceId: 'drums' }]),
      messageTo(AOIFE, 'Salut Aoife ')
    )
  })

  it('keeps members, announces and origins apart', () => {
    unsentMessages.keep(ABOUT_DRUMS, messageTo(AOIFE, 'Salut'))
    assert.equal(unsentMessages.read(['aoife', { musicianAnnounceId: 'bass' }]), null)
    assert.equal(unsentMessages.read(['aoife', null]), null)
    assert.equal(unsentMessages.read(['zoe', { musicianAnnounceId: 'drums' }]), null)
    assert.equal(unsentMessages.read(FROM_INBOX), null)
  })

  it('gives the inbox back its text with the member it was for', () => {
    unsentMessages.keep(FROM_INBOX, messageTo(null, 'Salut'))
    unsentMessages.keep(FROM_INBOX, messageTo(ZOE, 'Salut'))
    assert.deepEqual(unsentMessages.read(FROM_INBOX), messageTo(ZOE, 'Salut'))
    assert.equal(unsentMessages.read(['zoe', null]), null)
  })

  it('forgets a message sent, cancelled or emptied', () => {
    unsentMessages.keep(ABOUT_DRUMS, messageTo(AOIFE, 'Salut'))
    unsentMessages.forget(ABOUT_DRUMS)
    assert.equal(unsentMessages.read(ABOUT_DRUMS), null)

    unsentMessages.keep(ABOUT_DRUMS, messageTo(AOIFE, 'Salut'))
    unsentMessages.keep(ABOUT_DRUMS, messageTo(AOIFE, '  '))
    assert.equal(unsentMessages.read(ABOUT_DRUMS), null)
  })

  it('forgets every message at once', () => {
    unsentMessages.keep(ABOUT_DRUMS, messageTo(AOIFE, 'Salut'))
    unsentMessages.keep(FROM_INBOX, messageTo(ZOE, 'Hello'))
    unsentMessages.clear()
    assert.equal(unsentMessages.read(ABOUT_DRUMS), null)
    assert.equal(unsentMessages.read(FROM_INBOX), null)
  })
})

describe('unsent topics', () => {
  const FROM_HOME = [null]
  const topicWith = (draft) => ({ forumSlug: null, title: '', html: '<p></p>', ...draft })

  it('keeps a title, a message or an image, by the forum it was started from', () => {
    for (const draft of [
      { title: 'Quel ampli ?' },
      { html: '<p>Bonjour</p>' },
      { html: '<img src="/a.png">' }
    ]) {
      unsentTopics.keep(FROM_HOME, topicWith(draft))
      assert.deepEqual(unsentTopics.read(FROM_HOME), topicWith(draft))
      assert.equal(unsentTopics.read(['guitare']), null)
    }
  })

  it('forgets a topic emptied', () => {
    unsentTopics.keep(FROM_HOME, topicWith({ title: 'Quel ampli ?' }))
    unsentTopics.keep(FROM_HOME, topicWith({ title: ' ', html: '<p> </p>' }))
    assert.equal(unsentTopics.read(FROM_HOME), null)
  })
})

describe('the draft of a conversation', () => {
  const draftWith = (draft) => ({
    content: '',
    attachments: [],
    image: null,
    voiceNote: null,
    ...draft
  })

  it('is kept for a text, a card, a photo or a voice note alone', () => {
    for (const draft of [
      { content: 'On répète mardi ?' },
      { attachments: [{ id: 'task-1' }] },
      { image: new Blob(['photo']) },
      { voiceNote: { file: new Blob(['sound']), durationSeconds: 4 } }
    ]) {
      unsentChatDrafts.keep(bandChatKey('a'), draftWith(draft))
      assert.deepEqual(unsentChatDrafts.read(bandChatKey('a')), draftWith(draft))
    }
  })

  it('never crosses to another conversation, a band and a thread of the same id included', () => {
    unsentChatDrafts.keep(bandChatKey('a'), draftWith({ content: 'Salut' }))
    assert.equal(unsentChatDrafts.read(bandChatKey('b')), null)
    assert.equal(unsentChatDrafts.read(directConversationKey('a')), null)
  })
})

describe('clearing every draft', () => {
  it('leaves nothing for the next person', () => {
    unsentMessages.keep(FROM_INBOX, messageTo(ZOE, 'Hello'))
    unsentTopics.keep([null], { title: 'Quel ampli ?', html: '' })
    unsentAnnounces.keep([], { type: 'band' })
    unsentChatDrafts.keep(bandChatKey('a'), { content: 'Salut', attachments: [] })
    unsentReplies.keep(bandChatKey('a'), { id: 'm1' })
    clearUnsentDrafts()
    assert.equal(unsentChatDrafts.read(bandChatKey('a')), null)
    assert.equal(unsentReplies.read(bandChatKey('a')), null)
    assert.equal(unsentMessages.read(FROM_INBOX), null)
    assert.equal(unsentTopics.read([null]), null)
    assert.equal(unsentAnnounces.read([]), null)
  })
})
