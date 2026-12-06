import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { lazyRecord, releaseLazyRecords } from './lazyRecord.js'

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

describe('releaseLazyRecords', () => {
  function disposable(name, disposed) {
    return { name, dispose: () => disposed.push(name) }
  }

  it('disposes what every record made, and only that', () => {
    const disposed = []
    const materials = lazyRecord({
      tolex: () => disposable('tolex', disposed),
      chrome: () => disposable('chrome', disposed)
    })
    const textures = lazyRecord({ grille: () => disposable('grille', disposed) })
    materials.tolex
    textures.grille

    releaseLazyRecords()

    assert.deepEqual(disposed.sort(), ['grille', 'tolex'])
  })

  it('makes a property afresh on the read after a release', () => {
    let made = 0
    const record = lazyRecord({ tolex: () => ({ made: ++made, dispose() {} }) })
    const before = record.tolex

    releaseLazyRecords()

    assert.notEqual(record.tolex, before)
    assert.equal(record.tolex.made, 2)
  })

  it('forgets a value with nothing to dispose', () => {
    let made = 0
    const record = lazyRecord({ plain: () => ++made })
    record.plain

    releaseLazyRecords()

    assert.equal(record.plain, 2)
  })
})
