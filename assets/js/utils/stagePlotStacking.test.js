import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { carriersOf, drawingLevels } from './stagePlotStacking.js'

function item(id, values = {}) {
  return {
    id,
    centre: { x: 4, y: 1.5 },
    size: { width: 0.32, depth: 0.28 },
    rotation: 0,
    isFloor: false,
    top: null,
    ...values
  }
}

const table = (id, values = {}) =>
  item(id, { size: { width: 1.2, depth: 0.6 }, top: 0.75, ...values })
const rack = (id, values = {}) =>
  item(id, { size: { width: 0.56, depth: 0.52 }, top: 0.71, ...values })
const riser = (id, values = {}) =>
  item(id, { size: { width: 2, depth: 2 }, isFloor: true, ...values })

describe('carriersOf', () => {
  it('finds the tops under an element smaller than them', () => {
    const items = [table('table'), rack('rack'), item('laptop')]

    assert.deepEqual(
      carriersOf(items[2], items).map(({ id }) => id),
      ['table', 'rack']
    )
  })

  it('finds no top under a floor element', () => {
    const rug = riser('rug', { size: { width: 0.3, depth: 0.3 } })

    assert.deepEqual(carriersOf(rug, [table('table'), rug]), [])
  })

  it('finds nothing under an element on something that carries nothing', () => {
    const items = [item('kit', { size: { width: 2, depth: 1.8 } }), item('laptop')]

    assert.deepEqual(carriersOf(items[1], items), [])
  })
})

describe('drawingLevels', () => {
  it('draws a floor element first, and anything on nothing above it', () => {
    assert.deepEqual(drawingLevels([item('mic'), riser('riser')]), { mic: 1, riser: 0 })
  })

  it('draws a laptop placed before its table over the table', () => {
    assert.deepEqual(drawingLevels([item('laptop'), table('table')]), { laptop: 2, table: 1 })
  })

  it('draws each step of a pile over the one under it', () => {
    const levels = drawingLevels([
      item('laptop', { centre: { x: 4.1, y: 1.5 } }),
      rack('rack'),
      table('table'),
      riser('riser')
    ])

    assert.deepEqual(levels, { laptop: 3, rack: 2, table: 1, riser: 0 })
  })

  it('leaves an element bigger than the table, or with its centre off it, in placing order', () => {
    const levels = drawingLevels([
      item('kit', { size: { width: 2, depth: 1.8 } }),
      item('laptop', { centre: { x: 4.7, y: 1.5 } }),
      table('table')
    ])

    assert.deepEqual(levels, { kit: 1, laptop: 1, table: 1 })
  })
})
