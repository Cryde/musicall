import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import {
  changedRows,
  choiceOptions,
  hasProps,
  inchesIn,
  modelValues,
  propertyLabels,
  propertyRows,
  propertyValues,
  propsUnder,
  rowLabel,
  sortedProps,
  storedProps,
  withProperty
} from './properties.js'

// A kick drum's properties, as TechRiderStagePlotIcon::properties() serves them for each version.
const inches = (name, part, value, [min, max]) => ({
  name,
  part,
  kind: 'number',
  default: value,
  unit: 'inch',
  min,
  max,
  step: 0.5
})
const FINISH = {
  name: 'finish',
  part: null,
  kind: 'choice',
  default: null,
  values: ['black', 'white', 'silver', 'red', 'blue', 'green', 'natural_wood', 'dark_wood']
}
const TYPE = {
  name: 'type',
  part: null,
  kind: 'choice',
  default: 'crash',
  values: ['crash', 'ride', 'china', 'splash']
}
const KICK = [inches('diameter', null, 22, [16, 28]), inches('depth', null, 18, [10, 24])]
const ONE_TOM = [
  ...KICK,
  inches('tom_1_diameter', 'tom_1', 12, [6, 16]),
  inches('tom_1_depth', 'tom_1', 8, [5, 14]),
  FINISH
]
const TWO_TOMS = [
  ...KICK,
  inches('tom_1_diameter', 'tom_1', 10, [6, 16]),
  inches('tom_1_depth', 'tom_1', 7, [5, 14]),
  inches('tom_2_diameter', 'tom_2', 12, [6, 16]),
  inches('tom_2_depth', 'tom_2', 8, [5, 14]),
  FINISH
]
const CYMBAL = [TYPE, inches('diameter', null, 18, [6, 24])]

/** Echoes each key, so a label shows which key it was made from. */
const t = (key, params) => (params ? `${key} ${JSON.stringify(params)}` : key)

describe("an element's properties (#1537)", () => {
  it('reads every value, its own or else its default', () => {
    assert.deepEqual(propertyValues(ONE_TOM, { depth: 16, finish: 'black' }), {
      diameter: 22,
      depth: 16,
      tom_1_diameter: 12,
      tom_1_depth: 8,
      finish: 'black'
    })
    assert.deepEqual(propertyValues(CYMBAL, undefined), { type: 'crash', diameter: 18 })
    assert.deepEqual(propertyValues(undefined, { diameter: 20 }), {})
  })

  it('stores only what differs from a default, a value set back to it removed', () => {
    const black = withProperty(ONE_TOM, {}, 'finish', 'black')
    const deeper = withProperty(ONE_TOM, black, 'depth', 20)

    assert.deepEqual(deeper, { finish: 'black', depth: 20 })
    assert.deepEqual(withProperty(ONE_TOM, deeper, 'depth', 18), { finish: 'black' })
    assert.deepEqual(withProperty(ONE_TOM, deeper, 'finish', null), { depth: 20 })
    assert.deepEqual(withProperty(CYMBAL, { type: 'china' }, 'type', 'crash'), {})
  })

  it('writes them sorted by name, so a model is keyed once whatever order they were set in', () => {
    const red = withProperty(ONE_TOM, { tom_1_depth: 6 }, 'finish', 'red')

    assert.deepEqual(Object.keys(withProperty(ONE_TOM, red, 'depth', 20)), [
      'depth',
      'finish',
      'tom_1_depth'
    ])
    assert.deepEqual(Object.keys(propsUnder(ONE_TOM, { finish: 'red', depth: 20 })), [
      'depth',
      'finish'
    ])
  })

  it('drops what a new version does not have: a kick down to one tom loses its second', () => {
    const twoToms = { diameter: 20, tom_1_diameter: 8, tom_2_diameter: 13, tom_2_depth: 9 }

    assert.deepEqual(propsUnder(ONE_TOM, twoToms), { diameter: 20, tom_1_diameter: 8 })
    // Its first tom at the new version's own default reads as that default, so it is not stored.
    assert.deepEqual(propsUnder(ONE_TOM, { tom_1_diameter: 12 }), {})
    assert.deepEqual(propsUnder(KICK, twoToms), { diameter: 20 })
    assert.deepEqual(propsUnder(undefined, twoToms), {})
  })

  it('reads a map PHP gave back as an empty list as an empty map', () => {
    for (const props of [[], null, undefined, 'black']) {
      assert.deepEqual(storedProps(props), {})
      assert.equal(hasProps(props), false)
    }
    assert.equal(hasProps({ finish: 'black' }), true)
  })

  it('writes the properties in one order whatever order they were set in', () => {
    assert.deepEqual(Object.keys(sortedProps({ tom_1_depth: 6, finish: 'red', depth: 20 })), [
      'depth',
      'finish',
      'tom_1_depth'
    ])
  })

  it("reads a model's values in 3D from the catalogue's mirror, its version's own", () => {
    assert.deepEqual(modelValues('kick_drum', 'two_toms', { tom_2_depth: 9 }), {
      diameter: 22,
      depth: 18,
      tom_1_diameter: 10,
      tom_1_depth: 7,
      tom_2_diameter: 12,
      tom_2_depth: 9,
      finish: null
    })
    assert.deepEqual(modelValues('kick_drum', 'rack_io_4u', {}), {
      diameter: 22,
      depth: 18,
      finish: null
    })
    assert.deepEqual(modelValues('cymbal_boom', null, []), { type: 'ride', diameter: 20 })
  })

  it('writes inches with the decimal of the language', () => {
    assert.equal(inchesIn('fr')(5.5), '5,5"')
    assert.equal(inchesIn('en')(5.5), '5.5"')
    assert.equal(inchesIn('fr')(22), '22"')
  })
})

