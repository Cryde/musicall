import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { overlayAbove } from './overlayAbove.js'

const WINDOW = { windowWidth: 1000, windowHeight: 800 }
const PICKER = { width: 340, height: 50 }
const buttonAt = (left, top) => ({ top, left, width: 32 })

describe('overlayAbove', () => {
  it('sits over the button, centred on it', () => {
    assert.deepEqual(overlayAbove({ anchor: buttonAt(500, 400), ...PICKER, ...WINDOW }), {
      left: 346,
      bottom: 406
    })
  })

  it('stays in the window on both sides', () => {
    assert.equal(overlayAbove({ anchor: buttonAt(20, 400), ...PICKER, ...WINDOW }).left, 8)
    assert.equal(overlayAbove({ anchor: buttonAt(960, 400), ...PICKER, ...WINDOW }).left, 652)
  })

  it('has no place where the top of the window would cut it', () => {
    assert.notEqual(overlayAbove({ anchor: buttonAt(500, 64), ...PICKER, ...WINDOW }), null)
    assert.equal(overlayAbove({ anchor: buttonAt(500, 63), ...PICKER, ...WINDOW }), null)
  })
})
