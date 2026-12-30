import { markRaw } from 'vue'
import {
  buildLookup,
  createRecents,
  DEFAULT_EMOJI,
  defaultEmojis,
  RECENT_CATEGORY
} from 'vue3-emoji-picker/core'
import { CATEGORY_ICONS } from './categoryIcons.js'
import FRENCH_NAMES from './frenchNames.json' with { type: 'json' }

// Under the grid the picker writes a code, « :grinning: »: the name instead, in the room there is. No width of
// its own, or a long one would widen the popover around it.
const NAME_UNDER_GRID =
  '[&_.v3-footer]:gap-3 [&_.v3-foot-left]:flex-1 [&_.v3-foot-left]:after:w-0 [&_.v3-foot-left]:after:grow ' +
  '[&_.v3-foot-left]:after:truncate [&_.v3-foot-left]:after:content-(--emoji-name) [&_.v3-foot-left_.v3-text]:hidden'

const PICKER_EMOJIS = buildLookup()
const FRENCH_EMOJIS = Object.entries(defaultEmojis).map(([key, emojis]) => [
  key,
  emojis.map(inFrench)
])

/** Its English names stay after the French ones, so « fire » or « +1 » still find it. */
function inFrench(emoji) {
  const names = FRENCH_NAMES[emoji.u] ?? []

  return { ...emoji, n: [...names, ...names.map(asTyped), ...emoji.n] }
}

/** As a keyboard writes it: « coeur » for « cœur », and the straight apostrophe. */
function asTyped(name) {
  return name.replaceAll('œ', 'oe').replaceAll('’', "'")
}

/** Set on the line itself: on the picker, each name would restyle its 1,900 emoji. */
function showName({ target, currentTarget }) {
  const emoji = target.closest('.v3-emojis button')
  if (!emoji) return

  const line = currentTarget.querySelector('.v3-foot-left')
  line.style.setProperty('--emoji-name', JSON.stringify(emoji.getAttribute('aria-label')))
}

/**
 * The options that make vue3-emoji-picker French (#1675). Its own categories cannot be given other names, so
 * each comes back as a custom one under another key. « Récemment utilisés » too, or it would stay English:
 * that list is the one of the opening, and an emoji picked since is not in it.
 *
 * @param {Record<string, string>} titles of the categories, by the picker's own keys
 */
export function frenchPickerOptions(titles) {
  const recent = createRecents({ resolve: (unicode) => PICKER_EMOJIS.get(unicode) })
    .list()
    .map(inFrench)
  // Raw, or the picker goes through its 1,900 emoji once more to make them reactive.
  const customCategories = markRaw([
    { key: RECENT_CATEGORY, emojis: recent },
    ...FRENCH_EMOJIS.map(([key, emojis]) => ({
      key: `fr_${key}`,
      name: titles[key],
      icon: CATEGORY_ICONS[key],
      emojis
    }))
  ])

  return {
    customCategories,
    categories: customCategories.map(({ key }) => key),
    class: NAME_UNDER_GRID,
    // The emoji the picker shows there until another one is pointed at.
    style: { '--emoji-name': JSON.stringify(FRENCH_NAMES[DEFAULT_EMOJI.u][0]) },
    onMouseover: showName,
    onFocusin: showName
  }
}
