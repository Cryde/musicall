// The rows each instrument suggests for the patch list, by slug, read by #1466. Kept apart from the
// catalogue so the picker's bundle does not carry them.
import { SUGGESTIONS as AMPS } from './families/amps/suggestions.js'
import { SUGGESTIONS as AUDIO } from './families/audio/suggestions.js'
import { SUGGESTIONS as DRUMS } from './families/drums/suggestions.js'
import { SUGGESTIONS as GUITARS } from './families/guitars/suggestions.js'
import { SUGGESTIONS as KEYS } from './families/keys/suggestions.js'
import { SUGGESTIONS as MACHINES } from './families/machines/suggestions.js'
import { SUGGESTIONS as OTHER } from './families/other/suggestions.js'
import { SUGGESTIONS as PERCUSSION } from './families/percussion/suggestions.js'
import { SUGGESTIONS as STRINGS } from './families/strings/suggestions.js'
import { SUGGESTIONS as WINDS } from './families/winds/suggestions.js'

export const FAMILY_SUGGESTIONS = [
  DRUMS,
  PERCUSSION,
  GUITARS,
  STRINGS,
  KEYS,
  WINDS,
  AMPS,
  MACHINES,
  AUDIO,
  OTHER
]

export const SUGGESTIONS = Object.assign({}, ...FAMILY_SUGGESTIONS)
