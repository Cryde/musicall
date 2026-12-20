import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import {
  attachmentIdentifier,
  attachmentTargetOf,
  occurrenceDateOfIdentifier
} from './chatAttachmentIdentifier.js'

/**
 * The identifier a chat attachment travels with (#1547). Run with `npm test`.
 */

const ENTRY = '3F2504E0-4F89-41D3-9A0C-0305E82C3301'

describe('attachmentIdentifier', () => {
  it('names any target by its type and lowercased id', () => {
    assert.equal(attachmentIdentifier('task', 'ABC'), 'task-abc')
  })

  it('names one date of an entry', () => {
    assert.equal(
      attachmentIdentifier('agenda', ENTRY, '2030-07-16'),
      'agenda-3f2504e0-4f89-41d3-9a0c-0305e82c3301@2030-07-16'
    )
  })

  it('names the entry alone when there is no date', () => {
    assert.equal(
      attachmentIdentifier('agenda', ENTRY),
      'agenda-3f2504e0-4f89-41d3-9a0c-0305e82c3301'
    )
  })
})

describe('attachmentTargetOf', () => {
  it('drops the date, so two dates of one entry are one target', () => {
    assert.equal(
      attachmentTargetOf('agenda-3f2504e0-4f89-41d3-9a0c-0305e82c3301@2030-07-16'),
      'agenda-3f2504e0-4f89-41d3-9a0c-0305e82c3301'
    )
  })

  it('leaves an identifier without a date as it is', () => {
    assert.equal(attachmentTargetOf('task-abc'), 'task-abc')
  })
})

describe('occurrenceDateOfIdentifier', () => {
  it('reads the date', () => {
    assert.equal(occurrenceDateOfIdentifier('agenda-abc@2030-07-16'), '2030-07-16')
  })

  it('is null without one', () => {
    assert.equal(occurrenceDateOfIdentifier('agenda-abc'), null)
  })
})
