import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { conversationPreview } from './conversationPreview.js'

const ME = { username: 'admin', display_name: 'Alex' }
const LEA = { username: 'lea', display_name: 'Léa' }

const row = (lastMessage, thread = {}) => ({ thread: { ...thread, last_message: lastMessage } })
const band = (lastMessage) => row(lastMessage, { band_space_id: 'space' })

describe('conversationPreview', () => {
  it('says when the last message is the reader’s, in a direct conversation and in a band', () => {
    const mine = { author: ME, content_preview: '18 h, parfait' }
    assert.equal(conversationPreview(row(mine), 'admin'), 'Toi\u00a0: 18 h, parfait')
    assert.equal(conversationPreview(band(mine), 'admin'), 'Toi\u00a0: 18 h, parfait')
  })

  it('names the author in a band only, where the row does not already', () => {
    const theirs = { author: LEA, content_preview: 'On la joue samedi ?' }
    assert.equal(conversationPreview(band(theirs), 'admin'), 'Léa\u00a0: On la joue samedi ?')
    assert.equal(conversationPreview(row(theirs), 'admin'), 'On la joue samedi ?')
  })

  it('says there is no message yet, whoever could have written it', () => {
    assert.equal(conversationPreview(band(null), 'admin'), 'Aucun message')
    assert.equal(conversationPreview(row(null), undefined), 'Aucun message')
  })
})
