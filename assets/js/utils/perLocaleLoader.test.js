import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { perLocaleLoader } from './perLocaleLoader.js'

/** A loader whose requests answer when the test says, in the locale the test sets. */
function loaderUnderTest() {
  const state = { locale: 'fr', applied: [], requests: [] }
  const load = perLocaleLoader({
    fetch: () =>
      new Promise((resolve, reject) => {
        state.requests.push({ locale: state.locale, resolve, reject })
      }),
    activeLocale: () => state.locale,
    apply: (value) => state.applied.push(value)
  })

  return { state, load }
}

describe('perLocaleLoader', () => {
  it('shares one request between the calls of one language', async () => {
    const { state, load } = loaderUnderTest()

    const first = load()
    const second = load()
    state.requests[0].resolve(['Batterie'])

    assert.deepEqual(await first, ['Batterie'])
    assert.deepEqual(await second, ['Batterie'])
    assert.equal(state.requests.length, 1)
  })

  it('fetches again after a switch, and keeps each language it has', async () => {
    const { state, load } = loaderUnderTest()

    const french = load()
    state.requests[0].resolve(['Batterie'])
    await french
    state.locale = 'en'
    const english = load()
    state.requests[1].resolve(['Drum kit'])
    await english
    state.locale = 'fr'
    await load()

    assert.deepEqual(
      state.requests.map((request) => request.locale),
      ['fr', 'en']
    )
    assert.deepEqual(state.applied, [['Batterie'], ['Drum kit'], ['Batterie']])
  })

  it('does not apply an answer that lands after a switch', async () => {
    const { state, load } = loaderUnderTest()

    const french = load()
    state.locale = 'en'
    const english = load()
    state.requests[1].resolve(['Drum kit'])
    await english
    state.requests[0].resolve(['Batterie'])
    await french

    assert.deepEqual(state.applied, [['Drum kit']])
  })

  it('forgets a failure, so the next call fetches again', async () => {
    const { state, load } = loaderUnderTest()

    const failed = load()
    state.requests[0].reject(new Error('Network Error'))
    await assert.rejects(failed, /Network Error/)
    const retried = load()
    state.requests[1].resolve(['Batterie'])

    assert.deepEqual(await retried, ['Batterie'])
    assert.deepEqual(state.applied, [['Batterie']])
  })
})
