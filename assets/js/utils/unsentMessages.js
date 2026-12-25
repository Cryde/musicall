/**
 * What was typed in the message box and not sent, given back when it reopens for the same member about the same
 * announce, or from the inbox. In memory only, and cleared when a session expires: logging in or out reloads the
 * page, so the next person on a shared computer never finds it.
 */
export function createUnsentMessages() {
  const messages = new Map()

  return {
    /**
     * @param {unknown[]} key  who and what the box is opened for
     * @param {{ recipient: unknown, content: string }} message
     */
    keep(key, message) {
      if (message.content.trim()) messages.set(JSON.stringify(key), message)
      else messages.delete(JSON.stringify(key))
    },
    /** @returns {{ recipient: unknown, content: string } | null} */
    read(key) {
      return messages.get(JSON.stringify(key)) ?? null
    },
    forget(key) {
      messages.delete(JSON.stringify(key))
    },
    clear() {
      messages.clear()
    }
  }
}

export const unsentMessages = createUnsentMessages()
