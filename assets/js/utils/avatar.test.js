import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { AVATAR_COLORS, getAvatarColor } from './avatar.js'

/** Relative luminance, as WCAG 2 defines it. */
function luminance(hex) {
  const [red, green, blue] = [1, 3, 5].map((start) => {
    const channel = Number.parseInt(hex.slice(start, start + 2), 16) / 255
    return channel <= 0.04045 ? channel / 12.92 : ((channel + 0.055) / 1.055) ** 2.4
  })
  return 0.2126 * red + 0.7152 * green + 0.0722 * blue
}

describe('the avatar colours', () => {
  it('all carry white initials that can be read', () => {
    for (const color of AVATAR_COLORS) {
      const contrastWithWhite = 1.05 / (luminance(color) + 0.05)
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
