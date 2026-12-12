import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { greyAlphaPam } from './cwebp.js'

describe('greyAlphaPam', () => {
  it('announces the size and two channels, the grey and its alpha, then carries the pixels as they are', () => {
    const pixels = Buffer.from([0, 0, 128, 255, 255, 64])

    const pam = greyAlphaPam(3, 1, pixels)

    const header = 'P7\nWIDTH 3\nHEIGHT 1\nDEPTH 2\nMAXVAL 255\nTUPLTYPE GRAYSCALE_ALPHA\nENDHDR\n'
    assert.equal(pam.toString('latin1', 0, header.length), header)
    assert.deepEqual(pam.subarray(header.length), pixels)
  })
})
