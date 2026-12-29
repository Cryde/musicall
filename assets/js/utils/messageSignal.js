/**
 * How long read signals are gathered before « Vu par » is refetched (#977). One message makes every
 * member watching refetch and then mark read, so their reads land spread over one or two round trips,
 * well under a second on a decent connection. A second and a half turns that burst into one page
 * load while the line still moves within two seconds of somebody reading.
 */
export const READ_RECEIPT_COALESCE_MS = 1500

/**
 * How long changed-message signals are gathered before the pane re-reads them (#1056). A few emoji
 * taps in a row, or two members reacting at once, become one refetch.
 */
export const MESSAGE_CHANGE_COALESCE_MS = 1000

/**
 * Is this signal about the conversation that is on screen?
 *
 * A null signal id is a reconnect, or a body we could not read: we know something was missed but not
 * what, so anything on screen is stale until proven otherwise. Naming a different conversation is the
 * only case where the one on screen is known not to have changed.
 *
 * Shared by the inbox, where the id is a thread, and the Band Space chat, where it is a band space
 * (#963): different keys, same rule, and getting the reconnect half of it wrong in one of them would
 * leave a pane silently stale after every deploy.
 */
export function isForTheOpenConversation(signalId, openId) {
  return Boolean(openId) && (!signalId || signalId === openId)
}

/**
 * Is this message already on screen?
 *
 * The sender's own signal can beat their own POST response back, because the server publishes inside
 * the send and answers afterwards, so the refetch it triggers can already have added the message.
 *
 * Matched on `@id`, which API Platform emits whatever the serialization groups say. A message without
 * one is treated as new: pushing a duplicate is recoverable on the next refetch, silently swallowing
 * somebody's message is not.
 */
export function isMessageAlreadyListed(messages, message) {
  const iri = message?.['@id']
  if (!iri) {
    return false
  }

  return messages.some((listed) => listed['@id'] === iri)
}
