import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { applyPickerLanguage } from './pickerLanguage.js'

const TITLES = { flags: 'Drapeaux' }
const FRENCH_MODULE = { frenchPickerOptions: (titles) => ({ french: titles }) }

/** The language given to the picker, and how many times the French names were asked for. */
function pickerIn(locale, loadFrench) {
  const picker = { applied: [], loads: 0 }
  picker.done = applyPickerLanguage({
    locale,
    loadFrench: () => {
      picker.loads++
      return loadFrench()
    },
    titles: TITLES,
    apply: (options) => picker.applied.push(options)
  })
  return picker
}

describe('applyPickerLanguage', () => {
  it('shows the English picker at once, and never loads the French names for it', async () => {
    const picker = pickerIn('en', async () => FRENCH_MODULE)

    assert.deepEqual(picker.applied, [{}])
    await picker.done
    assert.deepEqual(picker.applied, [{}])
    assert.equal(picker.loads, 0)
  })

  it('waits for the French names, then shows the picker with them', async () => {
    const picker = pickerIn('fr', async () => FRENCH_MODULE)

    assert.deepEqual(picker.applied, [])
    await picker.done
    assert.deepEqual(picker.applied, [{ french: TITLES }])
    assert.equal(picker.loads, 1)
  })

  it('shows the English picker when the French names cannot be loaded', async (t) => {
    t.mock.method(console, 'error', () => {})
    const failures = {
      'the request failed': () => Promise.reject(new TypeError('Failed to fetch')),
      // What Vite answers when app.js reloads the page for a new build.
      'the page is about to reload': async () => undefined
    }
    for (const [reason, loadFrench] of Object.entries(failures)) {
      const picker = pickerIn('fr', loadFrench)
      await picker.done
      assert.deepEqual(picker.applied, [{}], reason)
    }
  })
})
