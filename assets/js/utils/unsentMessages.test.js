import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { createUnsentMessages } from './unsentMessages.js'

const ABOUT_DRUMS = ['aoife', { musicianAnnounceId: 'drums' }]
const FROM_INBOX = [null, null]
const AOIFE = { id: 'aoife', username: 'aoife' }
const ZOE = { id: 'zoe', username: 'zoe' }

const messageTo = (recipient, content) => ({ recipient, content })

describe('unsent messages', () => {
  it('gives back what was typed, as often as the box reopens', () => {
    const messages = createUnsentMessages()
    messages.keep(ABOUT_DRUMS, messageTo(AOIFE, 'Salut'))
    messages.keep(ABOUT_DRUMS, messageTo(AOIFE, 'Salut Aoife '))
    assert.deepEqual(messages.read(ABOUT_DRUMS), messageTo(AOIFE, 'Salut Aoife '))
    assert.deepEqual(
      messages.read(['aoife', { musicianAnnounceId: 'drums' }]),
      messageTo(AOIFE, 'Salut Aoife ')
    )
  })

  it('keeps members, announces and origins apart', () => {
    const messages = createUnsentMessages()
    messages.keep(ABOUT_DRUMS, messageTo(AOIFE, 'Salut'))
    assert.equal(messages.read(['aoife', { musicianAnnounceId: 'bass' }]), null)
    assert.equal(messages.read(['aoife', null]), null)
    assert.equal(messages.read(['zoe', { musicianAnnounceId: 'drums' }]), null)
    assert.equal(messages.read(FROM_INBOX), null)
  })

  it('gives the inbox back its text with the member it was for', () => {
    const messages = createUnsentMessages()
    messages.keep(FROM_INBOX, messageTo(null, 'Salut'))
    messages.keep(FROM_INBOX, messageTo(ZOE, 'Salut'))
    assert.deepEqual(messages.read(FROM_INBOX), messageTo(ZOE, 'Salut'))
    assert.equal(messages.read(['zoe', null]), null)
  })

  it('forgets a message sent, cancelled or emptied', () => {
    const messages = createUnsentMessages()
    messages.keep(ABOUT_DRUMS, messageTo(AOIFE, 'Salut'))
    messages.forget(ABOUT_DRUMS)
    assert.equal(messages.read(ABOUT_DRUMS), null)

    messages.keep(ABOUT_DRUMS, messageTo(AOIFE, 'Salut'))
    messages.keep(ABOUT_DRUMS, messageTo(AOIFE, '  '))
    assert.equal(messages.read(ABOUT_DRUMS), null)
  })

  it('forgets every message at once', () => {
    const messages = createUnsentMessages()
    messages.keep(ABOUT_DRUMS, messageTo(AOIFE, 'Salut'))
    messages.keep(FROM_INBOX, messageTo(ZOE, 'Hello'))
    messages.clear()
    assert.equal(messages.read(ABOUT_DRUMS), null)
    assert.equal(messages.read(FROM_INBOX), null)
  })
})
