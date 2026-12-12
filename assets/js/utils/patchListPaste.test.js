import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { blankPatchRow } from './patchGrid.js'
import {
  clashingPastedRows,
  clipboardCells,
  numberPastedRows,
  pastedPatchRows
} from './patchListPaste.js'

/**
 * A block pasted into the patch list from a spreadsheet (#1100). Run with `npm test`.
 */

const INPUTS = ['channel', 'name', 'microphone', 'stand', 'phantom_power', 'routing']
const OUTPUTS = ['channel', 'name', 'microphone', 'monitor_type', 'routing']
const LIMITS = { name: 120, microphone: 120, routing: 180, stand: 60, monitor_type: 60 }

const row = (values) => ({ ...blankPatchRow(), ...values })
const lines = (...rows) => rows.map((cells) => cells.join('\t')).join('\n')

describe('clipboardCells', () => {
  it('splits lines on line breaks and cells on tabs, an empty cell kept in its place', () => {
    assert.deepEqual(clipboardCells('1\tKICK\t\tSplit A1\n2\tSNARE\tSM57\t'), [
      ['1', 'KICK', '', 'Split A1'],
      ['2', 'SNARE', 'SM57', '']
    ])
  })

  it('reads Windows line endings as Excel copies them, its trailing one included', () => {
    assert.deepEqual(clipboardCells('1\tKICK\r\n2\tSNARE\r\n'), [
      ['1', 'KICK'],
      ['2', 'SNARE'],
      ['']
    ])
  })

  it('keeps the tabs, line breaks and doubled quotes of a quoted cell', () => {
    assert.deepEqual(
      clipboardCells('1\t"GTR\tL"\t"Wedge 15"""\n2\t"Note\r\nsur deux lignes"\tSM58'),
      [
        ['1', 'GTR\tL', 'Wedge 15"'],
        ['2', 'Note\nsur deux lignes', 'SM58']
      ]
    )
  })

  it('reads a quote that does not wrap the whole cell as plain text', () => {
    assert.deepEqual(clipboardCells('Wedge 15"\t"Gros" pied\t"jamais fermé'), [
      ['Wedge 15"', '"Gros" pied', '"jamais fermé']
    ])
  })
})

