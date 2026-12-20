import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import {
  backlineGridRowFrom,
  backlinePayloadRowFrom,
  blankBacklineRow,
  firstBacklineProblem,
  setProvider,
  sharedProvider
} from './backlineGrid.js'

/**
 * The backline table (#1467). Run with `npm test`.
 */

describe('the shape of a backline row', () => {
  it('starts at one, provided by the organiser, in a new object each time', () => {
    const row = blankBacklineRow()
    row.name = 'Ampli basse'

    assert.deepEqual(blankBacklineRow(), {
      quantity: 1,
      name: '',
      provided_by: 'venue',
      note: '',
      element_id: null,
      suggestion: null
    })
  })

  it('reads a row from the API with every column, a missing or null one blank, and nothing else', () => {
    assert.deepEqual(
      backlineGridRowFrom({
        id: 'server-id',
        name: 'Siège de batterie',
        quantity: 2,
        provided_by: 'band',
        note: null,
        element_id: 'kit-1',
        suggestion: 'throne',
        position: 3
      }),
      {
        quantity: 2,
        name: 'Siège de batterie',
        provided_by: 'band',
        note: '',
        element_id: 'kit-1',
        suggestion: 'throne'
      }
    )
  })

  it('sends every column, text trimmed and empty text as null', () => {
    assert.deepEqual(
      backlinePayloadRowFrom({ key: 'row-1', ...blankBacklineRow(), name: ' Tapis ', note: '  ' }),
      {
        quantity: 1,
        name: 'Tapis',
        provided_by: 'venue',
        note: null,
        element_id: null,
        suggestion: null
      }
    )
  })

  it('round trips a stored row unchanged, so a list just read never looks edited', () => {
    const stored = backlinePayloadRowFrom({ ...blankBacklineRow(), name: 'Tapis', quantity: 2 })

    assert.deepEqual(backlinePayloadRowFrom(backlineGridRowFrom(stored)), stored)
  })
})

describe('firstBacklineProblem', () => {
  const row = (values) => ({ ...blankBacklineRow(), name: 'Ampli', ...values })

  it('accepts rows with a name and a quantity from 1 to 99', () => {
    assert.equal(firstBacklineProblem([row({ quantity: 1 }), row({ quantity: 99 })]), null)
  })

  it('points at a quantity left empty, at zero or above 99', () => {
    assert.deepEqual(firstBacklineProblem([row({}), row({ quantity: null })]), {
      index: 1,
      field: 'quantity'
    })
    assert.deepEqual(firstBacklineProblem([row({ quantity: 0 })]), { index: 0, field: 'quantity' })
    assert.deepEqual(firstBacklineProblem([row({ quantity: 100 })]), {
      index: 0,
      field: 'quantity'
    })
  })

  it('points at a row without a name, blank text included', () => {
    assert.deepEqual(firstBacklineProblem([row({ name: '   ' })]), { index: 0, field: 'name' })
  })
})

describe('« Fourni par le groupe » (#1539)', () => {
  const line = (element_id, provided_by) => ({ ...blankBacklineRow(), element_id, provided_by })
  const ofKick = (row) => row.element_id === 'kick'

  it("reads on only while every line is the band's", () => {
    assert.equal(sharedProvider([line('kick', 'band'), line('kick', 'band')]), 'band')
    assert.equal(sharedProvider([line('kick', 'band'), line('kick', 'venue')]), null)
    assert.equal(sharedProvider([line('kick', 'venue')]), 'venue')
    assert.equal(sharedProvider([]), null)
  })

  it('sets every line of the element to the band, then back to the organiser, and no other', () => {
    const rows = [line('kick', 'venue'), line('kick', 'band'), line('snare', 'venue')]

    setProvider(rows, ofKick, 'band')
    assert.deepEqual(
      rows.map((row) => row.provided_by),
      ['band', 'band', 'venue']
    )

    setProvider(rows, ofKick, 'venue')
    assert.deepEqual(
      rows.map((row) => row.provided_by),
      ['venue', 'venue', 'venue']
    )
  })
})
