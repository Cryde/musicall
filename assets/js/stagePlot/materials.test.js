import assert from 'node:assert/strict'
import { afterEach, describe, it } from 'node:test'
import { beamMaterial, releaseTintedMaterials, setBeamsHazy } from './materials.js'

describe('a beam in haze (#1527)', () => {
  afterEach(() => releaseTintedMaterials())

  it('reads stronger while a hazer is placed, the beams drawn and those built after alike', () => {
    const drawn = beamMaterial('#ff0000')
    const clearAir = drawn.opacity

    setBeamsHazy(true)
    assert.ok(drawn.opacity > clearAir)
    assert.equal(beamMaterial('#00ff00').opacity, drawn.opacity)

    setBeamsHazy(false)
    assert.equal(drawn.opacity, clearAir)
  })

  it('is back in clear air in the next view, the haze forgotten with the materials', () => {
    const clearAir = beamMaterial('#ff0000').opacity
    setBeamsHazy(true)

    releaseTintedMaterials()

    assert.equal(beamMaterial('#ff0000').opacity, clearAir)
  })
})
