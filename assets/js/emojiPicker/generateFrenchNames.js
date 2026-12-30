// `npm run emoji-names`: writes the French name and keywords of every emoji of vue3-emoji-picker, which only
// knows English ones. A developer runs it after an update of the picker, when the test finds a name missing,
// and commits the output. Not a dependency: emojibase-data is 52 MB for this one file.
import { writeFile } from 'node:fs/promises'
import { defaultEmojis } from 'vue3-emoji-picker/core'

// MIT, from the Unicode CLDR.
const SOURCE = 'https://cdn.jsdelivr.net/npm/emojibase-data@18.0.0/fr/compact.json'
const OUTPUT = new URL('./frenchNames.json', import.meta.url)

/** The variation selector is not written in the same places on both sides. */
function comparable(unicode) {
  return unicode.toLowerCase().replaceAll('-fe0f', '')
}

const response = await fetch(SOURCE)
if (!response.ok) throw new Error(`${SOURCE} answered ${response.status}`)

const namesByUnicode = new Map(
  (await response.json()).map(({ hexcode, label, tags = [] }) => [
    comparable(hexcode),
    [...new Set([label, ...tags])]
  ])
)
const lines = Object.values(defaultEmojis)
  .flat()
  .filter(({ u }) => namesByUnicode.has(comparable(u)))
  .map(({ u }) => `  "${u}": ${JSON.stringify(namesByUnicode.get(comparable(u)))}`)

await writeFile(OUTPUT, `{\n${lines.join(',\n')}\n}\n`)
console.log(`${lines.length} emoji written to ${OUTPUT.pathname}`)
