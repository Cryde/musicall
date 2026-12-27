import { POLL_MIN_OPTIONS } from './chatPoll.js'

/** What « Nouveau sondage » opens on. Several answers each by default: a band rarely has one favourite. */
export function emptyPollDraft() {
  return {
    question: '',
    options: Array(POLL_MIN_OPTIONS).fill(''),
    settings: { allows_multiple: true, allows_member_options: false, hides_results: false }
  }
}

/**
 * The draft as the API takes it, the rows left blank dropped, or null while it asks nothing yet. Two
 * answers alike are left to the server, which has the only definition of « alike ».
 *
 * @returns {{question: string, poll: object}|null}
 */
export function pollFromDraft(draft) {
  const question = draft.question.trim()
  const options = draft.options.map((option) => option.trim()).filter(Boolean)
  if (!question || options.length < POLL_MIN_OPTIONS) return null

  return { question, poll: { kind: 'question', options, ...draft.settings } }
}
