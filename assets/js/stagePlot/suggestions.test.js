import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import {
  DI_TYPES,
  MONITOR_TYPES,
  PATCH_STANDS,
  patchOptionsIn
} from '../constants/techRiderPatchOptions.js'
import { RIDER_LANGUAGES } from '../utils/riderLanguage.js'
import {
  GROUP_ORDER,
  NAMING_RULES,
  placedEntries,
  ROLE_KEYS,
  suggestedRows,
  suggestionsFor
} from '../utils/stagePlotPatch.js'
import { ICON_VARIANTS } from './catalogue.js'
import SCHEMA from './propertySchema.json' with { type: 'json' }
import { BUILDERS } from './registry.js'
import { FAMILY_SUGGESTIONS, SUGGESTIONS } from './suggestions.js'
import { variantsOf } from './variants.js'

/**
 * Each model's rows as `[name, entry, items]`: an entry's own, then each of its variants' (#1528), then
 * its own with those a property value brings (#1538).
 */
const ROW_LISTS = Object.entries(SUGGESTIONS).flatMap(([slug, entry]) => [
  [slug, entry, entry.items],
  ...Object.entries(entry.variants ?? {}).map(([variant, items]) => [
    `${slug}.${variant}`,
    entry,
    items
  ]),
  ...Object.entries(entry.byProperty ?? {}).flatMap(([property, byValue]) =>
    Object.entries(byValue).map(([value, items]) => [
      `${slug} ${property}=${value}`,
      entry,
      [...entry.items, ...items]
    ])
  )
])

/**
 * What a model suggests in French, one `list:key name` per row. Without the catalogue's sizes, a line
 * that names them keeps the name it had before (#1537).
 */