describe('pastedPatchRows', () => {
  it('leaves a single value to the cell it is pasted into', () => {
    assert.equal(pastedPatchRows('Beta 91', INPUTS, LIMITS), null)
    assert.equal(pastedPatchRows('Beta 91\r\n', INPUTS, LIMITS), null)
    assert.equal(pastedPatchRows(' \n\t\n', INPUTS, LIMITS), null)
  })

  it('maps the columns by a French header row, in the order of the sheet', () => {
    const pasted = pastedPatchRows(
      lines(
        ['Canal', 'Nom', 'Micro', 'Remarque', 'Routage'],
        ['1', 'KICK IN', 'Beta 91', 'sur coussin', 'Split A1'],
        ['2', 'SNARE', 'SM57', '', '']
      ),
      INPUTS,
      LIMITS
    )

    assert.deepEqual(pasted, {
      rows: [
        row({ channel: 1, name: 'KICK IN', microphone: 'Beta 91', routing: 'Split A1' }),
        row({ channel: 2, name: 'SNARE', microphone: 'SM57' })
      ],
      columns: ['channel', 'name', 'microphone', 'routing']
    })
  })

  it('maps the common English names, whatever their case, accents and punctuation', () => {
    const pasted = pastedPatchRows(
      lines(
        ['Ch.', 'Source', 'Mic / DI', 'Stand', 'Phantom', 'Insert'],
        ['3', 'OH L', 'KM184', 'Tall boom', 'x', 'Comp 1']
      ),
      INPUTS,
      LIMITS
    )

    assert.deepEqual(pasted.columns, [
      'channel',
      'name',
      'microphone',
      'stand',
      'phantom_power',
      'routing'
    ])
    assert.deepEqual(pasted.rows, [
      row({
        channel: 3,
        name: 'OH L',
        microphone: 'KM184',
        stand: 'Tall boom',
        phantom_power: true,
        routing: 'Comp 1'
      })
    ])
  })

  it('reads « Entrée », « Pied » and « 48V » in a French sheet', () => {
    const pasted = pastedPatchRows(
      lines(
        ['Entrée', 'Instrument', 'Pied', '48V'],
        ['1', 'Chant', 'Grand pied perche', 'non'],
        ['2', 'Clavier', '', 'oui']
      ),
      INPUTS,
      LIMITS
    )

    assert.deepEqual(pasted.columns, ['channel', 'name', 'stand', 'phantom_power'])
    assert.deepEqual(
      pasted.rows.map(({ stand, phantom_power }) => [stand, phantom_power]),
      [
        ['Grand pied perche', false],
        ['', true]
      ]
    )
  })

  it('takes « Type » as the monitor of an output, and only there', () => {
    const block = lines(['Mix', 'Destination', 'Type'], ['1', 'Chant', 'Wedge 15"'])

    assert.deepEqual(pastedPatchRows(block, OUTPUTS, LIMITS), {
      rows: [row({ channel: 1, name: 'Chant', monitor_type: 'Wedge 15"' })],
      columns: ['channel', 'name', 'monitor_type']
    })
    assert.deepEqual(pastedPatchRows(block, INPUTS, LIMITS).columns, ['channel', 'name'])
  })

  it('reads a first line naming no column as data, by position', () => {
    const pasted = pastedPatchRows(
      lines(['1', 'KICK', 'Beta 91', 'Petit pied', 'x', 'Split A1'], ['2', 'SNARE', 'SM57']),
      INPUTS,
      LIMITS
    )

    assert.deepEqual(pasted, {
      rows: [
        row({
          channel: 1,
          name: 'KICK',
          microphone: 'Beta 91',
          stand: 'Petit pied',
          phantom_power: true,
          routing: 'Split A1'
        }),
        row({ channel: 2, name: 'SNARE', microphone: 'SM57' })
      ],
      columns: ['channel', 'name', 'microphone', 'stand', 'phantom_power', 'routing']
    })
  })

  it('does not take a data line that names one column among others for a header', () => {
    const pasted = pastedPatchRows(lines(['Basse', 'DI'], ['Guitare', 'SM57']), INPUTS, LIMITS)

    assert.deepEqual(pasted.columns, ['name', 'microphone'])
    assert.deepEqual(
      pasted.rows.map(({ name, microphone }) => [name, microphone]),
      [
        ['Basse', 'DI'],
        ['Guitare', 'SM57']
      ]
    )
  })

  it('starts at « Nom » when the first cells are not channels', () => {
    const pasted = pastedPatchRows('KICK\nSNARE\nHH', INPUTS, LIMITS)

    assert.deepEqual(pasted, {
      rows: [row({ name: 'KICK' }), row({ name: 'SNARE' }), row({ name: 'HH' })],
      columns: ['name']
    })
  })

  it('makes a « 1-2 » channel a stereo row', () => {
    const pasted = pastedPatchRows(
      lines(['1-2', 'CLAVIER'], ['3 / 4', 'PAD'], ['5-7', 'GTR']),
      INPUTS,
      LIMITS
    )

    assert.deepEqual(
      pasted.rows.map(({ channel, stereo }) => [channel, stereo]),
      [
        [1, true],
        [3, true],
        [5, false]
      ]
    )
  })

  it('leaves a channel off the console to be numbered, a stereo pair past the last one included', () => {
    const pasted = pastedPatchRows(
      lines(['0', 'A'], ['1000', 'B'], ['999-1000', 'C'], ['998-999', 'D'], ['999', 'E']),
      INPUTS,
      LIMITS
    )

    assert.deepEqual(
      pasted.rows.map(({ channel, stereo }) => [channel, stereo]),
      [
        [null, false],
        [null, false],
        [null, true],
        [998, true],
        [999, false]
      ]
    )
  })

  it('reads the number in a channel cell that holds text, and leaves a blank one empty', () => {
    const pasted = pastedPatchRows(
      lines(['Canal', 'Nom'], ['Ch 7', 'VOIX'], ['', 'CHOEUR']),
      INPUTS,
      LIMITS
    )

    assert.deepEqual(
      pasted.rows.map(({ channel }) => channel),
      [7, null]
    )
  })

  it('skips blank lines and lines filled only in a column it does not know', () => {
    const pasted = pastedPatchRows(
      lines(
        ['Canal', 'Nom', 'Notes'],
        ['1', 'KICK', ''],
        ['', '', ''],
        ['', '', 'batterie'],
        ['2', 'SNARE', '']
      ),
      INPUTS,
      LIMITS
    )

    assert.deepEqual(
      pasted.rows.map(({ name }) => name),
      ['KICK', 'SNARE']
    )
  })

  it('makes one line of a quoted cell holding line breaks, and trims every value', () => {
    const pasted = pastedPatchRows('1\t"  KICK\nIN  "\t Beta 91 ', INPUTS, LIMITS)

    assert.deepEqual(pasted.rows, [row({ channel: 1, name: 'KICK IN', microphone: 'Beta 91' })])
  })

  it('cuts a value to its column length, as the cell does when typed into', () => {
    const pasted = pastedPatchRows(`1\t${'A'.repeat(130)}`, INPUTS, LIMITS)

    assert.equal(pasted.rows[0].name.length, 120)
  })

  it('has nothing to paste when only a header is copied', () => {
    assert.equal(pastedPatchRows('Canal\tNom\tMicro', INPUTS, LIMITS), null)
  })
})

