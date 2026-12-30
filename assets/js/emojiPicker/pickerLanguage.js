/**
 * Hands the emoji picker the options for its language: none in English, the only one it knows, and at once. In
 * French when its names are there, and if they cannot be loaded an English picker rather than none.
 *
 * @param {{
 *   locale: string,
 *   loadFrench: () => Promise<typeof import('./frenchPicker.js')>,
 *   titles: Record<string, string>,
 *   apply: (options: object) => void
 * }} options
 */
export async function applyPickerLanguage({ locale, loadFrench, titles, apply }) {
  if (locale !== 'fr') {
    apply({})
    return
  }

  let options = {}
  try {
    const { frenchPickerOptions } = await loadFrench()
    options = frenchPickerOptions(titles)
  } catch (error) {
    console.error('Failed to load the French names of the emoji:', error)
  }
  apply(options)
}
