import { unsentChatDrafts, unsentMessages, unsentReplies } from './unsentDrafts.js'

/**
 * The messages typed and not sent, carried over the reload of a stale tab (#1678). The one time they leave the
 * memory, for the moment the page takes to start again. Text and references only: a photo or a voice note is a
 * file, which the browser's storage cannot hold.
 */

const STORAGE_KEY = 'musicall:drafts-over-reload'
/** A reload takes seconds. A tab closed instead, and reopened by somebody else, gives nothing back. */
export const CARRIED_LIFETIME_MS = 60_000

// A composer keeps what it holds as it leaves the screen, which a reload gives it no time for.
const composers = new Set()

/** @returns {() => void} to call once the composer has left */
export function onReload(keepDraft) {
  composers.add(keepDraft)

  return () => composers.delete(keepDraft)
}

export function carryDrafts(storage, now = Date.now()) {
  for (const keepDraft of composers) keepDraft()
  const kept = {
    chat: unsentChatDrafts.entries().map(([key, draft]) => [key, withoutFiles(draft)]),
    replies: unsentReplies.entries(),
    messages: unsentMessages.entries()
  }
  if (Object.values(kept).every((entries) => entries.length === 0)) return
  try {
    storage.setItem(STORAGE_KEY, JSON.stringify({ savedAt: now, ...kept }))
  } catch {
    // Storage full or blocked: the reload matters more than what was typed.
  }
}

/** Once, as the page starts. */
export function takeCarriedDrafts(storage, now = Date.now()) {
  try {
    const carried = JSON.parse(storage.getItem(STORAGE_KEY))
    storage.removeItem(STORAGE_KEY)
    if (!carried || now - carried.savedAt > CARRIED_LIFETIME_MS) return
    unsentChatDrafts.restore(carried.chat)
    unsentReplies.restore(carried.replies)
    unsentMessages.restore(carried.messages)
  } catch {
    // Storage blocked, or not ours to read: nothing to give back.
  }
}

function withoutFiles(draft) {
  return { ...draft, image: null, voiceNote: null }
}
