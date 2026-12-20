import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import {
  elementsInRectangle,
  inPlotOrder,
  isMemberAlone,
  isSelectAllKey,
  isToggleKey,
  pressedSelection,
  rectangleBetween,
  selectedGroupId,
  selectionAfterDoubleClick,
  selectionAfterPress,
  selectionAfterRectangle,
  selectionStops,
  unitOf
} from './stagePlotSelection.js'

/** A guitarist's group of three, a mic on its own and a kit's group of two, in plot order. */
const ELEMENTS = [
  { id: 'person', icon: 'person_marker', x: 0.3, y: 0.7, group: 'guitar' },
  { id: 'mic', icon: 'vocal_mic', x: 0.5, y: 0.9 },
  { id: 'board', icon: 'pedalboard', x: 0.3, y: 0.8, group: 'guitar' },
  { id: 'kick', icon: 'kick_drum', x: 0.6, y: 0.3, group: 'kit' },
  { id: 'amp', icon: 'guitar_amp', x: 0.3, y: 0.5, group: 'guitar' },
  { id: 'snare', icon: 'snare_drum', x: 0.65, y: 0.35, group: 'kit' }
]

describe('unitOf', () => {
  it("is an element's whole group, or the element alone", () => {
    assert.deepEqual(unitOf('board', ELEMENTS), ['person', 'board', 'amp'])
    assert.deepEqual(unitOf('mic', ELEMENTS), ['mic'])
    assert.deepEqual(unitOf('gone', ELEMENTS), [])
  })
})

describe('selecting by click', () => {
  it('selects the element, or the whole group of a member', () => {
    assert.deepEqual(selectionAfterPress([], 'mic', ELEMENTS), ['mic'])
    assert.deepEqual(selectionAfterPress(['mic'], 'amp', ELEMENTS), ['person', 'board', 'amp'])
  })

  it('keeps a selection that holds the element pressed, so a drag moves them all', () => {
    const selected = ['mic', 'kick', 'snare']

    assert.equal(selectionAfterPress(selected, 'snare', ELEMENTS), selected)
    // A member selected alone stays alone under a press on it.
    assert.deepEqual(selectionAfterPress(['board'], 'board', ELEMENTS), ['board'])
  })

  it('adds with Shift or Ctrl, in plot order, and takes out what was in', () => {
    const added = selectionAfterPress(['kick', 'snare'], 'mic', ELEMENTS, true)

    assert.deepEqual(added, ['mic', 'kick', 'snare'])
    assert.deepEqual(selectionAfterPress(added, 'board', ELEMENTS, true), [
      'person',
      'mic',
      'board',
      'kick',
      'amp',
      'snare'
    ])
    assert.deepEqual(selectionAfterPress(added, 'kick', ELEMENTS, true), ['mic'])
  })
})

describe('pressedSelection', () => {
  const locked = ELEMENTS.map((element) =>
    element.id === 'snare' ? { ...element, locked: true } : element
  )
  const ids = (elements) => elements.map(({ id }) => id)

  it('moves what a plain press selects, the whole group of a member', () => {
    const pressed = pressedSelection(['mic'], 'amp', ELEMENTS, false)

    assert.deepEqual(pressed.selectedIds, ['person', 'board', 'amp'])
    assert.deepEqual(ids(pressed.moving), ['person', 'board', 'amp'])
    assert.equal(pressed.locked, false)
  })

  it('moves nothing on a toggle, and says when a locked element holds the rest', () => {
    assert.deepEqual(pressedSelection(['mic'], 'amp', ELEMENTS, true).moving, [])
    assert.equal(pressedSelection([], 'kick', locked, false).locked, true)
  })
})

describe('isToggleKey', () => {
  it('is Shift, Ctrl or Cmd', () => {
    const none = { shiftKey: false, ctrlKey: false, metaKey: false }

    assert.equal(isToggleKey(none), false)
    for (const held of ['shiftKey', 'ctrlKey', 'metaKey']) {
      assert.equal(isToggleKey({ ...none, [held]: true }), true)
    }
  })
})

describe('inPlotOrder', () => {
  it('puts ids in plot order, each once, without those gone from the plot', () => {
    assert.deepEqual(inPlotOrder(['amp', 'gone', 'mic', 'amp'], ELEMENTS), ['mic', 'amp'])
  })
})

