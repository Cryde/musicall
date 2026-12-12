import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { createEditHistory, HISTORY_LIMIT, historyShortcut } from './editHistory.js'

/**
 * The stage plot's undo and redo (#1483): the order steps come back in, what a new edit throws
 * away, and how a toast knows its step is still the current one.
 */

function historyOf(...snapshots) {
  const history = createEditHistory()
  history.reset(snapshots[0])
  for (const snapshot of snapshots.slice(1)) history.commit(snapshot)

  return history
}

describe('createEditHistory', () => {
  it('undoes back to the start and redoes forward again, in order', () => {
    const history = historyOf('A', 'B', 'C')

    assert.equal(history.undo(), 'B')
    assert.equal(history.undo(), 'A')
    assert.equal(history.undo(), null)
    assert.equal(history.canUndo(), false)

    assert.equal(history.redo(), 'B')
    assert.equal(history.redo(), 'C')
    assert.equal(history.redo(), null)
    assert.equal(history.canRedo(), false)
  })

  it('does not record the state it already stands on as a step', () => {
    const history = historyOf('A', 'B')

    history.commit('B')
    assert.equal(history.undo(), 'A')
    assert.equal(history.undo(), null)
  })

  it('tells the state it stands on, which then holds no edit to record, from any other', () => {
    const history = historyOf('A', 'B')

    assert.equal(history.isCurrent('B'), true)
    assert.equal(history.isCurrent('C'), false)
    history.undo()
    assert.equal(history.isCurrent('A'), true)
    assert.equal(history.isCurrent('B'), false)
  })

  it('drops what was undone when a new edit is committed', () => {
    const history = historyOf('A', 'B', 'C')
    history.undo()

    history.commit('D')
    assert.equal(history.canRedo(), false)
    assert.equal(history.redo(), null)
    assert.equal(history.undo(), 'B')
    assert.equal(history.undo(), 'A')
  })

  it(`keeps ${HISTORY_LIMIT} steps back, dropping the oldest`, () => {
    const history = createEditHistory()
    history.reset('0')
    for (let edit = 1; edit <= HISTORY_LIMIT + 20; edit++) history.commit(String(edit))

    const undone = []
    for (let snapshot = history.undo(); snapshot !== null; snapshot = history.undo()) {
      undone.push(snapshot)
    }

    assert.equal(undone.length, HISTORY_LIMIT)
    assert.equal(undone.at(-1), '20')
  })

  it('starts again from the state a reset gives it', () => {
    const history = historyOf('A', 'B', 'C')
    history.undo()

    history.reset('server')

    assert.equal(history.canUndo(), false)
    assert.equal(history.canRedo(), false)
    assert.equal(history.undo(), null)
    assert.equal(history.redo(), null)
    history.commit('E')
    assert.equal(history.undo(), 'server')
  })

  it('has no step before its first reset', () => {
    const history = createEditHistory()

    assert.equal(history.step(), null)
    assert.equal(history.undo(), null)
    assert.equal(history.redo(), null)
  })
})

describe('the step a toast offers to undo', () => {
  it('is current until an undo, and again after the redo', () => {
    const history = historyOf('A', 'B')
    const removal = history.step()

    history.undo()
    assert.notEqual(history.step(), removal)

    history.redo()
    assert.equal(history.step(), removal)
  })

  it('never matches the step a later edit puts in its place', () => {
    const history = historyOf('A', 'B')
    const removal = history.step()

    history.undo()
    history.commit('C')

    assert.notEqual(history.step(), removal)
  })

  it('never matches after a reset, even on the same state', () => {
    const history = historyOf('A', 'B')
    const removal = history.step()

    history.reset('B')

    assert.notEqual(history.step(), removal)
  })

  it('stays current when a commit records nothing new', () => {
    const history = historyOf('A', 'B')
    const removal = history.step()

    history.commit('B')

    assert.equal(history.step(), removal)
  })
})

describe('historyShortcut', () => {
  const onTheStage = { closest: () => null }
  const inATextField = { closest: () => ({}) }
  const press = (key, modifiers = {}) =>
    historyShortcut({
      key,
      ctrlKey: false,
      metaKey: false,
      shiftKey: false,
      altKey: false,
      target: onTheStage,
      ...modifiers
    })

  it('undoes on Ctrl+Z, and on Cmd+Z for macOS', () => {
    assert.equal(press('z', { ctrlKey: true }), 'undo')
    assert.equal(press('z', { metaKey: true }), 'undo')
  })

  it('redoes on Ctrl+Shift+Z, whatever case the key reports, and on Ctrl+Y', () => {
    assert.equal(press('Z', { ctrlKey: true, shiftKey: true }), 'redo')
    assert.equal(press('z', { metaKey: true, shiftKey: true }), 'redo')
    assert.equal(press('y', { ctrlKey: true }), 'redo')
  })

  it('leaves a text field its own undo', () => {
    assert.equal(press('z', { ctrlKey: true, target: inATextField }), null)
    assert.equal(press('y', { ctrlKey: true, target: inATextField }), null)
  })

  it('ignores the letters alone, with Alt, and any other key', () => {
    assert.equal(press('z'), null)
    assert.equal(press('z', { ctrlKey: true, altKey: true }), null)
    assert.equal(press('y', { ctrlKey: true, shiftKey: true }), null)
    assert.equal(press('c', { ctrlKey: true }), null)
  })

  it('takes a target that is not an element, the document say', () => {
    assert.equal(press('z', { ctrlKey: true, target: {} }), 'undo')
    assert.equal(press('z', { ctrlKey: true, target: null }), 'undo')
  })
})
