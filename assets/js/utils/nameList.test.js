import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { nameList } from './nameList.js'

/**
 * Pins the French the read receipt and the reaction pills share (#977, #1476), and the point past
 * which it counts instead of naming. The app ports it word for word.
 *
 * Run with `npm test`.
 */

describe('nameList', () => {
  it('is empty for nobody', () => {
    assert.equal(nameList([]), '')
  })

  it('is the name itself for one person', () => {
    assert.equal(nameList(['toi']), 'toi')
  })

  it('joins two names with « et »', () => {
    assert.equal(nameList(['toi', 'Lou']), 'toi et Lou')
  })

  it('joins three names with commas and a final « et »', () => {
    assert.equal(nameList(['toi', 'Lou', 'Marc']), 'toi, Lou et Marc')
  })

  it('counts the rest past three, never « et 1 autre »', () => {
    assert.equal(nameList(['toi', 'Lou', 'Marc', 'Paul']), 'toi, Lou et 2 autres')
    assert.equal(nameList(['toi', 'Lou', 'Marc', 'Paul', 'Jean']), 'toi, Lou et 3 autres')
  })
})
