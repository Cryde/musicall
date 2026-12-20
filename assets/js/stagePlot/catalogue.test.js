import assert from 'node:assert/strict'
import { readFile } from 'node:fs/promises'
import { describe, it } from 'node:test'
import { FAMILY_TAGS, ICON_TAGS } from './catalogue.js'
import { BUILDERS } from './registry.js'

const CATALOGUE = new URL('./catalogue.js', import.meta.url)
const ARTWORK_PAGE = new URL('./artwork/pictures.js', import.meta.url)

/** Every module `file` imports, itself included, following relative imports and naming bare ones. */
async function importGraph(file, seen = new Set()) {
  if (seen.has(file.href)) return seen
  seen.add(file.href)
  const source = await readFile(file, 'utf8')
  for (const [, specifier] of source.matchAll(/^\s*(?:import|export)\b[^'"]*?from\s+'([^']+)'/gm)) {
    if (specifier.startsWith('.')) await importGraph(new URL(specifier, file), seen)
    else seen.add(specifier)
  }
  return seen
}

describe('stage plot catalogue', () => {
  it('has tags for every model, and a model for every tagged slug', () => {
    assert.deepEqual(Object.keys(ICON_TAGS).sort(), Object.keys(BUILDERS).sort())
  })

  it('tags every model in French and in English', () => {
    const untagged = Object.entries(ICON_TAGS)
      .filter(
        ([, tags]) => Object.keys(tags).join() !== 'fr,en' || !tags.fr.trim() || !tags.en.trim()
      )
      .map(([slug]) => slug)

    assert.deepEqual(untagged, [])
  })

  it('tags each model in one family only', () => {
    const tagged = FAMILY_TAGS.flatMap((tags) => Object.keys(tags))

    assert.equal(new Set(tagged).size, tagged.length)
  })

  // The picker reads this module: three.js, the models and the suggestions stay out of its bundle.
  it('reaches neither three.js, nor a family model, nor the suggestions', async () => {
    const graph = [...(await importGraph(CATALOGUE))]

    assert.deepEqual(
      graph.filter(
        (module) =>
          module === 'three' ||
          module.startsWith('three/') ||
          module.endsWith('/models.js') ||
          module.endsWith('suggestions.js')
      ),
      []
    )
    assert.ok(graph.some((module) => module.endsWith('/families/winds/catalogue.js')))
  })

  // `npm run stage-plot-artwork` serves three.js and this folder only: one import out of it, and
  // the page never loads.
  it('draws its models from three.js and its own folder only, as the artwork page serves them', async () => {
    const folder = new URL('./', import.meta.url).href
    const graph = [...(await importGraph(ARTWORK_PAGE))]

    assert.deepEqual(
      graph.filter(
        (module) => module !== 'three' && !module.startsWith('three/') && !module.startsWith(folder)
      ),
      []
    )
  })
})
