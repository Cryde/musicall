import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { chatReactionLabel, reactionCharacterFor, reactionKeyFor } from './chatReactions.js'

// Shared with tests/Unit/Service/Message/ReactionEmojiTest.php and the Flutter app's own suite: the
// three must derive the same key byte for byte (#1477).
const KEY_TABLE = [
  ['🎹', '1f3b9'],
  ['👍🏽', '1f44d-1f3fd'],
  ['🇫🇷', '1f1eb-1f1f7'],
  ['🏴‍☠️', '1f3f4-200d-2620-fe0f'],
  ['1️⃣', '31-fe0f-20e3'],
  ['🏴󠁧󠁢󠁳󠁣󠁴󠁿', '1f3f4-e0067-e0062-e0073-e0063-e0074-e007f']
]

describe('reactionKeyFor', () => {
  for (const [character, key] of KEY_TABLE) {
    it(`keys ${character} as ${key}`, () => {
      assert.equal(reactionKeyFor(character), key)
    })
  }

  it('keys a quick pick by its slug, whichever picker it came from', () => {
    assert.equal(reactionKeyFor('👍'), 'thumbs_up')
    assert.equal(reactionKeyFor('❤️'), 'heart')
    assert.equal(reactionKeyFor('❤'), 'heart')
    assert.equal(reactionKeyFor('✅'), 'check')
    assert.equal(reactionKeyFor('🎸'), 'guitar')
  })
})

describe('reactionCharacterFor', () => {
  for (const [character, key] of KEY_TABLE) {
    it(`reads ${key} back as ${character}`, () => {
      assert.equal(reactionCharacterFor(key), character)
    })
  }

  it('reads a slug as its quick pick', () => {
    assert.equal(reactionCharacterFor('thumbs_up'), '👍')
    assert.equal(reactionCharacterFor('heart'), '❤️')
  })

  it('reads nothing out of a key that names no character', () => {
    for (const key of ['aubergine', '', '01f3b9', '1F3B9', '1f3b9-', 'ffffff', '🎹']) {
      assert.equal(reactionCharacterFor(key), null, key)
    }
  })
})

describe('chatReactionLabel', () => {
  it('names an emoji outside the quick picks by the emoji itself', () => {
    assert.equal(chatReactionLabel('1f3b9'), '🎹')
  })

  it('falls back to a generic name for a key that names nothing', () => {
    assert.equal(chatReactionLabel('aubergine'), chatReactionLabel('also-nothing'))
    assert.notEqual(chatReactionLabel('aubergine'), 'aubergine')
  })
})
