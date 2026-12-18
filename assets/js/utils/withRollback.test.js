import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { withRollback } from './withRollback.js'

/**
 * createStageScene() builds through this (#1495): a scene failing after its renderer used to leave
 * the WebGL context, the ResizeObserver and the camera's key listener to the garbage collector.
 * Run with `npm test`.
 */
describe('withRollback', () => {
  it('returns what the build returns and releases nothing', () => {
    const released = []

    const built = withRollback((onRollback) => {
      onRollback(() => released.push('renderer'))
      return 'scene'
    })

    assert.equal(built, 'scene')
    assert.deepEqual(released, [])
  })

  it('releases what was taken before the failure, the last first, then throws the error again', () => {
    const released = []
    const failure = new Error('no shader')

    assert.throws(
      () =>
        withRollback((onRollback) => {
          onRollback(() => released.push('renderer'))
          onRollback(() => released.push('observer'))
          throw failure
        }),
      (error) => error === failure
    )
    assert.deepEqual(released, ['observer', 'renderer'])
  })

  it('runs every release when one throws, and keeps the first error', () => {
    const released = []
    const failure = new Error('no shader')

    assert.throws(
      () =>
        withRollback((onRollback) => {
          onRollback(() => released.push('renderer'))
          onRollback(() => {
            throw new Error('already gone')
          })
          throw failure
        }),
      (error) => error === failure
    )
    assert.deepEqual(released, ['renderer'])
  })
})
