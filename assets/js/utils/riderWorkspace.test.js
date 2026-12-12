import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import {
  aggregateSaveStatus,
  copySourceRiders,
  isRepeatedSection,
  neighbourAfterRemoval,
  selectableItemId
} from './riderWorkspace.js'

/**
 * The tech rider workspace shows one section at a time and one status for the whole rider (#1091).
 * These pin the status a user reads and the section they land on after each action.
 *
 * Run with `npm test`.
 */

describe('aggregateSaveStatus', () => {
  it('reads as saved when nothing was edited yet', () => {
    assert.equal(aggregateSaveStatus([]), 'saved')
  })

  it('reads as saving while anything is not confirmed', () => {
    assert.equal(aggregateSaveStatus(['saved', 'pending']), 'saving')
    assert.equal(aggregateSaveStatus(['saving', 'saved']), 'saving')
  })

  it('puts an error first, whatever else is going on', () => {
    assert.equal(aggregateSaveStatus(['saving', 'error', 'saved']), 'error')
  })

  it('reads as saved once every section is', () => {
    assert.equal(aggregateSaveStatus(['saved', 'saved']), 'saved')
  })
})

describe('selectableItemId', () => {
  it('keeps the section asked for', () => {
    assert.equal(selectableItemId(['a', 'b'], 'b'), 'b')
  })

  it('falls back to the first section for an unknown or missing id', () => {
    assert.equal(selectableItemId(['a', 'b'], 'gone'), 'a')
    assert.equal(selectableItemId(['a', 'b'], undefined), 'a')
  })

  it('selects nothing in a rider without sections', () => {
    assert.equal(selectableItemId([], 'a'), null)
  })
})

describe('neighbourAfterRemoval', () => {
  it('moves to the next section', () => {
    assert.equal(neighbourAfterRemoval(['a', 'b', 'c'], 'b'), 'c')
  })

  it('moves to the previous one when the last is removed', () => {
    assert.equal(neighbourAfterRemoval(['a', 'b', 'c'], 'c'), 'b')
  })

  it('selects nothing once the only section is gone', () => {
    assert.equal(neighbourAfterRemoval(['a'], 'a'), null)
  })
})

describe('isRepeatedSection', () => {
  it('flags a second contacts section', () => {
    assert.equal(isRepeatedSection('contacts', ['text', 'contacts']), true)
  })

  it('leaves a first contacts section alone', () => {
    assert.equal(isRepeatedSection('contacts', ['text']), false)
  })

  it('never flags another type, however many the rider holds', () => {
    assert.equal(isRepeatedSection('patch_list', ['patch_list', 'contacts']), false)
  })
})

describe('copySourceRiders', () => {
  const rider = (id, itemCount) => ({ id, item_count: itemCount })

  it('offers every other rider holding a section, the archive included', () => {
    assert.deepEqual(copySourceRiders([rider('a', 3), rider('b', 1)], [rider('c', 2)], 'a'), {
      live: [rider('b', 1)],
      archived: [rider('c', 2)]
    })
  })

  it('leaves out a rider with nothing to copy', () => {
    assert.deepEqual(copySourceRiders([rider('a', 3), rider('b', 0)], [rider('c', 0)], 'a'), {
      live: [],
      archived: []
    })
  })

  it('offers the current rider from no list, live or archived', () => {
    assert.deepEqual(copySourceRiders([rider('b', 1)], [rider('a', 2)], 'a'), {
      live: [rider('b', 1)],
      archived: []
    })
  })
})
