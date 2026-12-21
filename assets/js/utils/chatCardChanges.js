/**
 * Whether a message carries a card of this kind: `agenda` or `task`, the key its details sit under and
 * the module whose change has to re-read it.
 */
export function holdsCard(message, kind) {
  return (message.attachments ?? []).some((attachment) => attachment[kind])
}

/**
 * The messages with `changeCard` applied to every attachment. A message whose attachments all come
 * back unchanged keeps its identity, so the list does not redraw it.
 */
export function withCardsChanged(messages, changeCard) {
  return messages.map((message) => {
    if (!message.attachments?.length) return message
    const attachments = message.attachments.map(changeCard)
    return attachments.some((attachment, index) => attachment !== message.attachments[index])
      ? { ...message, attachments }
      : message
  })
}

/**
 * Changes made from a card in the chat (an agenda answer #1547, a task status #1550), put back on any
 * read that left before they landed: `mark()` before the read, `apply(messages, mark)` on what it
 * brought. Without it a refetch already in flight paints the old state back until the next signal.
 */
export function createCardChangeLedger() {
  let clock = 0
  let changes = []

  return {
    mark() {
      return clock
    },
    /** `change` maps the messages to their changed copy; a later change under the same key replaces it. */
    record(key, change) {
      clock += 1
      changes = [...changes.filter((recorded) => recorded.key !== key), { key, change, at: clock }]
    },
    apply(messages, mark) {
      return changes
        .filter((recorded) => recorded.at > mark)
        .reduce((current, recorded) => recorded.change(current), messages)
    },
    // The clock keeps running, so a read marked before the clear cannot claim a later change.
    clear() {
      changes = []
    }
  }
}