describe('selecting by double click', () => {
  it('selects a member alone inside its group, then edits its label', () => {
    const group = ['person', 'board', 'amp']

    assert.deepEqual(selectionAfterDoubleClick(group, 'board', ELEMENTS), {
      selectedIds: ['board'],
      editLabel: false
    })
    assert.deepEqual(selectionAfterDoubleClick(['board'], 'board', ELEMENTS), {
      selectedIds: ['board'],
      editLabel: true
    })
  })

  it('edits the label of an element outside a group at once', () => {
    assert.deepEqual(selectionAfterDoubleClick(['mic', 'kick', 'snare'], 'mic', ELEMENTS), {
      selectedIds: ['mic'],
      editLabel: true
    })
  })
})

describe('selecting by rectangle', () => {
  // 10 m by 5 m, each footprint 1 m square.
  const icons = Object.fromEntries(
    ELEMENTS.map(({ icon }) => [icon, { footprint_width: 1, footprint_depth: 1 }])
  )
  const stage = { width: 10, aspect_ratio: 2 }

  it('catches the elements whose footprint lies wholly inside, a group only whole', () => {
    // Round everything, then round the amp alone, then round the mic and the kit.
    const caught = elementsInRectangle(
      { left: 0.2, top: 0.15, right: 0.75, bottom: 1 },
      ELEMENTS,
      icons,
      stage
    )

    assert.deepEqual(caught, ['person', 'mic', 'board', 'kick', 'amp', 'snare'])
    assert.deepEqual(
      elementsInRectangle({ left: 0.2, top: 0.4, right: 0.4, bottom: 0.6 }, ELEMENTS, icons, stage),
      []
    )
    assert.deepEqual(
      elementsInRectangle({ left: 0.4, top: 0.15, right: 0.75, bottom: 1 }, ELEMENTS, icons, stage),
      ['mic', 'kick', 'snare']
    )
  })

  it('leaves out an element whose footprint crosses the edge of the rectangle', () => {
    // The mic's centre is inside, half a metre from its edge on each side: its footprint is not.
    assert.deepEqual(
      elementsInRectangle(
        { left: 0.46, top: 0.82, right: 0.54, bottom: 1 },
        ELEMENTS,
        icons,
        stage
      ),
      []
    )
    assert.deepEqual(
      elementsInRectangle(
        { left: 0.44, top: 0.79, right: 0.56, bottom: 1 },
        ELEMENTS,
        icons,
        stage
      ),
      ['mic']
    )
  })

  it('spans the two points whichever way it was drawn', () => {
    assert.deepEqual(rectangleBetween({ x: 0.6, y: 0.2 }, { x: 0.1, y: 0.7 }), {
      left: 0.1,
      right: 0.6,
      top: 0.2,
      bottom: 0.7
    })
  })

  it('replaces the selection, or adds to it with Shift', () => {
    assert.deepEqual(selectionAfterRectangle(['mic'], ['kick', 'snare'], false, ELEMENTS), [
      'kick',
      'snare'
    ])
    assert.deepEqual(selectionAfterRectangle(['kick', 'snare'], ['mic'], true, ELEMENTS), [
      'mic',
      'kick',
      'snare'
    ])
  })
})

describe('what the selection is', () => {
  it('is a group when it holds all its members and nothing else', () => {
    assert.equal(selectedGroupId(['person', 'board', 'amp'], ELEMENTS), 'guitar')
    assert.equal(selectedGroupId(['person', 'board'], ELEMENTS), null)
    assert.equal(selectedGroupId(['person', 'board', 'amp', 'mic'], ELEMENTS), null)
    assert.equal(selectedGroupId(['mic'], ELEMENTS), null)
  })

  it('is a member alone when one member of a group is selected on its own', () => {
    assert.equal(isMemberAlone(['board'], ELEMENTS), true)
    assert.equal(isMemberAlone(['mic'], ELEMENTS), false)
    assert.equal(isMemberAlone(['kick', 'snare'], ELEMENTS), false)
  })
})

describe('selectionStops', () => {
  it('stops once on each group, at its first member, and on every other element', () => {
    assert.deepEqual(selectionStops(ELEMENTS), ['person', 'mic', 'kick'])
  })
})

describe('isSelectAllKey', () => {
  const key = (values) => ({
    key: 'a',
    ctrlKey: false,
    metaKey: false,
    altKey: false,
    shiftKey: false,
    ...values
  })

  it('is Ctrl or Cmd with A, and nothing else', () => {
    assert.equal(isSelectAllKey(key({ ctrlKey: true })), true)
    assert.equal(isSelectAllKey(key({ metaKey: true, key: 'A' })), true)
    assert.equal(isSelectAllKey(key({})), false)
    assert.equal(isSelectAllKey(key({ ctrlKey: true, shiftKey: true })), false)
    assert.equal(isSelectAllKey(key({ ctrlKey: true, key: 'z' })), false)
  })
})
