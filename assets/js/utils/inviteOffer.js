/** A roster of one admin. That one is the reader: a space's roster is only given to its members. */
export function isLoneAdmin(members) {
  return members?.length === 1 && members[0].role === 'admin'
}

/**
 * Whether a space offers to invite outside its settings (#1564). Anything still loading, or whose load
 * failed, is passed as null and offers nothing. Nor does a space pending deletion, where the server
 * refuses an invitation.
 *
 * @param {object} state
 * @param {{ deletion_scheduled_datetime: string | null } | null} state.space
 * @param {{ role: string }[] | null} state.members
 * @param {object[] | null} state.invitations the pending ones
 * @returns {boolean}
 */
export function offersInvite({ space, members, invitations }) {
  if (!space || !invitations) return false
  return !space.deletion_scheduled_datetime && isLoneAdmin(members)
}
