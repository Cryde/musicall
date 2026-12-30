/** The [red, green, blue] of a `#rrggbb` colour. */
export function rgbFromHex(hex) {
  return hex.match(/[\da-f]{2}/gi).map((channel) => Number.parseInt(channel, 16))
}

/** The WCAG 2 contrast between two [red, green, blue] colours, in either order. */
export function contrastRatio(oneColor, otherColor) {
  const [darker, lighter] = [luminance(oneColor), luminance(otherColor)].sort((a, b) => a - b)
  return (lighter + 0.05) / (darker + 0.05)
}

function luminance(color) {
  const [red, green, blue] = color.map((channel) => {
    const value = channel / 255
    return value <= 0.04045 ? value / 12.92 : ((value + 0.055) / 1.055) ** 2.4
  })
  return 0.2126 * red + 0.7152 * green + 0.0722 * blue
}
