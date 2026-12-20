import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { dockListFor, placedCounts, scrollTopToShow } from './stagePlotDock.js'

const TABS = ['inputs', 'outputs', 'backline']

describe('placedCounts', () => {
  const rows = {
    inputs: [
      { element_id: 'kit', stereo: false },
      { element_id: 'kit', stereo: true },
      { element_id: 'bass', stereo: false },
      { element_id: 'kit', stereo: false }
    ],
    outputs: [{ element_id: 'kit', stereo: true }],
    backline: [
      { element_id: 'kit', quantity: 1 },
      { element_id: 'kit', quantity: 4 },
      { element_id: null, quantity: 1 },
      { element_id: 'kit', quantity: 1 }
    ]
  }

  it('counts the element input channels, a stereo row taking two, then monitor rows and lines of backline', () => {
    assert.deepEqual(placedCounts(rows, ['kit']), [
      { list: 'inputs', count: 4 },
      { list: 'outputs', count: 1 },
      { list: 'backline', count: 3 }
    ])
  })

  it('leaves out a list without a row of the element, or that the rider has no section for', () => {
    assert.deepEqual(placedCounts({ inputs: rows.inputs }, ['bass']), [
      { list: 'inputs', count: 1 }
    ])
  })

  it('counts the rows of every element placed at once', () => {
    assert.deepEqual(placedCounts(rows, ['kit', 'bass']), [
      { list: 'inputs', count: 5 },
      { list: 'outputs', count: 1 },
      { list: 'backline', count: 3 }
    ])
  })

  it('says nothing when the element has no row', () => {
    assert.deepEqual(placedCounts(rows, ['stool']), [])
    assert.deepEqual(placedCounts({}, ['kit']), [])
  })
})

describe('dockListFor', () => {
  const rows = {
    inputs: [{ element_id: 'kit' }, { element_id: null }],
    outputs: [{ element_id: 'wedge' }],
    backline: [{ element_id: 'kit' }, { element_id: 'riser' }]
  }

  it('opens the first tab holding a row of the element', () => {
    assert.equal(dockListFor(rows, ['wedge'], 'inputs', TABS), 'outputs')
    assert.equal(dockListFor(rows, ['riser'], 'outputs', TABS), 'backline')
    assert.equal(dockListFor(rows, ['kit'], 'outputs', TABS), 'inputs')
  })

  it('stays on the open tab when it holds one, even if an earlier tab does too', () => {
    assert.equal(dockListFor(rows, ['kit'], 'backline', TABS), 'backline')
  })

  it('stays on the open tab when no list holds a row of the element', () => {
    assert.equal(dockListFor(rows, ['stool'], 'outputs', TABS), 'outputs')
  })

  it('opens the first tab holding a row of any of several elements (#1536)', () => {
    assert.equal(dockListFor(rows, ['stool', 'riser'], 'inputs', TABS), 'backline')
    assert.equal(dockListFor(rows, ['riser', 'wedge'], 'inputs', TABS), 'outputs')
    assert.equal(dockListFor(rows, [], 'outputs', TABS), 'outputs')
  })

  it('skips a list the rider has no section for', () => {
    assert.equal(
      dockListFor({ backline: [{ element_id: 'kit' }] }, ['kit'], 'inputs', TABS),
      'backline'
    )
  })
})

describe('scrollTopToShow', () => {
  const view = { top: 100, bottom: 400 }

  it('leaves a row that shows already where it is', () => {
    assert.equal(scrollTopToShow({ top: 150, bottom: 180 }, view, 50), 50)
  })

  it('scrolls up just enough to show a row above the view', () => {
    assert.equal(scrollTopToShow({ top: 60, bottom: 90 }, view, 200), 160)
  })

  it('scrolls down just enough to show a row below the view', () => {
    assert.equal(scrollTopToShow({ top: 420, bottom: 450 }, view, 0), 50)
  })
})
