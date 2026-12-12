import { useEventListener } from '@vueuse/core'
import { onBeforeUnmount, readonly, ref, watch } from 'vue'
import { createEditHistory, historyShortcut } from '../utils/editHistory.js'

/** How long the hand rests before typing, or nudging, becomes a step: one step a word, not a key. */
const COMMIT_PAUSE_MS = 600

/**
 * Undo and redo for an editor whose state is one snapshot (#1483): a step once an edit rests, or at
 * once through `record` and `commit`, and Ctrl+Z, Ctrl+Shift+Z and Ctrl+Y.
 *
 * @param {object}   options
 * @param {function} options.snapshot    () => string, the state a step brings back
 * @param {function} options.restore     (snapshot) => void
 * @param {function} options.isEditable  () => boolean, whether the shortcuts act
 * @param {function} options.isGesturing () => boolean, a drag running, whose end is the step
 */
export function useEditHistory({ snapshot, restore, isEditable, isGesturing }) {
  const history = createEditHistory()
  const step = ref(null)
  const canUndo = ref(false)
  const canRedo = ref(false)
  // A ref, so a toast's « Annuler » hides while an edit waits on the pause.
  const pauseTimer = ref(null)

  function refresh() {
    step.value = history.step()
    canUndo.value = history.canUndo()
    canRedo.value = history.canRedo()
  }

  function cancelPause() {
    clearTimeout(pauseTimer.value)
    pauseTimer.value = null
  }

  /** Forgets every step, after the state was replaced from the server. */
  function reset() {
    cancelPause()
    history.reset(snapshot())
    refresh()
  }

  function commit() {
    cancelPause()
    history.commit(snapshot())
    refresh()
  }

  /** What was typed just before is a step of its own, so the next undo takes back that and no more. */
  function commitPending() {
    if (pauseTimer.value !== null) commit()
  }

  /** One step for `edit`, apart from what came before it. */
  function record(edit) {
    commitPending()
    edit()
    commit()
  }

  function move(target) {
    if (target === null) return
    restore(target)
    refresh()
  }

  function undo() {
    commitPending()
    move(history.undo())
  }

  // An edit still waiting cuts what was undone, so there is then nothing to redo.
  function redo() {
    commitPending()
    move(history.redo())
  }

  /**
   * An undo of the step the history stands on now, for a toast: it acts only while nothing came
   * after, an edit still waiting on the pause included.
   */
  function undoOffer() {
    const id = step.value

    return {
      isAvailable: () => step.value === id && pauseTimer.value === null,
      run() {
        commitPending()
        if (step.value === id) undo()
      }
    }
  }

  // A step just recorded or restored lands here too, and has nothing left to wait for.
  watch(snapshot, (current) => {
    cancelPause()
    if (history.isCurrent(current)) return

    pauseTimer.value = setTimeout(() => {
      pauseTimer.value = null
      if (!isGesturing()) commit()
    }, COMMIT_PAUSE_MS)
  })

  useEventListener(document, 'keydown', (event) => {
    if (event.defaultPrevented || !isEditable()) return
    const action = historyShortcut(event)
    if (!action) return

    event.preventDefault()
    if (action === 'undo') undo()
    else redo()
  })

  onBeforeUnmount(() => {
    cancelPause()
    // An « Annuler » still on screen would act on an editor that is gone.
    step.value = null
  })

  reset()

  return {
    canUndo: readonly(canUndo),
    canRedo: readonly(canRedo),
    reset,
    commit,
    record,
    undo,
    redo,
    undoOffer
  }
}
