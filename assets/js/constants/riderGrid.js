/**
 * The look of the rider's grids, the patch list and the backline (#1467), so the two read as one
 * kind of table.
 */

// A cell reads as text until hovered or focused, the way a spreadsheet does.
export const CELL_INPUT =
  'w-full min-w-0 bg-transparent rounded px-2 py-1.5 border border-transparent hover:border-surface-300 dark:hover:border-surface-600 focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-500/30'

// Italic and lighter than a value, so an example is never read as one, yet still at a readable
// contrast: surface-500 on white, surface-400 on the dark background.
export const PLACEHOLDER_STYLE =
  'placeholder:italic placeholder:text-surface-500 dark:placeholder:text-surface-400'

// Shown on hover or focus within the row, and always where there is no hover to reveal them.
export const ROW_TOOL_VISIBILITY =
  'opacity-0 group-hover:opacity-100 group-focus-within:opacity-100 [@media(hover:none)]:opacity-100'
