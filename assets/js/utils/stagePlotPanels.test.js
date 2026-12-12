import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { parsePanels } from './stagePlotPanels.js'

const ALL_SHOWN = { catalogue: true, properties: true, patch: true }

describe('parsePanels', () => {
  it('shows every panel when nothing is stored', () => {
    assert.deepEqual(parsePanels(null), ALL_SHOWN)
  })

  it('shows every panel when the stored value is corrupt', () => {
    assert.deepEqual(parsePanels('{not json'), ALL_SHOWN)
    assert.deepEqual(parsePanels('"catalogue"'), ALL_SHOWN)
    assert.deepEqual(parsePanels('[false, false, false]'), ALL_SHOWN)
  })

  it('keeps the panels a musician hid', () => {
    assert.deepEqual(
      parsePanels(JSON.stringify({ catalogue: false, properties: true, patch: false })),
      {
        catalogue: false,
        properties: true,
        patch: false
      }
    )
  })

  it('shows a panel missing from what is stored, or stored as anything but a boolean', () => {
    assert.deepEqual(parsePanels(JSON.stringify({ properties: false, patch: 'no' })), {
      catalogue: true,
      properties: false,
      patch: true
    })
  })

  it('ignores a key that is not a panel', () => {
    assert.deepEqual(parsePanels(JSON.stringify({ legend: false })), ALL_SHOWN)
  })
})
