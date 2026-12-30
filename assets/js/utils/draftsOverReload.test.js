import assert from 'node:assert/strict'
import { beforeEach, describe, it } from 'node:test'
import {
  CARRIED_LIFETIME_MS,
  carryDrafts,
  onReload,
  takeCarriedDrafts
} from './draftsOverReload.js'
import {
  bandChatKey,
  clearUnsentDrafts,
  directConversationKey,
  unsentChatDrafts,
  unsentMessages,
  unsentReplies
} from './unsentDrafts.js'

const NOW = 1_000_000
const BAND = bandChatKey('band-1')
const DIRECT = directConversationKey('thread-1')
const setlist = { id: 'setlist-1', type: 'setlist', title: 'Concert' }
const draftOf = (content, more = {}) => ({
  content,
  attachments: [],
  image: null,
  voiceNote: null,
  ...more
})

function memoryStorage() {
  const values = new Map()
  return {
    values,
    getItem: (key) => values.get(key) ?? null,
    setItem: (key, value) => values.set(key, value),
    removeItem: (key) => values.delete(key)
  }
}

const blockedStorage = {
  getItem: () => {
    throw new Error('SecurityError')
  },
  setItem: () => {
    throw new Error('QuotaExceededError')
  }
}

describe('the drafts carried over the reload of a stale tab', () => {
  let storage

  /** The page starts again: its memory is empty. */
  function reload({ after = 1_000 } = {}) {
    carryDrafts(storage, NOW)
    clearUnsentDrafts()
    takeCarriedDrafts(storage, NOW + after)
  }

  beforeEach(() => {
    clearUnsentDrafts()
    storage = memoryStorage()
  })

  it('gives back what a composer on screen was holding', () => {
    const forget = onReload(() =>
      unsentChatDrafts.keep(BAND, draftOf('Pour samedi', { attachments: [setlist] }))
    )
    reload()
    forget()

    assert.deepEqual(
      unsentChatDrafts.read(BAND),
      draftOf('Pour samedi', { attachments: [setlist] })
    )
  })

  it('asks nothing of a composer that has left', () => {
    let asked = 0
    onReload(() => asked++)()
    reload()

    assert.equal(asked, 0)
  })

  it('gives back the message being answered, and one typed in the new message window', () => {
    const quote = { id: 'message-1', content: 'On joue quoi ?' }
    const message = { recipient: { id: 'aoife' }, content: 'Salut' }
    unsentReplies.keep(DIRECT, quote)
    unsentMessages.keep([null, null], message)
    reload()

    assert.deepEqual(unsentReplies.read(DIRECT), quote)
    assert.deepEqual(unsentMessages.read([null, null]), message)
  })

  it('leaves the files out, which the storage cannot hold', () => {
    const file = new Blob(['...'])
    unsentChatDrafts.keep(
      DIRECT,
      draftOf('La photo', { image: file, voiceNote: { file, durationSeconds: 3 } })
    )
    reload()

    assert.deepEqual(unsentChatDrafts.read(DIRECT), draftOf('La photo'))
  })

  it('leaves nothing in the browser once the page has started again', () => {
    unsentChatDrafts.keep(BAND, draftOf('Pour samedi'))
    reload()

    assert.equal(storage.values.size, 0)
  })

  it('writes nothing when nothing was typed', () => {
    carryDrafts(storage, NOW)

    assert.equal(storage.values.size, 0)
  })

  it('gives nothing back in a tab reopened later', () => {
    unsentChatDrafts.keep(BAND, draftOf('Pour samedi'))
    reload({ after: CARRIED_LIFETIME_MS + 1 })

    assert.equal(unsentChatDrafts.read(BAND), null)
    assert.equal(storage.values.size, 0)
  })

  it('stops neither the reload nor the start of the page when the storage is blocked', () => {
    unsentChatDrafts.keep(BAND, draftOf('Pour samedi'))
    carryDrafts(blockedStorage, NOW)
    clearUnsentDrafts()
    takeCarriedDrafts(blockedStorage, NOW)
    takeCarriedDrafts(null, NOW)

    assert.equal(unsentChatDrafts.read(BAND), null)
  })
})
