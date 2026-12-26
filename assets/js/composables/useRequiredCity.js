import { ref, shallowRef, watch } from 'vue'
import { i18n } from '../i18n/index.js'

/**
 * A form's city, when it cannot do without one (#1608): `resolveCity()` settles typed text on the first
 * suggestion, or says under the field why it could not.
 *
 * @param {object | null} [initialCity]
 */
export function useRequiredCity(initialCity = null) {
  const { t } = i18n.global
  const city = ref(initialCity)
  /** The form's `CityAutoComplete`. */
  const cityField = shallowRef(null)
  const cityError = ref(null)

  watch(city, () => {
    cityError.value = null
  })

  function errorFor(value) {
    if (typeof value !== 'string' || value.trim() === '') return t('home.member.city_field.missing')
    return cityField.value.hasLookupFailed
      ? t('home.member.city_field.lookup_failed')
      : t('home.member.city_field.not_found')
  }

  /** The picked city, or null when there is none to go by. */
  async function resolveCity() {
    const typed = city.value
    const picked = await cityField.value.pickFirstSuggestion()
    if (picked !== null && typeof picked === 'object') return picked
    // Typed over during the lookup: nothing is known about the new text yet.
    if (picked === typed) cityError.value = errorFor(picked)
    return null
  }

  return { city, cityField, cityError, resolveCity }
}
