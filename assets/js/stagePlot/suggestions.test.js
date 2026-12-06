import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { MONITOR_TYPES, PATCH_STANDS } from '../constants/techRiderPatchOptions.js'
import { GROUP_ORDER, NAMING_RULES, ROLE_KEYS } from '../utils/stagePlotPatch.js'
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

  // A DI or a mic has no group of its own: it joins the source it stands by.
  it('files each model under a group of the patch list', () => {
    const misfiled = Object.entries(SUGGESTIONS).filter(
      ([, { group }]) => group !== null && !GROUP_ORDER.includes(group)
    )

    assert.deepEqual(misfiled, [])
  })

  // The context rules find a role's rows by key, so a role without them would never apply.
  it('gives each role the rows its rules look up', () => {
    const broken = Object.entries(SUGGESTIONS)
      .filter(([, { role }]) => role !== undefined)
      .filter(([, { role, items }]) => {
        const keys = items.map((row) => `${row.list}:${row.key}`)
        return !(role in ROLE_KEYS) || ROLE_KEYS[role].some((key) => !keys.includes(key))
      })
      .map(([slug]) => slug)

    assert.deepEqual(broken, [])
  })

  it('names rows only by a naming rule that exists', () => {
    const unknown = Object.entries(SUGGESTIONS)
      .filter(([, { naming }]) => naming !== undefined && !(naming in NAMING_RULES))
      .map(([slug, { naming }]) => `${slug}: ${naming}`)

    assert.deepEqual(unknown, [])
  })

  it("offers an input a stand and an output a monitor from the patch list's lists", () => {
    const offTheList = Object.entries(SUGGESTIONS).flatMap(([slug, { items }]) =>
      items
        .filter(
          (row) =>
            (row.list === 'inputs' && !PATCH_STANDS.includes(row.stand)) ||
            (row.list === 'outputs' && !MONITOR_TYPES.includes(row.type))
        )
        .map((row) => `${slug}:${row.key}`)
    )

    assert.deepEqual(offTheList, [])
  })

  // The parts of a kit name the same gear with the kit's keys, so beside a kit they start unchecked.
  it("names a drum part's gear with the kit's keys", () => {
    const kitKeys = new Set(SUGGESTIONS.drum_kit.items.map((row) => `${row.list}:${row.key}`))
    const backlineKeys = (slug) =>
      SUGGESTIONS[slug].items
        .filter((row) => row.list === 'backline')
        .map((row) => `${row.list}:${row.key}`)

    for (const slug of ['drum_stool', 'cymbal_straight', 'cymbal_boom', 'floor_tom']) {
      assert.ok(
        backlineKeys(slug).every((key) => kitKeys.has(key)),
        `${slug} names its gear with a key the kit does not use`
      )
    }
  })
})
