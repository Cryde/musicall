import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { escapeStep } from './stagePlotEscape.js'

// Stand-ins for event targets, answering `closest` as the DOM would where the key was pressed.
const onTheStage = {
  tagName: 'DIV',
  closest: (selector) => (selector === '[data-v-app]' ? {} : null)
}
const inATextField = { tagName: 'INPUT', closest: () => ({}) }
const inAnOverlay = { tagName: 'UL', closest: () => null }
const onThePage = { tagName: 'BODY', closest: () => null }

const SELECTED = { hasSelection: true, isFullScreen: true }

function press(target, editor, { key = 'Escape', defaultPrevented = false } = {}) {
  return escapeStep({ key, defaultPrevented, target }, editor)
}

describe('escapeStep', () => {
  it('deselects first, in « Plein écran » or not', () => {
    assert.equal(press(onTheStage, SELECTED), 'deselect')
    assert.equal(press(onTheStage, { hasSelection: true, isFullScreen: false }), 'deselect')
  })

  it('leaves « Plein écran » once nothing is selected', () => {
    assert.equal(
      press(onTheStage, { hasSelection: false, isFullScreen: true }),
      'leave_full_screen'
    )
  })

  it('does nothing with nothing selected outside « Plein écran »', () => {
    assert.equal(press(onTheStage, { hasSelection: false, isFullScreen: false }), null)
  })

  it('takes a key pressed with nothing focused', () => {
    assert.equal(press(onThePage, SELECTED), 'deselect')
  })

  it('stops at an overlay on the body, a row menu or a dialog', () => {
    assert.equal(press(inAnOverlay, SELECTED), null)
  })

  it('stops at a key something else took, a Select closing', () => {
    assert.equal(press(onTheStage, SELECTED, { defaultPrevented: true }), null)
  })

  it('leaves the key to a text field', () => {
    assert.equal(press(inATextField, SELECTED), null)
  })

  it('ignores every other key', () => {
    assert.equal(press(onTheStage, SELECTED, { key: 'Enter' }), null)
  })
})
