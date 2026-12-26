/**
 * What was typed in a dialog and not sent, given back when it reopens for the same thing. In memory only, and cleared
 * when a session expires: logging in or out reloads the page, so the next person on a shared computer never finds it.
 *
 * @param {(draft: object) => boolean} [isBlank]  a draft with nothing worth giving back
 */
function createUnsentDrafts(isBlank = () => false) {
  const drafts = new Map()

  return {
    /**
     * @param {unknown[]} key  who and what the dialog is opened for
     * @param {object} draft
     */
    keep(key, draft) {
      if (isBlank(draft)) drafts.delete(JSON.stringify(key))
      else drafts.set(JSON.stringify(key), draft)
    },
    /** @returns {object | null} */
    read(key) {
      return drafts.get(JSON.stringify(key)) ?? null
    },
    forget(key) {
      drafts.delete(JSON.stringify(key))
    },
    clear() {
      drafts.clear()
    }
  }
}

/** `{ recipient, content }`, by member and announce, or from the inbox. */
export const unsentMessages = createUnsentDrafts(({ content }) => !content.trim())

/** `{ forumSlug, title, html }`, by the forum the dialog is opened from. */
export const unsentTopics = createUnsentDrafts(
  ({ title, html }) => !title.trim() && !contentOf(html)
)

/** The announce form's fields and step, by what it starts from. */
export const unsentAnnounces = createUnsentDrafts()

export function clearUnsentDrafts() {
  for (const drafts of [unsentMessages, unsentTopics, unsentAnnounces]) drafts.clear()
}

// The text, with the images and videos: an emptied editor still gives its paragraph tags.
function contentOf(html) {
  return html.replace(/<(?!img|iframe)[^>]*>/g, '').trim()
}
