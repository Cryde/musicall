import { apiErrorDetail } from '../api/utils/apiErrorDetail.js'

const HTTP_TOO_MANY_REQUESTS = 429

// A mail client copies an address as « Jean Dupont <jean@example.com> » or « "Dupont, Jean" <jean@example.com> ».
const QUOTED_NAME = /"[^"]*"(?=\s*<)/g
const NAMED_ADDRESS = /^[^<>@]*<([^<>\s]+@[^<>\s]+)>$/

/**
 * The invitees typed in one field, each once whatever its case, since the server ignores it too.
 *
 * @param {string} text
 * @returns {string[]}
 */
export function parseInvitees(text) {
  const invitees = text
    .replace(QUOTED_NAME, '')
    .split(/[,;]/)
    .flatMap((part) => inviteesIn(part.trim()))
    .filter(Boolean)

  const byLowerCase = new Map()
  for (const invitee of invitees) {
    const key = invitee.toLowerCase()
    if (!byLowerCase.has(key)) byLowerCase.set(key, invitee)
  }
  return [...byLowerCase.values()]
}

/**
 * A space separates only emails. Anything else stays whole, for the server to refuse with its reason: a piece
 * of a name could be somebody else's username, and an old username may hold a space.
 */
function inviteesIn(part) {
  const address = part.match(NAMED_ADDRESS)?.[1]
  if (address) return [address]

  const pieces = part.split(/\s+/).map((piece) => piece.replace(/^<|>$/g, ''))
  return pieces.every((piece) => piece.includes('@')) ? pieces : [part]
}

/**
 * Invites everyone typed, one request at a time since the endpoint takes one invitee. A refusal concerns
 * its invitee only, except the hourly limit: the next ones would be refused too, so they are not sent.
 *
 * `left` is the text to put back in the field: only the refused ones, so trying again never invites twice.
 *
 * @param {string} typed
 * @param {(invitee: string) => Promise<unknown>} send rejects with the normalized API error
 * @param {{ limitReachedReason: string, failedReason: string }} options what to say when the server's own message
 *   is not meant for a reader: a 429, then a 5xx or a network failure
 * @returns {Promise<{ sent: string[], refused: { invitee: string, reason: string }[], left: string }>}
 */
export async function sendInvitations(typed, send, { limitReachedReason, failedReason }) {
  const sent = []
  const refused = []
  let isLimitReached = false

  for (const invitee of parseInvitees(typed)) {
    if (isLimitReached) {
      refused.push({ invitee, reason: limitReachedReason })
      continue
    }
    try {
      await send(invitee)
      sent.push(invitee)
    } catch (error) {
      isLimitReached = error.status === HTTP_TOO_MANY_REQUESTS
      refused.push({
        invitee,
        reason: isLimitReached ? limitReachedReason : apiErrorDetail(error, failedReason)
      })
    }
  }

  return { sent, refused, left: refused.map(({ invitee }) => invitee).join(', ') }
}
