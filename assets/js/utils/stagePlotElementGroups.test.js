import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import {
  copyGroups,
  groupElements,
  groupMembers,
  idsLabelledByGroup,
  labelledGroups,
  leaveGroup,
  ungroup,
  withoutLoneGroups
} from './stagePlotElementGroups.js'

/** A fresh plot each time, since every function writes into it: a guitarist's group and a mic. */
function plot() {
  return {
    elements: [
      { id: 'person', label: 'Guitariste', group: 'guitar' },
      { id: 'board', label: 'Pédalier', group: 'guitar' },
      { id: 'amp', label: 'Ampli', group: 'guitar' },
      { id: 'mic', label: 'Chant' },
      { id: 'wedge', label: '' }
    ],
    groups: [{ id: 'guitar', label: 'Guitare 1' }]
  }
}

/** Each element's group, by id, `-` for none. */
function groupsOf(elements) {
  return Object.fromEntries(elements.map(({ id, group }) => [id, group ?? '-']))
}

describe('groupMembers', () => {
  it("is a group's members in plot order, and nothing for no group", () => {
    const { elements } = plot()

    assert.deepEqual(
      groupMembers(elements, 'guitar').map(({ id }) => id),
      ['person', 'board', 'amp']
    )
    assert.deepEqual(groupMembers(elements, undefined), [])
  })
})

describe('« Grouper »', () => {
  it('makes a new group, with no label, of two elements or more', () => {
    const { elements, groups } = plot()

    assert.equal(groupElements(elements, groups, ['mic', 'wedge'], 'new'), 'new')
    assert.deepEqual(groups, [
      { id: 'guitar', label: 'Guitare 1' },
      { id: 'new', label: '' }
    ])
    assert.deepEqual(groupsOf(elements), {
      person: 'guitar',
      board: 'guitar',
      amp: 'guitar',
      mic: 'new',
      wedge: 'new'
    })
  })

  it("makes one group of a group and other elements, keeping the first group's label", () => {
    const { elements, groups } = plot()
    groupElements(elements, groups, ['mic', 'wedge'], 'voice')
    groups[1].label = 'Voix'

    assert.equal(
      groupElements(elements, groups, ['mic', 'wedge', 'person', 'board', 'amp'], 'x'),
      'guitar'
    )
    assert.deepEqual(groups, [{ id: 'guitar', label: 'Guitare 1' }])
    assert.deepEqual(new Set(Object.values(groupsOf(elements))), new Set(['guitar']))
  })

  it('does nothing for a single element', () => {
    const { elements, groups } = plot()

    assert.equal(groupElements(elements, groups, ['mic'], 'new'), null)
    assert.deepEqual(groups, [{ id: 'guitar', label: 'Guitare 1' }])
  })

  it('undoes the group a member was taken from when it is left with one', () => {
    const { elements, groups } = plot()
    groupElements(elements, groups, ['mic', 'wedge'], 'duo')

    groupElements(elements, groups, ['person', 'board', 'amp', 'mic'], 'new')

    assert.deepEqual(groups, [{ id: 'guitar', label: 'Guitare 1' }])
    assert.deepEqual(groupsOf(elements), {
      person: 'guitar',
      board: 'guitar',
      amp: 'guitar',
      mic: 'guitar',
      wedge: '-'
    })
  })
})

describe('« Dégrouper » and « Sortir du groupe »', () => {
  it('ungroups every member, leaving them on the plot', () => {
    const { elements, groups } = plot()

    ungroup(elements, groups, 'guitar')

    assert.deepEqual(groups, [])
    assert.equal(elements.length, 5)
    assert.deepEqual(new Set(Object.values(groupsOf(elements))), new Set(['-']))
  })

  it('takes one member out, and undoes a group left with one', () => {
    const { elements, groups } = plot()

    leaveGroup(elements, groups, 'board')
    assert.deepEqual(groupsOf(elements).board, '-')
    assert.deepEqual(groups, [{ id: 'guitar', label: 'Guitare 1' }])

    leaveGroup(elements, groups, 'person')
    assert.deepEqual(groups, [])
    assert.deepEqual(groupsOf(elements).amp, '-')
  })
})

describe('withoutLoneGroups', () => {
  it('undoes a group of one, and drops a group with no member left', () => {
    const { elements, groups } = plot()
    groups.push({ id: 'empty', label: '' })
    elements.splice(0, 2)

    withoutLoneGroups(elements, groups)

    assert.deepEqual(groups, [])
    assert.equal(elements[0].group, undefined)
  })
})

describe('copyGroups', () => {
  it('gives a group copied whole a new group with its label', () => {
    const { elements, groups } = plot()
    let next = 0

    const { groupOf, added } = copyGroups(
      elements.slice(0, 4),
      elements,
      groups,
      () => `copy-${next++}`
    )

    assert.deepEqual(added, [{ id: 'copy-0', label: 'Guitare 1' }])
    assert.deepEqual(Object.fromEntries(groupOf), {
      person: 'copy-0',
      board: 'copy-0',
      amp: 'copy-0',
      mic: null
    })
  })

  it('puts the copy of a member copied alone in its own group', () => {
    const { elements, groups } = plot()

    const { groupOf, added } = copyGroups([elements[1]], elements, groups, () => 'unused')

    assert.deepEqual(added, [])
    assert.deepEqual(Object.fromEntries(groupOf), { board: 'guitar' })
  })
})

describe("a group's label", () => {
  it("replaces its members' labels when set, and not when empty", () => {
    const { elements, groups } = plot()

    assert.deepEqual(labelledGroups(elements, groups), [
      { id: 'guitar', label: 'Guitare 1', members: elements.slice(0, 3) }
    ])
    assert.deepEqual(
      idsLabelledByGroup(labelledGroups(elements, groups)),
      new Set(['person', 'board', 'amp'])
    )

    groups[0].label = '  '
    assert.deepEqual(labelledGroups(elements, groups), [])
    assert.deepEqual(idsLabelledByGroup(labelledGroups(elements, groups)), new Set())
    // The members kept theirs all along.
    assert.deepEqual(
      elements.slice(0, 3).map(({ label }) => label),
      ['Guitariste', 'Pédalier', 'Ampli']
    )
  })
})
