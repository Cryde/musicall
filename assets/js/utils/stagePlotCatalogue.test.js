import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import {
  catalogueSections,
  parseFolds,
  searchIndex,
  searchWords,
  toggledFold
} from './stagePlotCatalogue.js'

const FAMILIES = {
  drums: ['Batterie', 0, 'instrument'],
  percussion: ['Percussions', 1, 'instrument'],
  guitars: ['Guitares et basses', 2, 'instrument'],
  strings: ['Cordes', 3, 'instrument'],
  winds: ['Vents', 5, 'instrument'],
  audio: ['Son', 8, 'audio'],
  other: ['Divers', 10, 'other']
}

const ENGLISH_FAMILIES = {
  drums: ['Drums', 0, 'instrument'],
  audio: ['Audio', 8, 'audio'],
  other: ['Other', 10, 'other']
}

function icon(slug, label, family, families = FAMILIES) {
  const [familyLabel, position, category] = families[family]
  return { slug, label, category, family, family_label: familyLabel, family_position: position }
}

// Real slugs and labels, in the order they are served, so the search runs on the committed tags.
const ICONS = [
  icon('drum_kit', 'Batterie', 'drums'),
  icon('drum_stool', 'Siège de batterie', 'drums'),
  icon('frame_drum', 'Tambour sur cadre', 'percussion'),
  icon('electric_guitar', 'Guitare électrique', 'guitars'),
  icon('acoustic_guitar', 'Guitare acoustique', 'guitars'),
  icon('classical_guitar', 'Guitare classique', 'guitars'),
  icon('sitar', 'Sitar', 'strings'),
  icon('brass', 'Section cuivres', 'winds'),
  icon('saxophone_alto', 'Saxophone alto', 'winds'),
  icon('saxophone_tenor', 'Saxophone ténor', 'winds'),
  icon('saxophone_baritone', 'Saxophone baryton', 'winds'),
  icon('flute', 'Flûte traversière', 'winds'),
  icon('vocal_mic', 'Micro chant sur pied', 'audio'),
  icon('riser', 'Praticable', 'other')
]

// The same catalogue as an English interface is served it.
const ENGLISH_ICONS = [
  icon('drum_kit', 'Drum kit', 'drums', ENGLISH_FAMILIES),
  icon('drum_stool', 'Drum throne', 'drums', ENGLISH_FAMILIES),
  icon('kick_drum', 'Kick drum', 'drums', ENGLISH_FAMILIES),
  icon('double_pedal', 'Double kick pedal', 'drums', ENGLISH_FAMILIES),
  icon('vocal_mic', 'Vocal mic on stand', 'audio', ENGLISH_FAMILIES),
  icon('wedge_monitor', 'Wedge monitor', 'audio', ENGLISH_FAMILIES),
  icon('riser', 'Riser', 'other', ENGLISH_FAMILIES)
]

const sectionsOf = (options, icons = ICONS) => catalogueSections(icons, searchIndex(icons), options)
const slugsOf = (result) => result.sections.flatMap((section) => section.icons.map((i) => i.slug))

describe('stage plot catalogue search', () => {
  it('finds the three saxophones from « saxo », and the brass section its tags name them in', () => {
    const found = slugsOf(sectionsOf({ query: 'saxo' }))

    assert.deepEqual(found, ['brass', 'saxophone_alto', 'saxophone_tenor', 'saxophone_baritone'])
  })

  it('matches the start of a word only: « tar » finds the frame drum it names, no guitar, no sitar', () => {
    assert.deepEqual(slugsOf(sectionsOf({ query: 'tar' })), ['frame_drum'])
  })

  it('ignores accents and case, in what is typed and in what is matched', () => {
    assert.deepEqual(slugsOf(sectionsOf({ query: 'FLUTE' })), ['flute'])
    assert.deepEqual(slugsOf(sectionsOf({ query: 'ténor' })), ['saxophone_tenor'])
    assert.deepEqual(slugsOf(sectionsOf({ query: 'siege' })), ['drum_stool'])
  })

  it('needs every typed word, each starting a word somewhere', () => {
    assert.deepEqual(slugsOf(sectionsOf({ query: 'guitare  classi' })), ['classical_guitar'])
  })

  it('matches the words of the slug and of the tags as well as the label', () => {
    // « kit » is only in the slug, « sm58 » only in the tags.
    assert.deepEqual(slugsOf(sectionsOf({ query: 'kit' })), ['drum_kit'])
    assert.deepEqual(slugsOf(sectionsOf({ query: 'sm58' })), ['vocal_mic'])
    assert.deepEqual(slugsOf(sectionsOf({ query: 'sm5x' })), [])
  })

  it('cuts the text at anything not a letter or a digit', () => {
    assert.deepEqual(searchWords("In-ear d'Élise, bass_guitar_5"), [
      'in',
      'ear',
      'd',
      'elise',
      'bass',
      'guitar',
      '5'
    ])
  })

  it('reads a blank search as none', () => {
    const result = sectionsOf({ query: '   ' })

    assert.equal(result.isSearching, false)
    assert.equal(result.matchCount, ICONS.length)
  })

  it('finds nothing when nothing matches', () => {
    const result = sectionsOf({ query: 'theremine' })

    assert.deepEqual(result, { sections: [], matchCount: 0, isSearching: true })
  })
})

