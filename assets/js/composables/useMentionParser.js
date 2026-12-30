import { EVERYONE_MENTION_ID } from '../constants/chatMention.js'
import { findMentioned } from '../utils/mentionEditor.js'
import { foldForSearch } from '../utils/searchText.js'

const MENTION_REGEX = /@\[([0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}|tous)\]/gi

/** « Jean-Pierre Martin » read from each of its words: whole, « Pierre Martin », « Martin ». */
function fromEachWord(name) {
  return name.split(/(?<=[\s-])/).map((_, index, words) => words.slice(index).join(''))
}

export function useMentionParser() {
  /**
   * The stored content as text and mentions, for anything that has to show it: the read only view
   * renders the username, the editor builds a chip from the pair (#1006).
   *
   * Carries the `userId` as well as the name because those are two different things. The name is what
   * a reader sees and it can be missing; the id is the content, and it survives an edit whether or not
   * the roster could name it.
   *
   * The chat's `@[tous]` sentinel reads back as a mention only on a surface that offers it, which
   * means one whose roster carries it (#966). The chat's edit box does, so an existing `@tous` comes
   * back as the chip it was picked from instead of as its raw token; a task comment does not, so a
   * literal `@[tous]` typed there stays the text somebody wrote rather than becoming a mention the
   * server never agreed to.
   */
  function parseToParts(rawContent, members) {
    if (!rawContent) return []

    const parts = []
    let lastIndex = 0
    let match

    MENTION_REGEX.lastIndex = 0
    // biome-ignore lint/suspicious/noAssignInExpressions: canonical regex iteration pattern
    while ((match = MENTION_REGEX.exec(rawContent)) !== null) {
      const member = findMentioned(members, match[1])

      // An unnamed uuid is still a mention, because a member who has left is exactly that. An
      // unnamed sentinel is not one at all: it only means "everybody" where the caller says so, and
      // leaving it in the surrounding text is what keeps it out of the surfaces that do not.
      if (match[1].toLowerCase() === EVERYONE_MENTION_ID && !member) {
        continue
      }

      if (match.index > lastIndex) {
        parts.push({ type: 'text', value: rawContent.slice(lastIndex, match.index) })
      }
      parts.push({
        type: 'mention',
        userId: match[1],
        username: member ? member.username : 'inconnu'
      })
      lastIndex = match.index + match[0].length
    }

    if (lastIndex < rawContent.length) {
      parts.push({ type: 'text', value: rawContent.slice(lastIndex) })
    }

    return parts
  }

  /**
   * The mention being typed just before the cursor, or null when there is not one.
   *
   * Shared by both composers rather than copied into each, because it is one rule about one gesture:
   * a rule that lives in two places is a rule that gets fixed in one of them.
   *
   * An `@` only opens a mention at the start of the text or after whitespace. Without that, every
   * email address anybody typed would open the roster, which matters now that a bare `@` is enough to
   * open it at all. The two closing rules are the pre-existing ones: a space ends the mention, and a
   * `[` means the caret is sitting inside an `@[uuid]` that has already been inserted.
   *
   * @param {string} textBeforeCursor
   * @returns {string|null} the query typed after the `@`, possibly empty
   */
  function findMentionQuery(textBeforeCursor) {
    const atIndex = textBeforeCursor.lastIndexOf('@')
    if (atIndex === -1) {
      return null
    }

    const isAtWordStart = atIndex === 0 || /\s/.test(textBeforeCursor[atIndex - 1])
    const trigger = textBeforeCursor.slice(atIndex)
    if (!isAtWordStart || trigger.includes(' ') || trigger.includes('[')) {
      return null
    }

    return trigger.slice(1)
  }

  /**
   * A plain filter: an empty query matches everybody, so a bare `@` opens the whole roster the way
   * every other chat does. Whether that is wanted is the caller's business, not this function's, and
   * returning nothing for an empty query used to hide `@tous` behind guessing that you had to type
   * `@t` to find it.
   *
   * By the start of the username or of any word of the name shown, and on from there: « jean-p » finds
   * Jean-Pierre. Never the reader: nobody mentions themselves.
   */
  function getSuggestions(query, members, readerId) {
    const others = members.filter((member) => member.user_id !== readerId)
    const needle = foldForSearch(query)
    if (!needle) return others

    return others.filter((member) =>
      [member.username, ...fromEachWord(member.display_name ?? '')].some((name) =>
        foldForSearch(name).startsWith(needle)
      )
    )
  }

  return { parseToParts, findMentionQuery, getSuggestions }
}