describe('the rows « Propriétés » shows (#1537)', () => {
  it("puts each drum's diameter and depth side by side, then the finish", () => {
    assert.deepEqual(
      propertyRows(TWO_TOMS).map((row) =>
        row.kind === 'size'
          ? [row.part, row.properties.map((property) => property.name)]
          : [row.property.name]
      ),
      [
        [null, ['diameter', 'depth']],
        ['tom_1', ['tom_1_diameter', 'tom_1_depth']],
        ['tom_2', ['tom_2_diameter', 'tom_2_depth']],
        ['finish']
      ]
    )
  })

  it("shows a cymbal's type, then its diameter", () => {
    assert.deepEqual(
      propertyRows(CYMBAL).map((row) => row.kind),
      ['choice', 'size']
    )
  })

  it('summarises only the rows holding a value away from its default', () => {
    assert.deepEqual(
      changedRows(TWO_TOMS, { tom_2_depth: 9, finish: 'black' }).map(
        (row) => row.part ?? row.property.name
      ),
      ['tom_2', 'finish']
    )
    assert.deepEqual(changedRows(TWO_TOMS, []), [])
  })

  it('does not summarise a default sent anyway', () => {
    assert.deepEqual(changedRows(CYMBAL, { type: 'crash', diameter: 18 }), [])
  })

  it('names a row by its part, the element own by its slug, a number by its measure', () => {
    const labels = propertyLabels(t, { slug: 'kick_drum', label: 'Grosse caisse' })
    const [own, tom, finish] = propertyRows(ONE_TOM)

    assert.equal(rowLabel(own, labels), 'band_space_tech_rider.inspector.properties.kick_drum')
    assert.equal(rowLabel(tom, labels), 'band_space_tech_rider.inspector.properties.tom_1')
    assert.equal(rowLabel(finish, labels), 'band_space_tech_rider.finish.title')
    assert.equal(
      labels.measure(tom.properties[1]),
      'band_space_tech_rider.inspector.properties.depth'
    )
  })

  it('names the sizes of an entry « Propriétés » has no word for by its catalogue label', () => {
    const [own] = propertyRows(KICK)

    assert.equal(rowLabel(own, propertyLabels(t, { slug: 'congas', label: 'Congas' })), 'Congas')
  })

  it("offers « D'origine » first for a finish, and a cymbal its types only", () => {
    const labels = propertyLabels(t, { slug: 'snare_drum', label: 'Caisse claire' })

    assert.deepEqual(choiceOptions(FINISH, labels).slice(0, 2), [
      { value: null, label: 'band_space_tech_rider.finish.none' },
      { value: 'black', label: 'band_space_tech_rider.finish.black' }
    ])
    assert.deepEqual(
      choiceOptions(TYPE, propertyLabels(t, { slug: 'cymbal_boom' })).map((option) => option.label),
      [
        'band_space_tech_rider.inspector.properties.crash',
        'band_space_tech_rider.inspector.properties.ride',
        'band_space_tech_rider.inspector.properties.china',
        'band_space_tech_rider.inspector.properties.splash'
      ]
    )
  })

  it('shows a value this build does not name as stored', () => {
    const labels = propertyLabels(t, { slug: 'snare_drum' })

    assert.equal(labels.value(FINISH, 'gold_sparkle'), 'gold_sparkle')
    assert.equal(labels.measure(inches('width', null, 4, [2, 6])), 'width')
  })
})
