import { recordingExtension } from './chatVoiceNote.js'

/**
 * A chat voice note waiting to be sent: one that could not be (#1057), was cut short, or that its author
 * wants to hear first (#1681). The recorder is gone by then, but the Blob it handed back is not, and that
 * is all a send needs: the same file, in the same multipart POST.
 */

/**
 * @typedef {Object} VoiceNoteDraft
 * @property {File} file what every send uploads, the first and those after it
 * @property {number} durationSeconds
 * @property {boolean} hasFailed whether it was sent once already, for nothing
 * @property {string} playbackUrl an object URL for listening before sending, revoked with the draft
 */

/** A recording nobody sent yet: cut short (#1665), or stopped to be heard first. */
export function unsentVoiceNote(recording, durationSeconds) {
  return { file: fileOf(recording), durationSeconds, hasFailed: false }
}

function fileOf(recording) {
  return new File([recording], `note-vocale.${recordingExtension(recording.type)}`, {
    type: recording.type
  })
}

/** The real object URL functions, wrapped so the module can take them injected. */
export function browserObjectUrls() {
  return {
    create: (blob) => URL.createObjectURL(blob),
    revoke: (url) => URL.revokeObjectURL(url)
  }
}

/**
 * Sends voice notes for one composer, and keeps the one that waits until it is sent or discarded.
 *
 * Pure, with the sending and the object URLs injected, so it tests under `node --test`.
 *
 * @param {object} options
 * @param {(voiceNote: File, durationSeconds: number) => Promise<boolean>} options.deliver whether the
 *   note went out
 * @param {(draft: VoiceNoteDraft|null) => void} options.onDraftChange
 * @param {{create: (blob: Blob) => string, revoke: (url: string) => void}} [options.urls] injected
 *   for tests
 */
export function createVoiceNoteSender({ deliver, onDraftChange, urls = browserObjectUrls() }) {
  let draft = null
  let isDisposed = false
  let isSendingDraft = false

  function replaceDraft(next) {
    if (draft) {
      urls.revoke(draft.playbackUrl)
    }
    draft = next
    onDraftChange(draft)
  }

  /**
   * A new recording, sent by the member or by the five minute limit. Refused while a draft waits: a
   * voice note goes alone, and the one waiting must never be overwritten by the next take.
   *
   * @param {Blob} recording
   * @param {number} durationSeconds
   * @returns {Promise<boolean>} whether it went out
   */
  async function send(recording, durationSeconds) {
    if (draft) {
      return false
    }

    const file = fileOf(recording)
    const wasSent = await deliver(file, durationSeconds)
    // A composer unmounted meanwhile has nobody left to resend, nor to revoke the URL.
    if (!wasSent && !isDisposed) {
      restore({ file, durationSeconds, hasFailed: true })
    }

    return wasSent
  }

  /**
   * Refused while it is already on its way, so a second click never uploads the note twice.
   *
   * @returns {Promise<boolean>} whether it went out; a failure keeps the same file and URL
   */
  async function sendDraft() {
    if (!draft || isSendingDraft) {
      return false
    }

    isSendingDraft = true
    try {
      const wasSent = await deliver(draft.file, draft.durationSeconds)
      if (wasSent) {
        replaceDraft(null)
      } else if (!isDisposed) {
        draft = { ...draft, hasFailed: true }
        onDraftChange(draft)
      }

      return wasSent
    } finally {
      isSendingDraft = false
    }
  }

  /** Holds a note, or puts back the one a composer kept when it left, with a playback URL of its own. */
  function restore({ file, durationSeconds, hasFailed }) {
    replaceDraft({ file, durationSeconds, hasFailed, playbackUrl: urls.create(file) })
  }

  /** Ignored while it is on its way: the upload may still succeed, or fail and need the draft. */
  function discard() {
    if (!isSendingDraft) {
      replaceDraft(null)
    }
  }

  /** For the composer's unmount: the draft goes even on its way, and a send in flight keeps nothing. */
  function dispose() {
    isDisposed = true
    replaceDraft(null)
  }

  return { send, sendDraft, restore, discard, dispose }
}