describe('stage plot catalogue search in either language', () => {
  it('finds an English catalogue by the words of its English names', () => {
    assert.deepEqual(slugsOf(sectionsOf({ query: 'kick' }, ENGLISH_ICONS)), [
      'kick_drum',
      'double_pedal'
    ])
    assert.deepEqual(slugsOf(sectionsOf({ query: 'wedge' }, ENGLISH_ICONS)), ['wedge_monitor'])
  })

  it('finds an English catalogue by its French tags', () => {
    assert.deepEqual(slugsOf(sectionsOf({ query: 'grosse caisse' }, ENGLISH_ICONS)), [
      'kick_drum',
      'double_pedal'
    ])
    assert.deepEqual(slugsOf(sectionsOf({ query: 'retour' }, ENGLISH_ICONS)), ['wedge_monitor'])
    assert.deepEqual(slugsOf(sectionsOf({ query: 'praticable' }, ENGLISH_ICONS)), ['riser'])
  })

  it('finds a French catalogue by its English tags', () => {
    assert.deepEqual(slugsOf(sectionsOf({ query: 'throne' })), ['drum_stool'])
    assert.deepEqual(slugsOf(sectionsOf({ query: 'horn section' })), ['brass'])
    assert.deepEqual(slugsOf(sectionsOf({ query: 'vocal' })), ['vocal_mic'])
  })
})

describe('stage plot catalogue sections', () => {
  it('lists the families in their served position, each with its label and its matches', () => {
    const { sections } = sectionsOf()

    assert.deepEqual(
      sections.map((section) => `${section.position} ${section.label} · ${section.icons.length}`),
      [
        '0 Batterie · 2',
        '1 Percussions · 1',
        '2 Guitares et basses · 3',
        '3 Cordes · 1',
        '5 Vents · 5',
        '8 Son · 1',
        '10 Divers · 1'
      ]
    )
  })

  it("keeps a family's tiles in the order they are served, and its section in its position", () => {
    const { sections } = sectionsOf({}, ICONS.toReversed())

    assert.deepEqual(
      sections.map((section) => section.family),
      ['drums', 'percussion', 'guitars', 'strings', 'winds', 'audio', 'other']
    )
    assert.deepEqual(
      sections.find((section) => section.family === 'winds').icons.map((i) => i.slug),
      ['flute', 'saxophone_baritone', 'saxophone_tenor', 'saxophone_alto', 'brass']
    )
  })

  it('keeps the chosen category only, searching across every family in it', () => {
    assert.deepEqual(slugsOf(sectionsOf({ query: 'sur' })), ['frame_drum', 'vocal_mic'])
    assert.deepEqual(slugsOf(sectionsOf({ query: 'sur', category: 'instrument' })), ['frame_drum'])
    assert.deepEqual(slugsOf(sectionsOf({ category: 'other' })), ['riser'])
  })

  it('folds the folded families, but not while searching', () => {
    const folded = ['winds', 'drums']
    const browsing = sectionsOf({ folded })
    const searching = sectionsOf({ folded, query: 'saxo' })

    assert.deepEqual(
      browsing.sections.filter((section) => section.isFolded).map((section) => section.family),
      ['drums', 'winds']
    )
    assert.equal(
      searching.sections.some((section) => section.isFolded),
      false
    )
  })
})

describe('stage plot catalogue folds', () => {
  it('folds an unfolded family and unfolds a folded one', () => {
    assert.deepEqual(toggledFold(['drums'], 'winds'), ['drums', 'winds'])
    assert.deepEqual(toggledFold(['drums', 'winds'], 'drums'), ['winds'])
  })

  it('reads what is stored, and nothing from a value it did not write', () => {
    assert.deepEqual(parseFolds('["drums","winds"]'), ['drums', 'winds'])
    assert.deepEqual(parseFolds('["drums",3,null]'), ['drums'])
    assert.deepEqual(parseFolds(null), [])
    assert.deepEqual(parseFolds('{"drums":true}'), [])
    assert.deepEqual(parseFolds('not json'), [])
  })
})
