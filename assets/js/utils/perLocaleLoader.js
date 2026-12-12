/**
 * Loads data the server answers in the interface's language, once per language: calls in one language
 * share its request, a switch fetches the new language's, and a failure is forgotten so the next call
 * retries. `apply` only gets an answer whose language is still the active one, so a slow answer in the
 * previous language never replaces the new one.
 *
 * @template T
 * @param {{ fetch: () => Promise<T>, activeLocale: () => string, apply: (value: T) => void }} options
 * @returns {() => Promise<T>}
 */
export function perLocaleLoader({ fetch, activeLocale, apply }) {
  const requests = new Map()

  return async () => {
    const locale = activeLocale()
    if (!requests.has(locale)) {
      requests.set(
        locale,
        fetch().catch((error) => {
          requests.delete(locale)
          throw error
        })
      )
    }

    const value = await requests.get(locale)
    if (locale === activeLocale()) apply(value)
    return value
  }
}
