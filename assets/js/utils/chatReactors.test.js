import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { reactionPillLabel, reactorName, reactorNames } from './chatReactors.js'

const VIEWER = 'u-viewer'
const you = { id: VIEWER, display_name: 'Jérémy' }
const lou = { id: 'u-lou', display_name: 'Lou' }
const marc = { id: 'u-marc', display_name: 'Marc' }
const paul = { id: 'u-paul', display_name: 'Paul' }

const thumbsUp = (users, mine) => ({
  key: 'thumbs_up',
  emoji: '👍',
  count: users.length,
  has_reacted: mine,
  users
})

describe('reactorName', () => {
  it('names the viewer « Toi » and anyone else by their name', () => {
    assert.equal(reactorName(you, VIEWER), 'Toi')
    assert.equal(reactorName(lou, VIEWER), 'Lou')
  })
})

describe('reactorNames', () => {
  it('names the viewer « Toi », in the order the server sent', () => {
    assert.deepEqual(reactorNames(thumbsUp([you, lou, marc], true), VIEWER), ['Toi', 'Lou', 'Marc'])
  })

  it('names everyone else by what the server calls them', () => {
    assert.deepEqual(reactorNames(thumbsUp([lou, marc], false), VIEWER), ['Lou', 'Marc'])
  })

  it('names nobody « Toi » before the viewer is known', () => {
    assert.deepEqual(reactorNames(thumbsUp([you], true), null), ['Jérémy'])
  })

  it('tolerates a reaction that came without its people', () => {
    assert.deepEqual(reactorNames({ key: 'heart', count: 1, has_reacted: false }, VIEWER), [])
  })
})

describe('reactionPillLabel', () => {
  it('says who, then offers to take the viewer’s reaction back', () => {
    assert.equal(
      reactionPillLabel(thumbsUp([you, lou, marc], true), VIEWER),
      'Pouce levé, 3 : toi, Lou et Marc. Retirer ma réaction'
    )
  })

  it('says who, then offers to react', () => {
    assert.equal(reactionPillLabel(thumbsUp([lou], false), VIEWER), 'Pouce levé, 1 : Lou. Réagir')
  })

  it('counts the rest past three names', () => {
    assert.equal(
      reactionPillLabel(thumbsUp([you, lou, marc, paul], true), VIEWER),
      'Pouce levé, 4 : toi, Lou et 2 autres. Retirer ma réaction'
    )
  })
})
