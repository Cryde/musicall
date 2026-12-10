import { i18n } from '../i18n/index.js'

/**
 * The eight quick picks of a chat reaction (#968): the one-tap row, before the full picker (#1477).
 *
 * The client half of a pair, `App\Enum\Message\MessageReactionEmoji` being the other: the row has to
 * offer them whether or not anybody has used them yet. The two are kept in step by
 * tests/Unit/Enum/Message/ChatReactionPaletteTest.php. Edit both, in the same order.
 *
 * The label is the accessible name, read through `chatReactionLabel()`: an emoji on its own gives a
 * screen reader nothing to read, and a PrimeVue tooltip gives no accessible name at all (#688).
 */
export const QUICK_REACTIONS = Object.freeze([
  { key: 'thumbs_up', emoji: '👍', labelKey: 'band_space_chat.reaction.thumbs_up' },
  { key: 'thumbs_down', emoji: '👎', labelKey: 'band_space_chat.reaction.thumbs_down' },
  { key: 'heart', emoji: '❤️', labelKey: 'band_space_chat.reaction.heart' },
  { key: 'laugh', emoji: '😂', labelKey: 'band_space_chat.reaction.laugh' },
  { key: 'party', emoji: '🎉', labelKey: 'band_space_chat.reaction.party' },
  { key: 'fire', emoji: '🔥', labelKey: 'band_space_chat.reaction.fire' },
  { key: 'guitar', emoji: '🎸', labelKey: 'band_space_chat.reaction.guitar' },
  { key: 'check', emoji: '✅', labelKey: 'band_space_chat.reaction.check' }
])

const VARIATION_SELECTOR_16 = '-fe0f'
const HEX_KEY = /^[1-9a-f][0-9a-f]{0,5}(?:-[1-9a-f][0-9a-f]{0,5})*$/

function hexKeyOf(character) {
  return Array.from(character, (codePoint) => codePoint.codePointAt(0).toString(16)).join('-')
}

/**
 * One emoji, one chip: a quick pick picked from the full picker lands on its slug, and so does a
 * quick pick sent without its U+FE0F (bare ❤).
 */
const SLUG_BY_HEX_KEY = Object.freeze(
  Object.fromEntries(
    QUICK_REACTIONS.flatMap(({ key, emoji }) => {
      const hexKey = hexKeyOf(emoji)
      const bare = hexKey.endsWith(VARIATION_SELECTOR_16)
        ? [[hexKey.slice(0, -VARIATION_SELECTOR_16.length), key]]
        : []

      return [[hexKey, key], ...bare]
    })
  )
)

function quickReaction(key) {
  return QUICK_REACTIONS.find((reaction) => reaction.key === key)
}

/**
 * The key the API takes for an emoji: a quick pick's slug, or the code points in lowercase hex joined
 * by `-`. The same derivation as App\Service\Message\ReactionEmoji and the Flutter app, byte for byte.
 *
 * @param {string} character
 * @returns {string}
 */
export function reactionKeyFor(character) {
  const hexKey = hexKeyOf(character)

  return SLUG_BY_HEX_KEY[hexKey] ?? hexKey
}

/**
 * The emoji a key names, or null for a key that names nothing. Only for drawing a chip before the
 * server's copy arrives: the server alone says whether a key is a valid emoji.
 *
 * @param {string} key
 * @returns {string|null}
 */
export function reactionCharacterFor(key) {
  const quick = quickReaction(key)
  if (quick) {
    return quick.emoji
  }
  if (!HEX_KEY.test(key)) {
    return null
  }
  try {
    return String.fromCodePoint(...key.split('-').map((hex) => Number.parseInt(hex, 16)))
  } catch {
    // Past U+10FFFF.
    return null
  }
}

/**
 * The name of a reaction, for the aria-label on a pill the API only sent a character for. An emoji
 * outside the quick picks has no translated name: the character itself is read out, since a screen
 * reader speaks an emoji's name in the user's language.
 */
export function chatReactionLabel(key) {
  const quick = quickReaction(key)
  if (quick) {
    return i18n.global.t(quick.labelKey)
  }

  return reactionCharacterFor(key) ?? i18n.global.t('band_space_chat.reaction.fallback')
}
