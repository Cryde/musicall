import { PLAN_INK_DARK, PLAN_INK_LIGHT } from '../constants/stagePlot.js'

/** How far an element's colour moves towards white on the dark Plan, as the proof of concept does. */
const DARK_LIGHTEN = 0.35

function toLinear(channel) {
  const value = channel / 255

  return value <= 0.04045 ? value / 12.92 : ((value + 0.055) / 1.055) ** 2.4
}

function toSrgb(linear) {
  const value = linear <= 0.0031308 ? linear * 12.92 : 1.055 * linear ** (1 / 2.4) - 0.055

  return Math.round(Math.min(1, Math.max(0, value)) * 255)
}

/**
 * The colour a picture's ink is filled with: the element's own colour, or the theme's ink when it has
 * none. On the dark Plan a colour is lightened so it still reads on the dark fill, mixed in linear
 * light as Three.js mixes it, so it matches the 3D view's ink.
 */
export function inkColour(hex, isDark) {
  if (!hex) return isDark ? PLAN_INK_DARK : PLAN_INK_LIGHT
  if (!isDark) return hex

  const channels = [1, 3, 5].map((start) => Number.parseInt(hex.slice(start, start + 2), 16))
  const mixed = channels.map((channel) =>
    toSrgb(toLinear(channel) + (1 - toLinear(channel)) * DARK_LIGHTEN)
  )

  return `#${mixed.map((channel) => channel.toString(16).padStart(2, '0')).join('')}`
}
