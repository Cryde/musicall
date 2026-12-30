/** The row of a conversation in the inbox, for the page to give it the focus once the conversation is closed. */
export function conversationRowId(threadId) {
  return `conversation-row-${threadId}`
}
