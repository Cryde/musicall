/** How many steps « Annuler » goes back. */
export const HISTORY_LIMIT = 100

/**
 * Undo and redo over whole snapshots of an editor's state (#1483).
 *
 * Each step carries an id never given twice, so a toast's « Annuler » can tell whether the history
 * still stands on its step: an index would match again once an undo and a new edit filled its place.
 */
export function createEditHistory() {
  let steps = []
  let index = -1
  let nextId = 0

  const stepOf = (snapshot) => ({ id: nextId++, snapshot })
  /** Whether `snapshot` is the step the history stands on, so it holds no edit to record. */
  const isCurrent = (snapshot) => steps[index]?.snapshot === snapshot

  return {
    /** Forgets every step: `snapshot` is where the history starts again. */
    reset(snapshot) {
      steps = [stepOf(snapshot)]
      index = 0
    },

    /** Records `snapshot` as a new step, dropping whatever was undone. */
    commit(snapshot) {
      if (isCurrent(snapshot)) return

      steps = [...steps.slice(0, index + 1), stepOf(snapshot)].slice(-(HISTORY_LIMIT + 1))
      index = steps.length - 1
    },

    /** The snapshot to restore, or null when there is nothing before. */
    undo() {
      if (index <= 0) return null
      index--

      return steps[index].snapshot
    },

    /** The snapshot to restore, or null when nothing was undone. */
    redo() {
      if (index >= steps.length - 1) return null
      index++

      return steps[index].snapshot
    },

    isCurrent,
    canUndo: () => index > 0,
    canRedo: () => index < steps.length - 1,
    /** The id of the step the history stands on, or null before the first reset. */
    step: () => steps[index]?.id ?? null
  }
}

/** A field that keeps its own keys: Ctrl+Z undoes its typing, Échap belongs to it. */
export const TEXT_FIELD =
  'textarea, select, [contenteditable]:not([contenteditable="false"]), ' +
  'input:not([type="checkbox"]):not([type="radio"]):not([type="range"]):not([type="button"])'

/** A field whose own undo comes first, and a dialog open over the editor, which is not the editor. */
const NOT_THE_EDITOR = `${TEXT_FIELD}, [aria-modal="true"]`

/**
 * « undo » for Ctrl+Z, « redo » for Ctrl+Shift+Z and Ctrl+Y, Cmd for Ctrl on macOS, null for any other
 * key or for a key pressed in a text field or a dialog.
 *
 * @param {{ key: string, ctrlKey: boolean, metaKey: boolean, shiftKey: boolean, altKey: boolean, target: unknown }} event
 * @returns {'undo'|'redo'|null}
 */
export function historyShortcut({ key, ctrlKey, metaKey, shiftKey, altKey, target }) {
  if (!(ctrlKey || metaKey) || altKey) return null
  if (target?.closest?.(NOT_THE_EDITOR)) return null

  const letter = key?.toLowerCase()
  if (letter === 'z') return shiftKey ? 'redo' : 'undo'
  if (letter === 'y' && !shiftKey) return 'redo'

  return null
}
