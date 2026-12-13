import { ICON_TAGS } from '../stagePlot/catalogue.js'
import { foldForSearch } from './searchText.js'

/** Text as the catalogue search reads it: folded, then cut at anything not a letter or a digit. */
export function searchWords(text) {
  return foldForSearch(text)
    .split(/[^\p{L}\p{N}]+/u)
    .filter(Boolean)
}

/**
 * The words of each icon's label, slug and tags in every language, by slug: built once, not on every
 * keystroke. « kick » finds the kick drum in a French interface, « grosse caisse » in an English one.
 */
export function searchIndex(icons) {
  return new Map(
    icons.map((icon) => {
      const tags = Object.values(ICON_TAGS[icon.slug] ?? {}).join(' ')
      return [icon.slug, searchWords(`${icon.label} ${icon.slug} ${tags}`)]
    })
  )
}

/**
 * Each typed word must start one of the icon's words: « saxo » finds the saxophones, while « tar »
 * does not find « Guitare ».
 */
function startsAWord(words, queryWords) {
  return queryWords.every((typed) => words.some((word) => word.startsWith(typed)))
}

/**
 * The catalogue as the picker shows it: one section per family holding a match, in the families'
 * order, each icon where it is served. A search shows every match, so it folds nothing.
 */
export function catalogueSections(icons, index, { query = '', category = null, folded = [] } = {}) {
  const queryWords = searchWords(query)
  const isSearching = queryWords.length > 0
  const matches = icons.filter(
    (icon) =>
      (category === null || icon.category === category) &&
      (!isSearching || startsAWord(index.get(icon.slug) ?? [], queryWords))
  )

  const byFamily = new Map()
  for (const icon of matches) {
    if (!byFamily.has(icon.family)) {
      byFamily.set(icon.family, {
        family: icon.family,
        label: icon.family_label,
        position: icon.family_position,
        icons: [],
        isFolded: !isSearching && folded.includes(icon.family)
      })
    }
    byFamily.get(icon.family).icons.push(icon)
  }

  const sections = [...byFamily.values()].toSorted((a, b) => a.position - b.position)

  return { sections, matchCount: matches.length, isSearching }
}

/** The folded families once `family` is folded or unfolded. */
export function toggledFold(folded, family) {
  return folded.includes(family) ? folded.filter((other) => other !== family) : [...folded, family]
}

/** The folded families as stored, or none when what is stored is not a list of them. */
export function parseFolds(stored) {
  try {
    const folds = JSON.parse(stored)
    return Array.isArray(folds) ? folds.filter((family) => typeof family === 'string') : []
  } catch {
    return []
  }
}
