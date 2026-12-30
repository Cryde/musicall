/**
 * Whether the recipient of a new message is somebody: the field also holds what is being typed, and that was
 * sent to a user called « undefined » (#1674).
 *
 * @param {object|string|null} recipient what the field holds
 */
export function isPickedRecipient(recipient) {
  return Boolean(recipient?.id)
}
