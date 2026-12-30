import assert from 'node:assert/strict'
import { afterEach, describe, it } from 'node:test'
import { createSSRApp } from 'vue'
import { renderToString } from 'vue/server-renderer'
import EmojiPicker from 'vue3-emoji-picker'
import {
  createPicker,
  defaultEmojis,
  getDefaultStorage,
  RECENT_STORAGE_KEY,
  unicodeToEmoji
} from 'vue3-emoji-picker/core'
import FRENCH_NAMES from './frenchNames.json' with { type: 'json' }
import { frenchPickerOptions } from './frenchPicker.js'

const TITLES = Object.fromEntries(
  ['recent', ...Object.keys(defaultEmojis)].map((key) => [key, `Titre de ${key}`])
)

afterEach(() => getDefaultStorage().removeItem(RECENT_STORAGE_KEY))

/** The picker the site shows, without its screen. */
function frenchPicker() {
  return createPicker({
    recent: 'recent',
    i18n: { categories: TITLES },
    ...frenchPickerOptions(TITLES)
  })
}

function useRecently(unicode) {
  getDefaultStorage().setItem(RECENT_STORAGE_KEY, JSON.stringify([{ u: unicode, count: 1, at: 1 }]))
}

function found(picker, search) {
  picker.setSearch(search)
  return Object.values(picker.results())
    .flat()
    .map(({ u }) => unicodeToEmoji(u))
}

describe('the French names of the emoji picker', () => {
  it('has one for every emoji of the picker', () => {
    const nameless = Object.values(defaultEmojis)
      .flat()
      .filter(({ u }) => !FRENCH_NAMES[u]?.[0])
      .map(({ u, n }) => `${unicodeToEmoji(u)} ${n[0]}`)

    assert.deepEqual(nameless, [], 'the picker has new emoji: run `npm run emoji-names`')
  })

  it('finds an emoji by its French names, as they are written or typed', () => {
    const picker = frenchPicker()
    const expected = {
      cœur: '❤️',
      coeur: '❤️',
      COEUR: '❤️',
      guitare: '🎸',
      feu: '🔥',
      fête: '🎉',
      fete: '🎉',
      'feu d’artifice': '🎆',
      "feu d'artifice": '🎆',
      belgique: '🇧🇪'
    }
    for (const [search, emoji] of Object.entries(expected)) {
      assert.ok(found(picker, search).includes(emoji), search)
    }
  })

  it('still finds one by its English names and codes', () => {
    const picker = frenchPicker()
    for (const [search, emoji] of [
      ['heart', '❤️'],
      ['fire', '🔥'],
      ['thumbsup', '👍']
    ]) {
      assert.ok(found(picker, search).includes(emoji), search)
    }
  })

  it('names each emoji in French, the recent ones too', () => {
    useRecently('1f3b8')
    const { recent, fr_food_drink: food } = frenchPicker().results()

    assert.deepEqual(
      recent.map(({ n }) => n[0]),
      ['guitare']
    )
    assert.equal(food.find(({ u }) => u === '1f35e').n[0], 'pain')
  })

  it('writes under the grid the name of the emoji pointed at, and keeps it between two', () => {
    const { style, onMouseover, onFocusin } = frenchPickerOptions(TITLES)
    const written = []
    const picker = {
      querySelector: (selector) => ({
        style: { setProperty: (name, value) => written.push([selector, name, value]) }
      })
    }
    const over = (label) => ({
      currentTarget: picker,
      target: {
        closest: (selector) =>
          label && selector === '.v3-emojis button' ? { getAttribute: () => label } : null
      }
    })
    assert.deepEqual(style, { '--emoji-name': '"visage rieur"' })

    onMouseover(over('guitare'))
    onMouseover(over(null))
    onFocusin(over('pain'))

    assert.deepEqual(written, [
      ['.v3-foot-left', '--emoji-name', '"guitare"'],
      ['.v3-foot-left', '--emoji-name', '"pain"']
    ])
  })

  it('keeps the categories, their order, and the skin tones of the picker', () => {
    const picker = frenchPicker()
    const { customCategories } = picker.getState().options
    const [recent, ...categories] = customCategories

    assert.deepEqual(
      picker.categories().map(({ title }) => title),
      Object.values(TITLES)
    )
    assert.deepEqual(recent.emojis, [])
    assert.deepEqual(
      categories.map(({ emojis }) => emojis.map(({ u, v }) => [u, v])),
      Object.values(defaultEmojis).map((emojis) => emojis.map(({ u, v }) => [u, v]))
    )
    for (const { key, icon } of categories) assert.match(icon ?? '', /^data:image\/svg/, key)
  })

  // The component has its own copy of the emoji and of the rules above, and its line under the grid is styled by
  // these classes.
  it('comes out in French from the component, with the classes the name relies on', async () => {
    useRecently('1f3b8')
    const page = await renderToString(
      createSSRApp(EmojiPicker, { recent: 'recent', ...frenchPickerOptions(TITLES) })
    )
    const [firstEmoji] = page.match(/class="v3-emojis".*?<button[^>]*>/s)

    assert.match(firstEmoji, /aria-label="guitare"/)
    assert.match(page, /class="v3-footer".*class="v3-foot-left".*class="v3-text"/s)
    assert.doesNotMatch(page, /aria-label="grinning face"/)
  })
})
