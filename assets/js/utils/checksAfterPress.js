const PRIMARY_BUTTON = 0

/**
 * Holds back the checks a blur asks for while the mouse button, or the tap, that took the focus away is
 * still down. An error line showing up between the press and its release moves what was pressed, and the
 * browser then drops the click (#1622).
 *
 * @param {{ timers: { set: (callback: () => void, delayMs: number) => unknown } }} options
 */
export function createChecksAfterPress({ timers }) {
  let isPressed = false
  // One at most: a press takes the focus away from a single field.
  let waitingCheck = null

  function runWaiting() {
    isPressed = false
    const check = waitingCheck
    waitingCheck = null
    check?.()
  }

  return {
    /** On `mousedown`, which a tap sends too, before the blur it causes. */
    press(event) {
      // Only the primary button makes a click, and the menu another one opens can swallow its release.
      if (event.button === PRIMARY_BUTTON) isPressed = true
    },
    /** On `mouseup`. The click follows in the same task, so the checks wait for the next one. */
    release() {
      timers.set(runWaiting, 0)
    },
    /** Runs at once when no press is going on, as when the Tab key leaves the field. */
    run(check) {
      if (isPressed) waitingCheck = check
      else check()
    }
  }
}
