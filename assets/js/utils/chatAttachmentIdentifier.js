/**
 * The identifier a chat attachment goes on the wire with: `<type>-<uuid>`, and for one date of a
 * recurring agenda entry `agenda-<uuid>@<Y-m-d>` (#1547).
 */

const OCCURRENCE_MARK = '@'

/**
 * The identifier of a target, with the date of one occurrence for an agenda entry: the occurrence's
 * UTC day, the `occurrence_date` the agenda feed sends.
 */
export function attachmentIdentifier(type, targetId, occurrenceDate = null) {
  const target = `${type}-${targetId.toLowerCase()}`
  return occurrenceDate ? `${target}${OCCURRENCE_MARK}${occurrenceDate}` : target
}

/** The object an identifier points at, without its date: two dates of one entry are one target. */
export function attachmentTargetOf(identifier) {
  const mark = identifier.indexOf(OCCURRENCE_MARK)
  return mark === -1 ? identifier : identifier.slice(0, mark)
}

/** The date an identifier names, or null. */
export function occurrenceDateOfIdentifier(identifier) {
  const mark = identifier.indexOf(OCCURRENCE_MARK)
  return mark === -1 ? null : identifier.slice(mark + 1)
}
