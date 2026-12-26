import { nextTick } from 'vue'

/**
 * Gives the focus to `target` when what held it left the page: a keyboard user would restart from the top.
 *
 * @param {string | HTMLElement | null} target  an element, or its id
 */
export async function focusWhenLost(target) {
  await nextTick()
  if (document.activeElement !== document.body) return
  const element = typeof target === 'string' ? document.getElementById(target) : target
  element?.focus({ preventScroll: true })
}
