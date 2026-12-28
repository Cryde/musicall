/** Polls as the API sends them (#1644), for the tests of the card, the vote and the store. */

export const MAX = { id: 'u-max', display_name: 'Max', profile_picture_url: null }
export const LEA = { id: 'u-lea', display_name: 'Léa', profile_picture_url: null }
export const NINA = { id: 'u-nina', display_name: 'Nina', profile_picture_url: null }

/** Max is the viewer. */
export const VIEWER_ID = MAX.id

export function pollOption(id, voters = [], overrides = {}) {
  return {
    id,
    label: id,
    added_by: null,
    is_my_vote: voters.includes(MAX),
    vote_count: voters.length,
    voters,
    ...overrides
  }
}

/** `answered` follows from the votes, the band being Max, Léa and Nina. */
export function pollWith(options, overrides = {}) {
  const voters = new Set(options.flatMap((option) => option.voters ?? []))

  return {
    kind: 'question',
    question: 'Quelle chanson ?',
    allows_multiple: true,
    allows_member_options: false,
    hides_results: false,
    are_results_hidden: false,
    options,
    answered: [MAX, LEA, NINA].filter((member) => voters.has(member)),
    not_answered: [MAX, LEA, NINA].filter((member) => !voters.has(member)),
    closed_datetime: null,
    can_close: true,
    ...overrides
  }
}

/** An answer of a date poll (#1646): friday 8 January 2027 from 19:00 to 23:00 in Paris, unless told otherwise. */
export function slotOption(id, voters = [], slot = {}, overrides = {}) {
  return pollOption(id, voters, {
    is_none: false,
    slot: {
      start_datetime: '2027-01-08T18:00:00+00:00',
      end_datetime: '2027-01-08T22:00:00+00:00',
      is_all_day: false,
      is_past: false,
      is_kept: false,
      absent: [],
      ...slot
    },
    ...overrides
  })
}

/** « Aucune ne me va », in the words the server wrote. */
export function noneOption(voters = [], overrides = {}) {
  return pollOption('none', voters, { is_none: true, slot: null, ...overrides })
}

/** A date poll, whose answers always end with « Aucune ne me va ». */
export function datePollWith(options, overrides = {}) {
  return pollWith([...options, noneOption()], {
    kind: 'dates',
    question: 'Enregistrement : Nuit blanche',
    ...overrides
  })
}

/** The same poll once closed (#1645). */
export function closedPollWith(options, overrides = {}) {
  return pollWith(options, {
    closed_datetime: '2026-12-27T12:00:00+00:00',
    can_close: false,
    ...overrides
  })
}

/** One line of the open polls bar (#1647), nobody having answered yet. */
export function openPollOf(messageId, overrides = {}) {
  return {
    '@id': `/api/chat_open_polls/${messageId}`,
    message_id: messageId,
    question: 'Quelle chanson ?',
    kind: 'question',
    author_display_name: LEA.display_name,
    answered_count: 0,
    member_count: 3,
    has_answered: false,
    ...overrides
  }
}
