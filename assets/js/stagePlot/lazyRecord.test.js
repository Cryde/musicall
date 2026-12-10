import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { lazyRecord } from './lazyRecord.js'

describe('lazyRecord', () => {
  it('makes nothing until a property is read', () => {
    let made = 0
    const record = lazyRecord({ plastic: () => ++made })

    assert.equal(made, 0)
    assert.deepEqual(Object.keys(record), ['plastic'])
  })

  it('makes each property once, on its first read, and keeps it', () => {
    const calls = []
    const record = lazyRecord({
      plastic: () => {
        calls.push('plastic')
        return { name: 'plastic' }
      },
      chrome: () => {
        calls.push('chrome')
        return { name: 'chrome' }
      }
    })

    const first = record.plastic
    assert.equal(record.plastic, first)
    assert.deepEqual(calls, ['plastic'])
  })
})
