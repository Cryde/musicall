import { channelCount } from './patchGrid.js'
import { rowMatcher } from './stagePlotRowSections.js'

/**
 * The stage plot and its dock pointing at each other (#1485): what a place added, the tab that shows
 * an element's rows, and how far the dock scrolls to show one.
 */

/**
 * What a place added, as the toast says it: the rows linked to the elements, which a place gives
 * new ids. Input channels, a stereo row taking two, then monitor rows and lines of backline; a list
 * that took nothing is left out.
 *
 * @param {Object<string, object[]>} rowsByList
 * @param {string[]} elementIds
 * @returns {Array<{ list: string, count: number }>}
 */
export function placedCounts(rowsByList, elementIds) {
  const matches = rowMatcher(elementIds)
  const linked = (list) => (rowsByList[list] ?? []).filter(matches)

  return [
    { list: 'inputs', count: channelCount(linked('inputs')) },
    { list: 'outputs', count: linked('outputs').length },
    { list: 'backline', count: linked('backline').length }
  ].filter(({ count }) => count > 0)
}

/**
 * The list the dock shows once elements are selected: the open one when it holds a row of one of
 * them, else the first in `lists` that does, else the open one still.
 *
 * @param {Object<string, object[]>} rowsByList
 * @param {string[]} elementIds
 * @param {string} openList
 * @param {string[]} lists in the order of the tabs
 */
export function dockListFor(rowsByList, elementIds, openList, lists) {
  const matches = rowMatcher(elementIds)
  const holds = (list) => (rowsByList[list] ?? []).some(matches)
  if (holds(openList)) return openList

  return lists.find(holds) ?? openList
}

/**
 * The scroll position that shows `item` inside `view`, both read from getBoundingClientRect(),
 * moving as little as it can: unchanged when it shows already.
 *
 * @param {{ top: number, bottom: number }} item
 * @param {{ top: number, bottom: number }} view
 * @param {number} scrollTop the view's own
 */
export function scrollTopToShow(item, view, scrollTop) {
  if (item.top < view.top) return scrollTop - (view.top - item.top)
  if (item.bottom > view.bottom) return scrollTop + (item.bottom - view.bottom)

  return scrollTop
}
