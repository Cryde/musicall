import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import {
  DI_TYPES,
  MONITOR_TYPES,
  PATCH_STANDS,
  patchOptionsIn
} from '../constants/techRiderPatchOptions.js'
import { RIDER_LANGUAGES } from '../utils/riderLanguage.js'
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
            (row.list === 'inputs' && !patchOptionsIn(PATCH_STANDS, 'fr').includes(row.stand)) ||
            (row.list === 'outputs' && !patchOptionsIn(MONITOR_TYPES, 'fr').includes(row.type))
        )
        .map((row) => `${slug}:${row.key}`)
    )

    assert.deepEqual(offTheList, [])
  })

  // The plot writes its rows in the rider's language (#1498), from the patch list's own lists.
  it('writes every stand, monitor type and DI once in each rider language', () => {
    for (const options of [PATCH_STANDS, MONITOR_TYPES, DI_TYPES]) {
      for (const language of RIDER_LANGUAGES) {
        const written = patchOptionsIn(options, language)
        assert.ok(written.every((option) => option?.trim()))
        assert.equal(new Set(written).size, written.length)
      }
    }
  })

  // A microphone model is trade English, written once; a DI follows the list of DI boxes.
  it('proposes a microphone by its model or from the list of DI boxes', () => {
    const offTheList = Object.entries(SUGGESTIONS).flatMap(([slug, { items }]) =>
      items
        .filter((row) => row.microphone !== undefined)
        .filter(
          (row) =>
            typeof row.microphone !== 'string' ||
            (/\bDI\b/.test(row.microphone) &&
              !patchOptionsIn(DI_TYPES, 'fr').includes(row.microphone))
        )
        .map((row) => `${slug}:${row.key}`)
    )

    assert.deepEqual(offTheList, [])
  })

  it('names each line of backline in every rider language', () => {
    const unnamed = Object.entries(SUGGESTIONS).flatMap(([slug, { items }]) =>
      items
        .filter((row) => row.list === 'backline')
        .filter(
          (row) =>
            typeof row.name !== 'object' ||
            RIDER_LANGUAGES.some((language) => !row.name[language]?.trim())
        )
        .map((row) => `${slug}:${row.list}:${row.key}`)
    )

    assert.deepEqual(unnamed, [])
  })

  // Input names are trade English, written once; a name written per language has to be written in each.
  it('writes a name given per language in every rider language', () => {
    const halfWritten = Object.entries(SUGGESTIONS).flatMap(([slug, { items }]) =>
      items
        .filter((row) => typeof row.name === 'object')
        .filter((row) => RIDER_LANGUAGES.some((language) => !row.name[language]?.trim()))
        .map((row) => `${slug}:${row.list}:${row.key}`)
    )

    assert.deepEqual(halfWritten, [])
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
