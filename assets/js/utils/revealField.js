/**
 * Gives the focus to a form field and brings it to the middle of the screen, so that its label and its error
 * show with it, clear of the sticky header.
 *
 * @param {string} id
 * @param {{getElementById: (id: string) => Element|null}} [page]
 */
export function revealField(id, page = document) {
  const element = page.getElementById(id)
  // PrimeVue puts the id of a Password on its wrapper.
  const input = element?.matches('input') ? element : element?.querySelector('input')
  input?.focus({ preventScroll: true })
  input?.scrollIntoView({ block: 'center' })
}
