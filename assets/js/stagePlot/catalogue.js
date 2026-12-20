// The words a search matches for each icon, beyond its label and slug: what a musician might type,
// accents ignored, in French and in English. Both are searched whatever the interface's language,
// since the label comes in that language only. The models stay generic, but a tag may name a
// standard mic (« sm58 ») people search by. Each family keeps its own in its catalogue.js, which
// never reaches three.js, so the picker can read them.
import { TAGS as AMPS } from './families/amps/catalogue.js'
import { TAGS as AUDIO, VARIANTS as AUDIO_VARIANTS } from './families/audio/catalogue.js'
import {
  PROPERTY_PARTS as DRUM_PARTS,
  VARIANTS as DRUM_VARIANTS,
  TAGS as DRUMS
} from './families/drums/catalogue.js'
import { TAGS as GUITARS } from './families/guitars/catalogue.js'
import { TAGS as KEYS, VARIANTS as KEYS_VARIANTS } from './families/keys/catalogue.js'
import { TAGS as LIGHTING } from './families/lighting/catalogue.js'
import { TAGS as MACHINES, VARIANTS as MACHINES_VARIANTS } from './families/machines/catalogue.js'
import { TAGS as OTHER, PROPERTY_PARTS as OTHER_PARTS } from './families/other/catalogue.js'
import { TAGS as PERCUSSION } from './families/percussion/catalogue.js'
import { TAGS as STRINGS } from './families/strings/catalogue.js'
import { TAGS as WINDS } from './families/winds/catalogue.js'

export const FAMILY_TAGS = [
  DRUMS,
  PERCUSSION,
  GUITARS,
  STRINGS,
  KEYS,
  WINDS,
  AMPS,
  MACHINES,
  AUDIO,
  LIGHTING,
  OTHER
]

/** By slug: `{ fr, en }`. */
export const ICON_TAGS = Object.assign({}, ...FAMILY_TAGS)

/** By slug: the choices an element of the entry offers in « Propriétés » (#1528), read by variants.js. */
export const ICON_VARIANTS = {
  ...DRUM_VARIANTS,
  ...KEYS_VARIANTS,
  ...MACHINES_VARIANTS,
  ...AUDIO_VARIANTS
}

/** By part, or by slug for the element's own: the name of a row of sizes in « Propriétés » (#1537). */
export const PROPERTY_PARTS = { ...DRUM_PARTS, ...OTHER_PARTS }