describe('numberPastedRows', () => {
  it('follows on after the highest channel of the grid, a stereo row taking two', () => {
    const existing = [row({ channel: 1 }), row({ channel: 4, stereo: true })]
    const pasted = [row({ name: 'A' }), row({ name: 'B', stereo: true }), row({ name: 'C' })]

    assert.deepEqual(
      numberPastedRows(pasted, existing).map(({ channel }) => channel),
      [6, 7, 9]
    )
  })

  it('keeps a pasted channel and numbers a blank one after it', () => {
    const pasted = [row({ channel: 10 }), row({ channel: null }), row({ channel: 3 })]

    assert.deepEqual(
      numberPastedRows(pasted, [row({ channel: 1 })]).map(({ channel }) => channel),
      [10, 11, 3]
    )
  })

  it('numbers a blank channel after a channel pasted further down too, so the two never clash', () => {
    const pasted = [row({ channel: null }), row({ channel: 1 }), row({ channel: null })]

    assert.deepEqual(
      numberPastedRows(pasted, []).map(({ channel }) => channel),
      [2, 1, 3]
    )
  })

  it('leaves a stereo row unnumbered when only the last channel is free, as the grid does', () => {
    const pasted = [row({ name: 'PAD', stereo: true }), row({ name: 'CLICK' })]

    assert.deepEqual(
      numberPastedRows(pasted, [row({ channel: 998 })]).map(({ channel }) => channel),
      [null, 999]
    )
  })
})

describe('clashingPastedRows', () => {
  it('counts the pasted rows on a channel the grid already takes, a stereo pair included', () => {
    const existing = [row({ channel: 1 }), row({ channel: 4, stereo: true })]
    const pasted = [row({ channel: 1 }), row({ channel: 5 }), row({ channel: 2, stereo: true })]

    assert.equal(clashingPastedRows(pasted, existing), 2)
  })

  it('counts both pasted rows that take the same channel', () => {
    const pasted = [row({ channel: 7 }), row({ channel: 8 }), row({ channel: 7 })]

    assert.equal(clashingPastedRows(pasted, [row({ channel: 1 })]), 2)
  })

  it('counts nothing for a blank channel, numbered on import after the highest one taken', () => {
    const pasted = [row({ channel: null }), row({ channel: null, stereo: true })]

    assert.equal(clashingPastedRows(pasted, [row({ channel: 1 })]), 0)
  })
})
