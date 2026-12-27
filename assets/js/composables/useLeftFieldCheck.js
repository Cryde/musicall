import { useEventListener } from '@vueuse/core'
import { browserTimers } from '../utils/browserTimers.js'
import { createChecksAfterPress } from '../utils/checksAfterPress.js'

/**
 * Checks a field of a form as the reader leaves it, without costing them the click that left it (#1622).
 *
 * @param {object} form
 * @param {Record<string, string>} form.values what each field holds
 * @param {Record<string, string>} form.errors what is wrong with each field, or an empty string
 * @param {(field: string) => void} form.validateField
 * @returns {(field: string) => void} for the `blur` of each field
 */
export function useLeftFieldCheck({ values, errors, validateField }) {
  const checksAfterPress = createChecksAfterPress({ timers: browserTimers() })
  useEventListener(window, 'mousedown', checksAfterPress.press, { capture: true })
  useEventListener(window, 'mouseup', checksAfterPress.release, { capture: true })

  /** Leaving a field empty is not a mistake yet, and an error already shown stays until they correct it. */
  return function checkLeftField(field) {
    checksAfterPress.run(() => {
      if (values[field].trim() && !errors[field]) {
        validateField(field)
      }
    })
  }
}
