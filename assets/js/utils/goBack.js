/**
 * Back to where the reader came from in MusicAll, or to `fallback` after a direct link: the browser's
 * own Back would leave the site then.
 *
 * @param {import('vue-router').Router} router
 * @param {import('vue-router').RouteLocationRaw} fallback
 * @param {{back?: string|null}|null} historyState the page's, where the router keeps what came before
 */
export function goBackOr(router, fallback, historyState = window.history.state) {
  if (historyState?.back) router.back()
  else router.push(fallback)
}
