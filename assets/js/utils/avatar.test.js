import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { AVATAR_COLORS, getAvatarColor } from './avatar.js'
import { contrastRatio, rgbFromHex } from './contrast.testHelper.js'

const WHITE = [255, 255, 255]

describe('the avatar colours', () => {
  it('all carry white initials that can be read', () => {
    for (const color of AVATAR_COLORS) {
      const contrastWithWhite = contrastRatio(rgbFromHex(color), WHITE)
      assert.ok(contrastWithWhite >= 4.5, `${color}: ${contrastWithWhite.toFixed(2)}`)
    }
  })

  it('stay the same for the same person, whatever the case of their username', () => {
    assert.equal(getAvatarColor('Rex46'), getAvatarColor('rex46'))
  })

  it('tell people apart', () => {
    assert.notEqual(getAvatarColor('rex46'), getAvatarColor('user_base'))
  })
})
