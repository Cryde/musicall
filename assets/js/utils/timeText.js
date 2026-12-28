/** « 19:30 » as typed in a time field, or null while it is no time of the day. */
export function parseTimeText(text) {
  const match = /^(\d{1,2}):(\d{2})$/.exec(text ?? '')
  if (!match) return null
  const hours = Number(match[1])
  const minutes = Number(match[2])

  return hours > 23 || minutes > 59 ? null : { hours, minutes }
}
