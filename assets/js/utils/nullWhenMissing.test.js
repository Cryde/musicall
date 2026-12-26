import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { nullWhenMissing } from './nullWhenMissing.js'

const refusedWith = (status) => Promise.reject(Object.assign(new Error(), { response: { status } }))

describe('nullWhenMissing', () => {
  it('gives the answer', async () => {
    assert.deepEqual(await nullWhenMissing(Promise.resolve({ id: 'a' })), { id: 'a' })
  })

  it('reads a 404 as nothing there', async () => {
    assert.equal(await nullWhenMissing(refusedWith(404)), null)
  })

  it('leaves any other failure a failure', async () => {
    await assert.rejects(nullWhenMissing(refusedWith(500)))
    await assert.rejects(nullWhenMissing(Promise.reject(new Error('Network Error'))))
  })
})
