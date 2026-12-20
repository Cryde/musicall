import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { ICON_VARIANTS } from './catalogue.js'
import { choicesIn, drawnVariant, modelName, modelOf, variantFrom, variantsOf } from './variants.js'

const KICK = ICON_VARIANTS.kick_drum

const ICONS = {
  kick_drum: {
    slug: 'kick_drum',
    label: 'Grosse caisse',
    image_url: '/kick_drum.webp',
    footprint_depth: 0.87,
    is_floor: false,
    variants: [
      {
        value: 'double_pedal',
        label: 'Grosse caisse, double pédale',
        image_url: '/kick_drum.double_pedal.webp',
        footprint_depth: 0.9
      }
    ]
  },
  snare_drum: { slug: 'snare_drum', label: 'Caisse claire', variants: null }
}

describe('the variants of a catalogue entry (#1528)', () => {
  // TechRiderStagePlotIcon::variants() lists the same names in the same order.
  it("names a kick drum's variants from its pedal and its toms, the default left out", () => {
    assert.deepEqual(variantsOf(KICK), [
      'one_tom',
      'two_toms',
      'double_pedal',
      'double_pedal_one_tom',
      'double_pedal_two_toms'
    ])
  })

  it("names a rack's heights and gear's stand from their one choice (#1539)", () => {
    assert.deepEqual(variantsOf(ICON_VARIANTS.io_rack), ['2u', '4u', '6u', '8u'])
    for (const slug of ['sampler', 'drum_machine', 'dj_controller', 'synth', 'keyboard']) {
      assert.deepEqual(variantsOf(ICON_VARIANTS[slug]), ['no_stand'], slug)
    }
    assert.deepEqual(choicesIn(ICON_VARIANTS.io_rack, null), { rack_size: '12u' })
    assert.deepEqual(choicesIn(ICON_VARIANTS.synth, 'no_stand'), { support: 'no_stand' })
  })

  it('makes no variant of every default', () => {
    assert.equal(variantFrom(KICK, {}), null)
    assert.equal(variantFrom(KICK, { pedal: 'single_pedal', toms: 'no_tom' }), null)
    assert.equal(variantFrom(KICK, { toms: 'one_tom' }), 'one_tom')
    assert.equal(
      variantFrom(KICK, { pedal: 'double_pedal', toms: 'two_toms' }),
      'double_pedal_two_toms'
    )
  })

  it('reads the choices back from a variant, every default for none or an unknown one', () => {
    assert.deepEqual(choicesIn(KICK, 'double_pedal_two_toms'), {
      pedal: 'double_pedal',
      toms: 'two_toms'
    })
    assert.deepEqual(choicesIn(KICK, 'one_tom'), { pedal: 'single_pedal', toms: 'one_tom' })
    for (const variant of [null, undefined, 'rack_io_4u']) {
      assert.deepEqual(choicesIn(KICK, variant), { pedal: 'single_pedal', toms: 'no_tom' })
    }
  })

  it('files a variant under its slug followed by its name', () => {
    assert.equal(modelName('kick_drum'), 'kick_drum')
    assert.equal(modelName('kick_drum', 'one_tom'), 'kick_drum.one_tom')
  })

  it("draws an element from its variant's pictures and size over its entry", () => {
    const element = { icon: 'kick_drum', variant: 'double_pedal' }

    assert.deepEqual(modelOf(element, ICONS), {
      slug: 'kick_drum',
      label: 'Grosse caisse, double pédale',
      image_url: '/kick_drum.double_pedal.webp',
      footprint_depth: 0.9,
      is_floor: false,
      variants: ICONS.kick_drum.variants
    })
    assert.equal(drawnVariant(element, ICONS), 'double_pedal')
  })

  it('hands back the same entry for each element of a variant', () => {
    const one = modelOf({ icon: 'kick_drum', variant: 'double_pedal' }, ICONS)

    assert.equal(modelOf({ icon: 'kick_drum', variant: 'double_pedal' }, ICONS), one)
  })

  it('draws the default model for no variant, or one the catalogue does not list', () => {
    for (const element of [
      { icon: 'kick_drum' },
      { icon: 'kick_drum', variant: 'two_toms' },
      { icon: 'snare_drum', variant: 'double_pedal' }
    ]) {
      assert.equal(modelOf(element, ICONS), ICONS[element.icon])
      assert.equal(drawnVariant(element, ICONS), null)
    }
  })
})
