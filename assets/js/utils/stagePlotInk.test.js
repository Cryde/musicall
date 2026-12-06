import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { PLAN_INK_DARK, PLAN_INK_LIGHT } from '../constants/stagePlot.js'
import { inkColour } from './stagePlotInk.js'

describe('inkColour', () => {
  it("inks an element with no colour in the theme's ink", () => {
    assert.equal(inkColour(null, false), PLAN_INK_LIGHT)
    assert.equal(inkColour(null, true), PLAN_INK_DARK)
  })

  it('inks a coloured element in its own colour on the light Plan', () => {
    assert.equal(inkColour('#e53935', false), '#e53935')
  })

  it('lightens a colour on the dark Plan', () => {
    assert.equal(inkColour('#000000', true), '#a0a0a0')
    assert.equal(inkColour('#ffffff', true), '#ffffff')
  })

  it('keeps the hue while it lightens', () => {
    const [red, green, blue] = [1, 3, 5].map((start) =>
      Number.parseInt(inkColour('#e53935', true).slice(start, start + 2), 16)
    )

    assert.ok(red > 0xe5)
    assert.ok(green > 0x39 && green < red)
    assert.ok(blue > 0x35 && blue < red)
  })
})
