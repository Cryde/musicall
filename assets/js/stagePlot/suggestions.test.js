import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { BUILDERS } from './registry.js'
import { FAMILY_SUGGESTIONS, SUGGESTIONS } from './suggestions.js'

describe('stage plot suggestions', () => {
  it('suggests rows for placed models only', () => {
    assert.deepEqual(
      Object.keys(SUGGESTIONS).filter((slug) => !(slug in BUILDERS)),
      []
    )
  })

  // Gathering them would otherwise keep one family's rows for a slug and drop the other's.
  it('suggests for each model in one family only', () => {
    const suggested = FAMILY_SUGGESTIONS.flatMap((suggestions) => Object.keys(suggestions))

    assert.equal(new Set(suggested).size, suggested.length)
  })

  // A placed element's row is found again by its key within its list, as the PoC's patch list does.
  it("gives each of an element's rows its own key in its list", () => {
    const repeated = Object.entries(SUGGESTIONS).filter(([, { items }]) => {
      const keys = items.map((row) => `${row.list}:${row.key}`)
      return new Set(keys).size !== keys.length
    })

    assert.deepEqual(repeated, [])
  })
})
