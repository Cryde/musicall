/**
 * The rows of a block of messages: one per message, except that deleted messages in a row share one, which
 * says how many they are. One about an ad or a request keeps its row, as that line is shown above it.
 *
 * @param {ReadonlyArray<{id: string, is_deleted?: boolean, contact_origin?: object|null}>} messages of a block
 * @returns {Array<{message: object, ids: string[]}>} the first message of each row, and all it stands for
 */
export function messageRows(messages) {
  const rows = []

  for (const message of messages) {
    const last = rows.at(-1)
    if (last?.message.is_deleted && message.is_deleted && !message.contact_origin) {
      last.ids.push(message.id)
      continue
    }
    rows.push({ message, ids: [message.id] })
  }

  return rows
}
