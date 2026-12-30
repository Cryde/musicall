/**
 * Moving through a conversation with the keyboard (#1665): the arrows go from message to message, and Tab
 * stops on one message only, so the text box is a few presses away however long the conversation is.
 */

const INDEX_AFTER_KEY = {
  ArrowUp: (index) => Math.max(index - 1, 0),
  ArrowDown: (index, count) => Math.min(index + 1, count - 1),
  Home: () => 0,
  End: (_index, count) => count - 1
}

/** @returns {number|null} null for a key that does not move through the messages */
export function messageIndexAfterKey(key, index, count) {
  return INDEX_AFTER_KEY[key]?.(index, count) ?? null
}

/**
 * The next stop in the order of the page. The one that has the focus may not be among them: the answers of
 * a poll share one stop, and the arrows leave the focus on another.
 *
 * @param {ReadonlyArray<Element>} stops in the order of the page
 * @param {Element} focused
 * @param {boolean} isBackwards
 * @returns {Element|undefined}
 */
export function stopAfterTab(stops, focused, isBackwards) {
  const side = isBackwards ? Node.DOCUMENT_POSITION_PRECEDING : Node.DOCUMENT_POSITION_FOLLOWING
  const isAhead = (stop) => (focused.compareDocumentPosition(stop) & side) !== 0

  return isBackwards ? stops.findLast(isAhead) : stops.find(isAhead)
}
