import { TEXT_FIELD } from './editHistory.js'

/** Vue marks the app's root. PrimeVue puts its overlays (a row menu, a dialog) on the body, outside it. */
const APP_ROOT = '[data-v-app]'

function isInOverlay(target) {
  if (typeof target?.closest !== 'function' || target.tagName === 'BODY') return false

  return target.closest(APP_ROOT) === null
}

/**
 * What Échap does in the stage plot editor (#1487), the smallest thing open first: « to_group » from a
 * member selected alone back to its whole group (#1536), « deselect », then « leave_full_screen ».
 * Null when the key is not the editor's: an overlay took it (an open menu or Select closing), or it
 * was pressed in a text field, where Échap belongs to the field.
 *
 * @param {{ key: string, defaultPrevented: boolean, target: unknown }} event
 * @param {{ hasSelection: boolean, isMemberAlone?: boolean, isFullScreen: boolean }} editor
 * @returns {'to_group'|'deselect'|'leave_full_screen'|null}
 */
export function escapeStep(
  { key, defaultPrevented, target },
  { hasSelection, isMemberAlone = false, isFullScreen }
) {
  if (key !== 'Escape' || defaultPrevented || isInOverlay(target)) return null
  if (target?.closest?.(TEXT_FIELD)) return null
  if (isMemberAlone) return 'to_group'
  if (hasSelection) return 'deselect'
  if (isFullScreen) return 'leave_full_screen'

  return null
}
