/**
 * Whether a message is its cards and nothing else (#971), « Envoyer dans la discussion » being the
 * usual one: it has no bubble, which would only be an empty frame above them (#1555).
 */
export function isCardOnlyMessage(message) {
  const hasCards = (message.attachments?.length ?? 0) > 0

  return hasCards && !message.content && !message.image && !message.voice_note && !message.reply_to
}
