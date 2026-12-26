import assert from 'node:assert/strict'
import { afterEach, describe, it } from 'node:test'
import { nextTick } from 'vue'
import { mountComposable } from './mountComposable.testHelper.js'
import { useRequiredCity } from './useRequiredCity.js'

const NANTES = { name: 'Nantes', latitude: 47.21, longitude: -1.55 }

describe('useRequiredCity', () => {
  let mounted
  afterEach(() => mounted.unmount())

  /** The composable with a stand-in for its `CityAutoComplete`. */
  function mountCity({ initialCity = null, pick, hasLookupFailed = false } = {}) {
    mounted = mountComposable(() => useRequiredCity(initialCity))
    const form = mounted.result
    form.cityField.value = {
      hasLookupFailed,
      pickFirstSuggestion: pick ?? (async () => form.city.value)
    }
    return form
  }

  it('gives the picked city', async () => {
    const form = mountCity()
    form.city.value = NANTES

    assert.deepEqual(await form.resolveCity(), NANTES)
    assert.equal(form.cityError.value, null)
  })

  it('takes the first suggestion for a typed city', async () => {
    const form = mountCity({ pick: async () => NANTES })
    form.city.value = 'nantes'

    assert.equal(await form.resolveCity(), NANTES)
    assert.equal(form.cityError.value, null)
  })

  it('says that a city is missing', async () => {
    const form = mountCity()
    for (const blank of [null, '', '  ']) {
      form.city.value = blank
      assert.equal(await form.resolveCity(), null)
      assert.equal(form.cityError.value, 'Indique ta ville.')
    }
  })

  it('says that a city is unknown, until something else is typed', async () => {
    const form = mountCity()
    form.city.value = 'Nanttes'
    await nextTick()

    assert.equal(await form.resolveCity(), null)
    assert.equal(form.cityError.value, 'Ville introuvable. Choisis-en une dans la liste.')

    form.city.value = 'Nantes'
    await nextTick()
    assert.equal(form.cityError.value, null)
  })

  it('does not blame the city when the lookup failed', async () => {
    const form = mountCity({ hasLookupFailed: true })
    form.city.value = 'Nantes'

    assert.equal(await form.resolveCity(), null)
    assert.equal(form.cityError.value, 'La recherche de ville ne répond pas. Réessaie.')
  })

  it('says nothing of a text typed over during the lookup', async () => {
    const form = mountCity({
      pick: async () => {
        form.city.value = 'Nantes'
        return 'Nantes'
      }
    })
    form.city.value = 'Nant'

    assert.equal(await form.resolveCity(), null)
    assert.equal(form.cityError.value, null)
  })
})
