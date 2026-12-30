import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { defaultOptions } from 'primevue/config'
import { PRIME_VUE_LOCALES } from './primeVueLocale.js'

describe('PRIME_VUE_LOCALES', () => {
  const { fr, en } = PRIME_VUE_LOCALES

  it('gives every locale the same keys, so a switch replaces them all', () => {
    assert.deepEqual(Object.keys(en).sort(), Object.keys(fr).sort())
    assert.deepEqual(Object.keys(en.aria).sort(), Object.keys(fr.aria).sort())
  })

  it('starts the weeks on Monday and puts the day first in both languages', () => {
    for (const locale of [fr, en]) {
      assert.equal(locale.firstDayOfWeek, 1)
      assert.equal(locale.dateFormat, 'dd/mm/yy')
    }
  })

  it('names seven days and twelve months in English', () => {
    for (const key of ['dayNames', 'dayNamesShort', 'dayNamesMin']) {
      assert.equal(en[key].length, 7, key)
    }
    for (const key of ['monthNames', 'monthNamesShort']) {
      assert.equal(en[key].length, 12, key)
    }
    assert.equal(en.dayNames[1], 'Monday')
    assert.equal(en.monthNames[0], 'January')
  })

  it('names the buttons of the photo viewer in French, on every page that has one', () => {
    for (const key of ['zoomImage', 'zoomIn', 'zoomOut', 'rotateRight', 'rotateLeft', 'close']) {
      assert.ok(fr.aria[key], key)
      assert.notEqual(fr.aria[key], defaultOptions.locale.aria[key], key)
    }
  })

  // A key PrimeVue renames would leave its English default on a French page.
  it('only names keys PrimeVue has', () => {
    const { aria, ...wording } = defaultOptions.locale
    const { aria: frenchAria, ...frenchWording } = fr
    for (const key of Object.keys(frenchWording)) assert.ok(key in wording, key)
    for (const key of Object.keys(frenchAria)) assert.ok(key in aria, key)
  })
})
