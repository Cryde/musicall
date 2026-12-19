import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { describeElement, describeGroup, elementName, elementNamesOf } from './stagePlotNames.js'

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

describe('what a screen reader hears of a stage plot element', () => {
  it('is its name and its place, and says when it is locked', () => {
    const mic = { icon: 'vocal_mic', label: 'Chant lead', x: 0.5, y: 0.9 }

    assert.equal(describeElement(mic, ICONS), "Chant lead, à l'avant au centre")
    assert.equal(
      describeElement({ ...mic, locked: true }, ICONS),
      "Chant lead, à l'avant au centre, verrouillé"
    )
  })
})

describe('what a screen reader hears of an element group (#1536)', () => {
  const members = [
    { icon: 'person_marker', x: 0.1, y: 0.8 },
    { icon: 'pedalboard', x: 0.2, y: 0.9 }
  ]

  it('is its label, how many elements it holds and where they stand', () => {
    assert.equal(
      describeGroup(members, 'Guitare 1'),
      "Groupe « Guitare 1 », 2 éléments, à l'avant à gauche"
    )
  })

  it('says only how many elements without a label', () => {
    assert.equal(describeGroup(members, ' '), "Groupe de 2 éléments, à l'avant à gauche")
  })
})
