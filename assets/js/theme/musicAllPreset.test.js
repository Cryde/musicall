import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { Theme } from '@primeuix/themes'
import { contrastRatio, rgbFromHex } from '../utils/contrast.testHelper.js'
import preset from './musicAllPreset.js'

/** WCAG AA: 4.5 for text, 3 for icons. */
const TEXT = 4.5
const ICON = 3
const WHITE = [255, 255, 255]
const NOTICES = ['info', 'success', 'warn', 'error']

Theme.setTheme({ preset })

describe('MusicAllPreset contrast', () => {
  for (const mode of ['light', 'dark']) {
    const page = shade('{content.background}', mode)

    for (const component of ['message', 'toast']) {
      for (const severity of NOTICES) {
        it(`reads the ${severity} ${component} in ${mode} mode`, () => {
          const notice = preset.components[component].colorScheme[mode][severity]
          assertContrast(shade(notice.color, mode), shade(notice.background, mode, page), TEXT)
          if (notice.simple) {
            assertContrast(shade(notice.simple.color, mode), page, TEXT)
          }
        })
      }
    }

    it(`reads the success button in ${mode} mode, hovered and pressed too`, () => {
      const { root, outlined, text } = preset.components.button.colorScheme[mode]
      const { success } = root
      assertContrast(shade(success.color, mode), shade(success.background, mode), TEXT)
      assertContrast(shade(success.hoverColor, mode), shade(success.hoverBackground, mode), TEXT)
      assertContrast(shade(success.activeColor, mode), shade(success.activeBackground, mode), TEXT)
      for (const variant of [outlined.success, text.success]) {
        assertContrast(shade(variant.color, mode), page, TEXT)
        assertContrast(shade(variant.color, mode), shade(variant.hoverBackground, mode, page), TEXT)
        assertContrast(
          shade(variant.color, mode),
          shade(variant.activeBackground, mode, page),
          TEXT
        )
      }
    })

    it(`shows the photo viewer's buttons over a white photo in ${mode} mode`, () => {
      const { toolbar, action } = preset.components.image
      const bar = shade(toolbar.background, mode, WHITE)
      assertContrast(shade(action.color, mode), bar, ICON)
      assertContrast(shade(action.hoverColor, mode), shade(action.hoverBackground, mode, bar), ICON)
      // The close button has the focus as soon as the photo opens.
      assertContrast(shade(action.focusRing.color, mode), bar, ICON)
    })
  }
})

function assertContrast(foreground, background, minimum) {
  const contrast = contrastRatio(foreground, background)
  assert.ok(contrast >= minimum, `${contrast.toFixed(2)} is under ${minimum}`)
}

/** What a theme value paints: references followed, and anything see-through laid over `below`. */
function shade(value, mode, below = WHITE) {
  const mixed = value.match(/^color-mix\(in srgb,\s*(\S+), transparent (\d+)%\)$/)
  if (mixed) {
    return blend(shade(mixed[1], mode), 1 - mixed[2] / 100, below)
  }
  const seeThrough = value.match(/^rgba\((\d+), ?(\d+), ?(\d+), ?([\d.]+)\)$/)
  if (seeThrough) {
    const [red, green, blue, opacity] = seeThrough.slice(1).map(Number)
    return blend([red, green, blue], opacity, below)
  }
  const reference = value.match(/^\{(.+)\}$/)
  if (reference) {
    return shade(token(reference[1], mode), mode, below)
  }
  assert.match(value, /^#[\da-f]{6}$/i, `a colour this test cannot read: ${value}`)
  return rgbFromHex(value)
}

function token(path, mode) {
  const value = Theme.getTokenValue(`colorScheme.${mode}.${path}`)
  assert.equal(typeof value, 'string', `no theme token named ${path}`)
  const perMode = value.match(/^light-dark\((.+),(.+)\)$/)
  return perMode ? perMode[mode === 'light' ? 1 : 2] : value
}

function blend(color, opacity, below) {
  return color.map((channel, index) => channel * opacity + below[index] * (1 - opacity))
}
