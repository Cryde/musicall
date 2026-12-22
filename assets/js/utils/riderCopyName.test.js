import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { MAX_NAME_LENGTH } from '../constants/techRider.js'
import { copyNameIn } from './riderCopyName.js'
import { RIDER_LANGUAGES } from './riderLanguage.js'

describe('copyNameIn', () => {
  it("ends the source's name in the language of the copy", () => {
    assert.equal(copyNameIn('fr', 'Rider 2026'), 'Rider 2026 (copie)')
    assert.equal(copyNameIn('en', 'Rider 2026'), 'Rider 2026 (copy)')
  })

  it('trims a long name rather than the suffix, whatever the language', () => {
    for (const language of RIDER_LANGUAGES) {
      const name = copyNameIn(language, 'a'.repeat(MAX_NAME_LENGTH))

      assert.equal(name.length, MAX_NAME_LENGTH)
      assert.match(name, /a \(cop(ie|y)\)$/)
    }
  })
})
