import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { elementName, elementNamesOf } from './stagePlotNames.js'

const ICONS = { vocal_mic: { slug: 'vocal_mic', label: 'Micro chant sur pied' } }

describe('the name of a stage plot element', () => {
  it('is its label, then its catalogue name, then its slug', () => {
    assert.equal(elementName({ icon: 'vocal_mic', label: ' Chant lead ' }, ICONS), 'Chant lead')
    assert.equal(elementName({ icon: 'vocal_mic', label: '  ' }, ICONS), 'Micro chant sur pied')
    assert.equal(elementName({ icon: 'riser', label: null }, ICONS), 'riser')
  })

  it('is mapped by id for every element', () => {
    const elements = [
      { id: 'a', icon: 'vocal_mic', label: 'Chœurs' },
      { id: 'b', icon: 'vocal_mic', label: '' }
    ]

    assert.deepEqual(elementNamesOf(elements, ICONS), { a: 'Chœurs', b: 'Micro chant sur pied' })
  })
})
