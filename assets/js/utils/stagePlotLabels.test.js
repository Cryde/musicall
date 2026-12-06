import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { declutterLabels, estimateLabelSize, labelBox, labelSides } from './stagePlotLabels.js'

const BOUNDS = { width: 100, height: 100 }
const GAP = 1

/** A label on an element 10 units square, with a label 20 wide and 5 high. */
function label(id, centre, area = 1) {
  return { id, centre, halfExtent: { x: 5, y: 5 }, area, size: { width: 20, height: 5 } }
}

describe('estimateLabelSize', () => {
  it('measures a label by its characters and its font size', () => {
    assert.deepEqual(estimateLabelSize('Basse', 10), { width: 30, height: 12.5 })
  })

  it('adds the padding on both sides', () => {
    assert.equal(estimateLabelSize('Basse', 10, 4).width, 38)
  })

  it('counts an accented letter once', () => {
    assert.equal(estimateLabelSize('Clé', 10).width, estimateLabelSize('Cle', 10).width)
  })
})

describe('labelBox', () => {
  const centre = { x: 50, y: 50 }
  const halfExtent = { x: 5, y: 5 }
  const size = { width: 20, height: 5 }

  it('hangs a label below its element, centred on it', () => {
    assert.deepEqual(labelBox('below', centre, halfExtent, size, GAP), {
      left: 40,
      top: 56,
      right: 60,
      bottom: 61
    })
  })

  it('hangs a label above its element', () => {
    assert.deepEqual(labelBox('above', centre, halfExtent, size, GAP), {
      left: 40,
      top: 39,
      right: 60,
      bottom: 44
    })
  })

  it('hangs a label right and left of its element, centred on its height', () => {
    assert.deepEqual(labelBox('right', centre, halfExtent, size, GAP), {
      left: 56,
      top: 47.5,
      right: 76,
      bottom: 52.5
    })
    assert.deepEqual(labelBox('left', centre, halfExtent, size, GAP), {
      left: 24,
      top: 47.5,
      right: 44,
      bottom: 52.5
    })
  })
})

describe('declutterLabels', () => {
  it('puts a label with room below', () => {
    assert.deepEqual(declutterLabels([label('a', { x: 50, y: 50 })], BOUNDS, { gap: GAP }), {
      a: 'below'
    })
  })

  it('tries above, then right, then left, when the sides before are taken', () => {
    const spot = { x: 50, y: 50 }
    const labels = ['a', 'b', 'c', 'd'].map((id) => label(id, spot))

    assert.deepEqual(declutterLabels(labels, BOUNDS, { gap: GAP }), {
      a: 'below',
      b: 'above',
      c: 'right',
      d: 'left'
    })
  })

  it('stays below when no side is free', () => {
    const spot = { x: 50, y: 50 }
    const labels = ['a', 'b', 'c', 'd', 'e'].map((id) => label(id, spot))

    assert.equal(declutterLabels(labels, BOUNDS, { gap: GAP }).e, 'below')
  })

  it('places the bigger element first', () => {
    const spot = { x: 50, y: 50 }
    const labels = [label('wedge', spot, 1), label('riser', spot, 6)]

    assert.deepEqual(declutterLabels(labels, BOUNDS, { gap: GAP }), {
      riser: 'below',
      wedge: 'above'
    })
  })

  it('places the selected element before any bigger one', () => {
    const spot = { x: 50, y: 50 }
    const labels = [label('wedge', spot, 1), label('riser', spot, 6)]

    assert.deepEqual(declutterLabels(labels, BOUNDS, { gap: GAP, selectedId: 'wedge' }), {
      wedge: 'below',
      riser: 'above'
    })
  })

  it('keeps the order of the plot between two of the same size', () => {
    const spot = { x: 50, y: 50 }

    assert.deepEqual(declutterLabels([label('b', spot), label('a', spot)], BOUNDS, { gap: GAP }), {
      b: 'below',
      a: 'above'
    })
  })

  it('moves a label that would fall off the stage', () => {
    assert.deepEqual(declutterLabels([label('a', { x: 50, y: 95 })], BOUNDS, { gap: GAP }), {
      a: 'above'
    })
  })

  it('moves a label that would fall off the side of the stage', () => {
    const labels = [label('a', { x: 8, y: 95 })]

    assert.deepEqual(declutterLabels(labels, BOUNDS, { gap: GAP }), { a: 'right' })
  })
})

describe('labelSides', () => {
  const icons = { drum_kit: { slug: 'drum_kit', footprint_width: 1.8, footprint_depth: 1.6 } }
  const stage = { width: 8, aspect_ratio: 1.4 }
  const printed = { width: 182, fontSize: 2.1, gap: 0.8 }

  it('lays the labels out at the size it is given, in metres turned into that unit', () => {
    // Two kits 0.8 m apart: their long labels would cover each other below, on paper.
    const elements = [
      { id: 'a', icon: 'drum_kit', x: 0.4, y: 0.5, rotation: 0, label: 'Batterie principale' },
      { id: 'b', icon: 'drum_kit', x: 0.5, y: 0.5, rotation: 0, label: 'Batterie principale' }
    ]

    assert.deepEqual(labelSides(elements, icons, stage, printed), { a: 'below', b: 'above' })
  })

  it('leaves room when the same plot is drawn wider apart', () => {
    const elements = [
      { id: 'a', icon: 'drum_kit', x: 0.2, y: 0.5, rotation: 0, label: 'Batterie' },
      { id: 'b', icon: 'drum_kit', x: 0.6, y: 0.5, rotation: 0, label: 'Batterie' }
    ]

    assert.deepEqual(labelSides(elements, icons, stage, printed), { a: 'below', b: 'below' })
  })

  it('keeps a label off the audience bar along the front', () => {
    // Below, the kit's label would end 1.8 mm from the front, on the 5 mm bar.
    const elements = [
      { id: 'a', icon: 'drum_kit', x: 0.5, y: 0.82, rotation: 0, label: 'Batterie' }
    ]

    assert.deepEqual(labelSides(elements, icons, stage, printed), { a: 'below' })
    assert.deepEqual(labelSides(elements, icons, stage, { ...printed, frontBar: 5 }), {
      a: 'above'
    })
  })

  it('skips an element with no label', () => {
    const elements = [
      { id: 'a', icon: 'drum_kit', x: 0.5, y: 0.5, label: '  ' },
      { id: 'b', icon: 'drum_kit', x: 0.5, y: 0.5 }
    ]

    assert.deepEqual(labelSides(elements, icons, stage, printed), {})
  })
})
