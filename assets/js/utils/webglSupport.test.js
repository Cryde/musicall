import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { webglProbe } from './webglSupport.js'

function canvasWith(context) {
  let asked = 0
  return {
    create: () => ({
      getContext: (kind) => {
        asked++
        assert.equal(kind, 'webgl2')
        return context
      }
    }),
    asked: () => asked
  }
}

describe('webglProbe', () => {
  it('says yes when a WebGL 2 context is given, and hands it back at once', () => {
    let lost = false
    const canvas = canvasWith({
      getExtension: (name) =>
        name === 'WEBGL_lose_context' ? { loseContext: () => (lost = true) } : null
    })

    assert.equal(webglProbe(canvas.create)(), true)
    assert.equal(lost, true)
  })

  it('says no when the browser gives no context, as with WebGL turned off', () => {
    assert.equal(webglProbe(canvasWith(null).create)(), false)
  })

  it('says no when asking throws', () => {
    const probe = webglProbe(() => {
      throw new Error('no canvas')
    })

    assert.equal(probe(), false)
  })

  it('asks the browser once, however often it is asked', () => {
    const canvas = canvasWith(null)
    const probe = webglProbe(canvas.create)

    probe()
    probe()

    assert.equal(canvas.asked(), 1)
  })
})
