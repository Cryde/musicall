import { nextTick } from 'vue'

/** Gives the focus to `id` when what held it left the page: a keyboard user would restart from the top. */
export async function focusWhenLost(id) {
  await nextTick()
  if (document.activeElement === document.body) {
    document.getElementById(id)?.focus({ preventScroll: true })
  }
}
