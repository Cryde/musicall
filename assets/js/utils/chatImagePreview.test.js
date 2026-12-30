import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { isReducedPhoto } from './chatImagePreview.js'

describe('isReducedPhoto', () => {
  it('is true of the small version of a photo, upright or not', () => {
    assert.equal(isReducedPhoto({ naturalWidth: 640, naturalHeight: 427 }), true)
    assert.equal(isReducedPhoto({ naturalWidth: 360, naturalHeight: 640 }), true)
  })

  it('is false of a photo or a GIF of another size, shown as it was stored', () => {
    assert.equal(isReducedPhoto({ naturalWidth: 320, naturalHeight: 240 }), false)
    assert.equal(isReducedPhoto({ naturalWidth: 800, naturalHeight: 640 }), false)
  })
})
