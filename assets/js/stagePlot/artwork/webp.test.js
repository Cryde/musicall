import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { withoutColourProfile } from './webp.js'

const ALPHA_FLAG = 0x10
const PROFILE_FLAG = 0x20

function chunk(type, payload) {
  const size = Buffer.alloc(4)
  size.writeUInt32LE(payload.length)
  const padding = Buffer.alloc(payload.length % 2)
  return Buffer.concat([Buffer.from(type, 'latin1'), size, payload, padding])
}

function webp(...chunks) {
  const body = Buffer.concat([Buffer.from('WEBP', 'latin1'), ...chunks])
  const size = Buffer.alloc(4)
  size.writeUInt32LE(body.length)
  return Buffer.concat([Buffer.from('RIFF', 'latin1'), size, body])
}

/** The extended header: its flags, then the canvas size, which these tests leave at zero. */
function vp8x(flags) {
  return chunk('VP8X', Buffer.from([flags, 0, 0, 0, 0, 0, 0, 0, 0, 0]))
}

// Odd sizes, so the padding byte after each payload is exercised.
const alpha = chunk('ALPH', Buffer.from([1, 2, 3]))
const image = chunk('VP8 ', Buffer.from([4, 5, 6, 7, 8]))
const tagged = webp(
  vp8x(PROFILE_FLAG | ALPHA_FLAG),
  chunk('ICCP', Buffer.alloc(455, 9)),
  alpha,
  image
)

describe('withoutColourProfile', () => {
  it('drops the ICC profile and the flag announcing it, and keeps every other chunk', () => {
    assert.deepEqual(withoutColourProfile(tagged), webp(vp8x(ALPHA_FLAG), alpha, image))
  })

  it('gives the RIFF header the size of what is left', () => {
    const stripped = withoutColourProfile(tagged)

    assert.equal(stripped.readUInt32LE(4), stripped.length - 8)
    assert.equal(tagged.length - stripped.length, 8 + 456)
  })

  it('leaves a WebP with no profile as it is', () => {
    const untagged = webp(vp8x(ALPHA_FLAG), alpha, image)

    assert.deepEqual(withoutColourProfile(untagged), untagged)
  })
})
