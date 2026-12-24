/**
 * Wraps bare URLs in anchors, for message bodies rendered with `v-html`.
 *
 * The input is always a body the API sent, never raw user input: the server escapes what was typed
 * (TextToHtml), so a URL cannot break out of the `href` this builds, and only `http` and `https` match.
 *
 * A URL stops at a tag, and at a typed `<`, `>` or `"`: no URL holds those three, but people write a
 * link between them.
 */
const URL_PATTERN = /(https?:\/\/(?:(?!&(?:lt|gt|quot);)[^\s<])+)/g

export function autoLink(text) {
  if (!text) {
    return ''
  }

  return text.replace(URL_PATTERN, '<a href="$1" target="_blank" rel="noopener">$1</a>')
}

/**
 * The URLs of a message body, as `autoLink` sees them, for anything that needs to look at one.
 *
 * Sharing the pattern is the point: a second idea of where a URL ends would mean the anchor and
 * whatever reads this disagreeing about which link a message carries.
 */
export function extractUrls(text) {
  // Typed rather than falsy: this runs on every message render, and a payload that is not a string
  // must come back empty rather than throw and blank the whole list.
  if (typeof text !== 'string') {
    return []
  }

  return text.match(URL_PATTERN) ?? []
}
