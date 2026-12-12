import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { insertWithinLimit, parseDigits, rowErrorsFrom, rowsLeftOut } from './riderGridRows.js'

/**
 * What the patch list and the backline grids share (#1467). Run with `npm test`.
 */

describe('parseDigits', () => {
  it('keeps the digits typed', () => {
    assert.equal(parseDigits('12'), 12)
    assert.equal(parseDigits(' 1a2 '), 12)
  })

  it('is null for an emptied cell', () => {
    assert.equal(parseDigits(''), null)
    assert.equal(parseDigits('abc'), null)
  })
})

describe('rowErrorsFrom', () => {
  const fieldMessage = (field, message) => `${field}: ${message}`

  it('puts a list message on its list and a cell message under its row', () => {
    const { errors, unplaced } = rowErrorsFrom(
      [
        { propertyPath: 'inputs', message: 'Canal 3 en double' },
        { propertyPath: 'inputs[2].routing', message: 'Trop long' },
        { propertyPath: 'inputs[2].name', message: 'Requis' },
        { propertyPath: 'outputs[0]', message: 'Ligne invalide' }
      ],
      { inputs: 'inputs', outputs: 'outputs' },
      fieldMessage
    )

    assert.deepEqual(errors, {
      inputs: { list: ['Canal 3 en double'], rows: { 2: ['routing: Trop long', 'name: Requis'] } },
      outputs: { list: [], rows: { 0: ['Ligne invalide'] } }
    })
    assert.deepEqual(unplaced, [])
  })

  it('files a path under the list its root names', () => {
    const { errors } = rowErrorsFrom(
      [{ propertyPath: 'rows[1].quantity', message: 'Hors limites' }],
      { rows: 'backline' },
      fieldMessage
    )

    assert.deepEqual(errors, { backline: { list: [], rows: { 1: ['quantity: Hors limites'] } } })
  })

  it('leaves a message on no list, or on none of these, for the editor to show above the grid', () => {
    const { unplaced } = rowErrorsFrom(
      [{ message: 'Rider archivé' }, { propertyPath: 'title', message: 'Trop long' }],
      { rows: 'backline' },
      fieldMessage
    )

    assert.deepEqual(unplaced, ['Rider archivé', 'Trop long'])
  })

  it('takes no inherited name for a list', () => {
    const { errors, unplaced } = rowErrorsFrom(
      [
        { propertyPath: 'constructor', message: 'Hors liste' },
        { propertyPath: 'toString[0].name', message: 'Hors liste aussi' }
      ],
      { rows: 'backline' },
      fieldMessage
    )

    assert.deepEqual(errors, { backline: { list: [], rows: {} } })
    assert.deepEqual(unplaced, ['Hors liste', 'Hors liste aussi'])
  })
})

describe('insertWithinLimit', () => {
  let counter = 0
  const newKey = () => `k${counter++}`

  it('adds every row at the end with a fresh key while there is room', () => {
    counter = 0
    const rows = [{ key: 'a', name: 'A' }]

    assert.equal(
      insertWithinLimit(rows, [{ name: 'B', key: 'stale' }, { name: 'C' }], 5, newKey),
      0
    )
    assert.deepEqual(rows, [
      { key: 'a', name: 'A' },
      { key: 'k0', name: 'B' },
      { key: 'k1', name: 'C' }
    ])
  })

  it('stops at the limit and says how many were left out', () => {
    const rows = [{ key: 'a' }, { key: 'b' }]

    assert.equal(
      insertWithinLimit(rows, [{ name: 'C' }, { name: 'D' }, { name: 'E' }], 3, newKey),
      2
    )
    assert.equal(rows.length, 3)
    assert.equal(rows[2].name, 'C')
  })

  it('adds nothing to a list already over the limit', () => {
    const rows = [{ key: 'a' }, { key: 'b' }]

    assert.equal(insertWithinLimit(rows, [{ name: 'C' }], 1, newKey), 1)
    assert.equal(rows.length, 2)
  })

  it('inserts at the position given, the first rows kept when some are left out', () => {
    const rows = [{ key: 'a' }, { key: 'b' }]

    assert.equal(
      insertWithinLimit(rows, [{ key: 'C' }, { key: 'D' }], 3, () => 'new', 1),
      1
    )
    assert.deepEqual(
      rows.map((row) => row.key),
      ['a', 'new', 'b']
    )
  })
})

describe('rowsLeftOut', () => {
  it('counts what does not fit, nothing when all of it does', () => {
    assert.deepEqual(
      [
        rowsLeftOut(60, 3, 64),
        rowsLeftOut(62, 5, 64),
        rowsLeftOut(64, 2, 64),
        rowsLeftOut(70, 2, 64)
      ],
      [0, 3, 2, 2]
    )
  })
})