const rowsOf = (icon, variant = null) =>
  suggestionsFor({ id: 'e1', icon, variant }, {}, null, 'fr').map(
    (row) => `${row.list}:${row.key} ${row.name}`
  )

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

  it('suggests rows for the variants its entry comes in only', () => {
    const unknown = Object.entries(SUGGESTIONS).flatMap(([slug, { variants }]) =>
      Object.keys(variants ?? {})
        .filter((variant) => !variantsOf(ICON_VARIANTS[slug] ?? []).includes(variant))
        .map((variant) => `${slug}.${variant}`)
    )

    assert.deepEqual(unknown, [])
  })

  it('brings rows by a property its model has only (#1538)', () => {
    const unknown = Object.entries(SUGGESTIONS).flatMap(([slug, { byProperty }]) =>
      Object.keys(byProperty ?? {})
        .filter((property) => !(SCHEMA[slug] ?? []).some(({ name }) => name === property))
        .map((property) => `${slug}: ${property}`)
    )

    assert.deepEqual(unknown, [])
  })

  // The kit's order (#1538) sorts the inputs of one group: alone, a model's keep the order it lists.
  it("proposes every model's checked inputs in the order it lists them", () => {
    const reordered = Object.entries(SUGGESTIONS).flatMap(([icon, entry]) =>
      [null, ...Object.keys(entry.variants ?? {})].flatMap((variant) => {
        const element = { id: 'e1', icon, variant, x: 0.5, y: 0.5 }
        const plot = { elements: [element], stage: null, rows: { inputs: [] }, iconsBySlug: {} }
        const listed = suggestionsFor(element)
          .filter((row) => row.list === 'inputs' && row.checked)
          .map((row) => row.key)
        const proposed = suggestedRows(placedEntries([element], plot), plot).inputs.map(
          (row) => row.suggestion
        )

        return proposed.join() === listed.join() ? [] : [`${icon}.${variant}`]
      })
    )

    assert.deepEqual(reordered, [])
  })

  // A placed element's row is found again by its key within its list, as the PoC's patch list does.
  it("gives each of an element's rows its own key in its list", () => {
    const repeated = ROW_LISTS.filter(([, , items]) => {
      const keys = items.map((row) => `${row.list}:${row.key}`)
      return new Set(keys).size !== keys.length
    }).map(([name]) => name)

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
    const broken = ROW_LISTS.filter(([, { role }]) => role !== undefined)
      .filter(([, { role }, items]) => {
        const keys = items.map((row) => `${row.list}:${row.key}`)
        return !(role in ROLE_KEYS) || ROLE_KEYS[role].some((key) => !keys.includes(key))
      })
      .map(([name]) => name)

    assert.deepEqual(broken, [])
  })

  it('names rows only by a naming rule that exists', () => {
    const unknown = Object.entries(SUGGESTIONS)
      .filter(([, { naming }]) => naming !== undefined && !(naming in NAMING_RULES))
      .map(([slug, { naming }]) => `${slug}: ${naming}`)

    assert.deepEqual(unknown, [])
  })

  it("offers an input a stand and an output a monitor from the patch list's lists", () => {
    const offTheList = ROW_LISTS.flatMap(([name, , items]) =>
      items
        .filter(
          (row) =>
            (row.list === 'inputs' && !patchOptionsIn(PATCH_STANDS, 'fr').includes(row.stand)) ||
            (row.list === 'outputs' && !patchOptionsIn(MONITOR_TYPES, 'fr').includes(row.type))
        )
        .map((row) => `${name}:${row.key}`)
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
    const offTheList = ROW_LISTS.flatMap(([name, , items]) =>
      items
        .filter((row) => row.microphone !== undefined)
        .filter(
          (row) =>
            typeof row.microphone !== 'string' ||
            (/\bDI\b/.test(row.microphone) &&
              !patchOptionsIn(DI_TYPES, 'fr').includes(row.microphone))
        )
        .map((row) => `${name}:${row.key}`)
    )

    assert.deepEqual(offTheList, [])
  })

  it('names each line of backline in every rider language', () => {
    const unnamed = ROW_LISTS.flatMap(([name, , items]) =>
      items
        .filter((row) => row.list === 'backline')
        .filter(
          (row) =>
            typeof row.name !== 'object' ||
            RIDER_LANGUAGES.some((language) => !row.name[language]?.trim())
        )
        .map((row) => `${name}:${row.list}:${row.key}`)
    )

    assert.deepEqual(unnamed, [])
  })

  // A line named before it named its sizes still follows a change, in the rider's language (#1537).
  it('keeps the former name of each line naming its sizes in every rider language', () => {
    const halfWritten = ROW_LISTS.flatMap(([name, , items]) =>
      items
        .filter((row) => /\{\w+\}/.test(Object.values(row.name).join(' ')))
        .filter(
          (row) =>
            typeof row.former !== 'object' ||
            RIDER_LANGUAGES.some((language) => !row.former[language]?.trim())
        )
        .map((row) => `${name}:${row.list}:${row.key}`)
    )

    assert.deepEqual(halfWritten, [])
  })

  // TechRiderStagePlotIcon::properties() names a drum's sizes so: its own, or its tom's.
  it("writes in a drum's sizes only, the same in every rider language", () => {
    const offTheSchema = ROW_LISTS.flatMap(([name, , items]) =>
      items
        .filter((row) => typeof row.name === 'object')
        .filter((row) => {
          const placeholders = RIDER_LANGUAGES.map((language) =>
            [...row.name[language].matchAll(/\{(\w+)\}/g)].map(([, property]) => property).sort()
          )

          return (
            placeholders.some((names) => names.join() !== placeholders[0].join()) ||
            placeholders[0].some((property) => !/^(tom_\d_)?(diameter|depth)$/.test(property))
          )
        })
        .map((row) => `${name}:${row.list}:${row.key}`)
    )

    assert.deepEqual(offTheSchema, [])
  })

  // Input names are trade English, written once; a name written per language has to be written in each.
  it('writes a name given per language in every rider language', () => {
    const halfWritten = ROW_LISTS.flatMap(([name, , items]) =>
      items
        .filter((row) => typeof row.name === 'object')
        .filter((row) => RIDER_LANGUAGES.some((language) => !row.name[language]?.trim()))
        .map((row) => `${name}:${row.list}:${row.key}`)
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

  // A kick's toms are the kit's toms: beside a kit, its TOM 1 and its line of toms start unchecked.
  it("names every row of a kick drum, in every variant, with the kit's keys", () => {
    const kitKeys = new Set(SUGGESTIONS.drum_kit.items.map((row) => `${row.list}:${row.key}`))
    const offTheKit = ROW_LISTS.filter(([name]) => name.split('.')[0] === 'kick_drum').flatMap(
      ([name, , items]) =>
        items
          .map((row) => `${row.list}:${row.key}`)
          .filter((key) => !kitKeys.has(key))
          .map((key) => `${name} ${key}`)
    )

    assert.deepEqual(offTheKit, [])
  })

  it('suggests the rows of a kick drum for its pedal and its toms (#1528)', () => {
    const kick = ['inputs:kick-in KICK IN', 'inputs:kick-out KICK OUT']
    const tom1 = 'inputs:tom-1 TOM 1'
    const tom2 = 'inputs:tom-2 TOM 2'
    const pedal = 'backline:kick Grosse caisse 22" et sa pédale'
    const doublePedal = 'backline:kick Grosse caisse 22" et sa double pédale'
    const oneTom = 'backline:toms Tom 12"'
    const twoToms = 'backline:toms Toms 10" et 12"'

    assert.deepEqual(rowsOf('kick_drum'), [...kick, pedal])
    assert.deepEqual(rowsOf('kick_drum', 'one_tom'), [...kick, tom1, pedal, oneTom])
    assert.deepEqual(rowsOf('kick_drum', 'two_toms'), [...kick, tom1, tom2, pedal, twoToms])
    assert.deepEqual(rowsOf('kick_drum', 'double_pedal'), [...kick, doublePedal])
    assert.deepEqual(rowsOf('kick_drum', 'double_pedal_one_tom'), [
      ...kick,
      tom1,
      doublePedal,
      oneTom
    ])
    assert.deepEqual(rowsOf('kick_drum', 'double_pedal_two_toms'), [
      ...kick,
      tom1,
      tom2,
      doublePedal,
      twoToms
    ])
  })

  it('suggests the rows of the default kick drum for a variant it does not come in', () => {
    assert.deepEqual(rowsOf('kick_drum', 'rack_io_4u'), rowsOf('kick_drum'))
  })

  it('suggests a tom on its stand one TOM input and its line of backline', () => {
    assert.deepEqual(rowsOf('tom_stand'), [
      'inputs:tom TOM',
      'backline:tom-stand Tom 12" et son pied de caisse claire'
    ])
  })

  it('writes the double pedal and the toms of a kick drum in English', () => {
    assert.deepEqual(
      suggestionsFor(
        { id: 'e1', icon: 'kick_drum', variant: 'double_pedal_two_toms' },
        {},
        null,
        'en'
      )
        .filter((row) => row.list === 'backline')
        .map((row) => row.name),
      ['22" kick drum and double pedal', '10" and 12" rack toms']
    )
  })

  it('suggests gear without its stand its rows but the line of that stand or table (#1539)', () => {
    const standLines = {
      sampler: 'backline:stand Pied de sampler',
      drum_machine: 'backline:stand Pied ou table',
      dj_controller: 'backline:table Table DJ',
      synth: 'backline:stand Stand de clavier',
      keyboard: null
    }
    for (const [icon, standLine] of Object.entries(standLines)) {
      const onItsStand = rowsOf(icon)

      assert.deepEqual(
        rowsOf(icon, 'no_stand'),
        onItsStand.filter((row) => row !== standLine),
        icon
      )
      assert.equal(onItsStand.includes(standLine), standLine !== null, icon)
    }
  })
})
