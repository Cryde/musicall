import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import {
  linkedRowsBySection,
  rowMatcher,
  rowSectionItems,
  rowsWithout
} from './stagePlotRowSections.js'

const TYPES = ['patch_list', 'backline']

describe('rowSectionItems', () => {
  it('keeps the patch lists then the backlines, each by position', () => {
    const items = [
      { id: 'notes', type: 'text', position: 0 },
      { id: 'gear', type: 'backline', position: 1 },
      { id: 'acoustic', type: 'patch_list', position: 4 },
      { id: 'electric', type: 'patch_list', position: 2 },
      { id: 'plot', type: 'stage_plot', position: 3 }
    ]

    assert.deepEqual(
      rowSectionItems(items, TYPES).map(({ id }) => id),
      ['electric', 'acoustic', 'gear']
    )
  })

  it('leaves the rider items as they were', () => {
    const items = [
      { id: 'b', type: 'patch_list', position: 2 },
      { id: 'a', type: 'patch_list', position: 1 }
    ]
    rowSectionItems(items, TYPES)

    assert.deepEqual(
      items.map(({ id }) => id),
      ['b', 'a']
    )
  })
})

describe('linkedRowsBySection', () => {
  const electric = {
    title: 'Patch électrique',
    rows: {
      inputs: [{ element_id: 'kit' }, { element_id: 'kit' }, { element_id: 'bass' }],
      outputs: [{ element_id: 'kit' }]
    }
  }
  const acoustic = {
    title: 'Patch acoustique',
    rows: { inputs: [{ element_id: 'cajon' }], outputs: [] }
  }
  const backline = {
    title: 'Backline',
    rows: { backline: [{ element_id: 'kit' }, { element_id: null }] }
  }

  it('counts the rows of every list of each section, in the order given', () => {
    assert.deepEqual(linkedRowsBySection([electric, acoustic, backline], ['kit']), [
      { section: electric, count: 3 },
      { section: backline, count: 1 }
    ])
  })

  it('names a section that is not the first of its type', () => {
    assert.deepEqual(linkedRowsBySection([electric, acoustic, backline], ['cajon']), [
      { section: acoustic, count: 1 }
    ])
  })

  it('counts the rows of several elements together, as the removal of a selection does (#1536)', () => {
    assert.deepEqual(linkedRowsBySection([electric, acoustic, backline], ['kit', 'cajon']), [
      { section: electric, count: 3 },
      { section: acoustic, count: 1 },
      { section: backline, count: 1 }
    ])
  })

  it('says nothing of an element without a row', () => {
    assert.deepEqual(linkedRowsBySection([electric, acoustic, backline], ['stool']), [])
    assert.deepEqual(linkedRowsBySection([], ['kit']), [])
  })
})

describe('rowsWithout', () => {
  const rows = {
    inputs: [
      { element_id: 'kit', name: 'KICK' },
      { element_id: 'bass', name: 'BASS' },
      { element_id: 'kit', name: 'SNARE' }
    ],
    outputs: [{ element_id: 'kit', name: 'RETOUR BATTERIE' }]
  }

  it("drops the element's rows from every list and keeps the others in order", () => {
    assert.deepEqual(rowsWithout(rows, rowMatcher(['kit'])), {
      inputs: [{ element_id: 'bass', name: 'BASS' }],
      outputs: []
    })
  })

  it('tells the list to the test', () => {
    assert.deepEqual(
      rowsWithout(rows, (_row, list) => list === 'outputs'),
      { inputs: rows.inputs, outputs: [] }
    )
  })

  it('is null when no row goes, so the section is not saved again', () => {
    assert.equal(rowsWithout(rows, rowMatcher(['stool'])), null)
    assert.equal(rowsWithout({ backline: [] }, rowMatcher(['kit'])), null)
  })

  it('leaves the rows given as they were', () => {
    rowsWithout(rows, rowMatcher(['kit']))

    assert.equal(rows.inputs.length, 3)
  })
})
