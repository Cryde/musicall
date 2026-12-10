import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import {
  createReactionToggle,
  hasReacted,
  reactorFromProfile,
  rolledBackReactions,
  toggledReactions
} from './chatReactionToggle.js'

const you = { id: 'u-viewer', display_name: 'Jérémy' }
const lou = { id: 'u-lou', display_name: 'Lou' }
const marc = { id: 'u-marc', display_name: 'Marc' }

// The count is the size of the list, as the server builds it (#1476).
const thumbsUp = (users, mine) => ({
  key: 'thumbs_up',
  emoji: '👍',
  count: users.length,
  has_reacted: mine,
  users
})
const heart = (users, mine) => ({
  key: 'heart',
  emoji: '❤️',
  count: users.length,
  has_reacted: mine,
  users
})

describe('hasReacted', () => {
  it('is true only for an emoji the viewer is counted under', () => {
    assert.equal(hasReacted([thumbsUp([you, lou], true)], 'thumbs_up'), true)
    assert.equal(hasReacted([thumbsUp([lou, marc], false)], 'thumbs_up'), false)
    assert.equal(hasReacted([thumbsUp([you, lou], true)], 'heart'), false)
  })

  it('tolerates a message whose reactions have not arrived yet', () => {
    assert.equal(hasReacted(undefined, 'thumbs_up'), false)
  })
})

describe('reactorFromProfile', () => {
  it('is the viewer as a pill lists them', () => {
    assert.deepEqual(reactorFromProfile({ id: 'u-viewer', username: 'jeremy', email: 'x@y.z' }), {
      id: 'u-viewer',
      display_name: 'jeremy'
    })
  })

  it('is nobody while the profile is loading', () => {
    assert.equal(reactorFromProfile(null), null)
  })
})

describe('toggledReactions', () => {
  it('adds a pill nobody had used yet, with the viewer behind it', () => {
    assert.deepEqual(toggledReactions([], 'thumbs_up', you), [thumbsUp([you], true)])
  })

  it('puts a new pill at the end, where the server puts a new emoji', () => {
    // After the heart although the thumb is the first quick pick: the server orders by first
    // appearance (#1477), so nothing jumps when its copy lands.
    assert.deepEqual(toggledReactions([heart([lou], false)], 'thumbs_up', you), [
      heart([lou], false),
      thumbsUp([you], true)
    ])
  })

  it('adds any emoji, drawn from its key', () => {
    assert.deepEqual(toggledReactions([heart([lou], false)], '1f3b9', you), [
      heart([lou], false),
      { key: '1f3b9', emoji: '🎹', count: 1, has_reacted: true, users: [you] }
    ])
  })

  it('joins an emoji somebody else already used, the viewer first', () => {
    assert.deepEqual(toggledReactions([thumbsUp([lou, marc], false)], 'thumbs_up', you), [
      thumbsUp([you, lou, marc], true)
    ])
  })

  it('leaves the pill behind with a smaller count and without the viewer when others still hold it', () => {
    assert.deepEqual(toggledReactions([thumbsUp([you, lou, marc], true)], 'thumbs_up', you), [
      thumbsUp([lou, marc], false)
    ])
  })

  it('drops the pill entirely when the viewer was the only one', () => {
    assert.deepEqual(
      toggledReactions([thumbsUp([you], true), heart([lou], false)], 'thumbs_up', you),
      [heart([lou], false)]
    )
  })

  it('only moves the count while the viewer is not known yet', () => {
    // The profile loads after the page: a tap that early still answers, and the next refetch brings
    // the names.
    assert.deepEqual(toggledReactions([thumbsUp([lou], false)], 'thumbs_up', null), [
      { ...thumbsUp([lou], true), count: 2 }
    ])
  })

  it('leaves the row alone for a key that names no emoji', () => {
    // Nothing in the interface can produce one, but the row must not gain a pill it cannot draw.
    assert.deepEqual(toggledReactions([thumbsUp([you], true)], 'aubergine', you), [
      thumbsUp([you], true)
    ])
  })

  it('does not mutate the row it was given', () => {
    const before = [thumbsUp([lou], false)]
    toggledReactions(before, 'thumbs_up', you)
    toggledReactions(before, 'heart', you)
    assert.deepEqual(before, [thumbsUp([lou], false)])
  })
})

describe('rolledBackReactions', () => {
  it('undoes an add that failed', () => {
    // The row on screen is the optimistic one, so the viewer's own pill has to come back off it.
    assert.deepEqual(rolledBackReactions([thumbsUp([you], true)], 'thumbs_up', false, you), [])
  })

  it('undoes a removal that failed, the viewer back in first', () => {
    assert.deepEqual(rolledBackReactions([thumbsUp([lou], false)], 'thumbs_up', true, you), [
      thumbsUp([you, lou], true)
    ])
  })

  it('keeps a reaction another member left while the request was in flight', () => {
    // A refetch landed mid-flight and brought a second person in on the thumb. Rolling back has to
    // take the viewer off that pill, not paste back the row as it stood before either of them.
    assert.deepEqual(
      rolledBackReactions(
        [thumbsUp([you, lou], true), heart([marc], false)],
        'thumbs_up',
        false,
        you
      ),
      [thumbsUp([lou], false), heart([marc], false)]
    )
  })

  it('keeps a reaction another member left while a removal was in flight', () => {
    // The mirror of the case above: the pill is gone from the viewer's side, somebody else joined it
    // meanwhile, and putting the viewer back on has to add to them rather than replace them.
    assert.deepEqual(rolledBackReactions([thumbsUp([marc], false)], 'thumbs_up', true, you), [
      thumbsUp([you, marc], true)
    ])
  })

  it('changes nothing when a refetch already put the real row back', () => {
    // has_reacted is where it started, so the server's own answer is already on screen and there is
    // nothing left to undo.
    const live = [thumbsUp([lou, marc], false)]
    assert.equal(rolledBackReactions(live, 'thumbs_up', false, you), live)
  })

  it('changes nothing when a refetch already restored a reaction whose removal failed', () => {
    const live = [thumbsUp([you, lou], true)]
    assert.equal(rolledBackReactions(live, 'thumbs_up', true, you), live)
  })
})

describe('createReactionToggle', () => {
  function setup({ reactions = [], add, remove } = {}) {
    const held = new Map([['m1', { id: 'm1', reactions }]])
    const errors = []
    const toggle = createReactionToggle({
      findMessage: (id) => held.get(id),
      viewer: () => you,
      patchReactions: (id, next) => held.set(id, { ...held.get(id), reactions: next }),
      add: add ?? (async () => ({ reactions: [thumbsUp([you, lou, marc], true)] })),
      remove: remove ?? (async () => {}),
      onError: (e) => errors.push(e)
    })

    return { held, errors, toggle }
  }

  it('shows the tap at once and then takes the server row', async () => {
    let answer
    const { held, toggle } = setup({
      add: () =>
        new Promise((resolve) => {
          answer = resolve
        })
    })

    const done = toggle.toggle('m1', 'thumbs_up')
    assert.deepEqual(held.get('m1').reactions, [thumbsUp([you], true)])
    assert.deepEqual(toggle.pendingMessageIds(), new Set(['m1']))

    answer({ reactions: [thumbsUp([you, lou, marc], true)] })
    await done
    assert.deepEqual(held.get('m1').reactions, [thumbsUp([you, lou, marc], true)])
    assert.deepEqual(toggle.pendingMessageIds(), new Set())
  })

  it('removes a reaction the viewer holds', async () => {
    const removed = []
    const { held, toggle } = setup({
      reactions: [thumbsUp([you, lou], true)],
      remove: async (id, key, context) => removed.push([id, key, context])
    })

    await toggle.toggle('m1', 'thumbs_up', 'thread-1')

    assert.deepEqual(held.get('m1').reactions, [thumbsUp([lou], false)])
    assert.deepEqual(removed, [['m1', 'thumbs_up', 'thread-1']])
  })

  it('ignores a second tap on the same pill while the first is in flight', async () => {
    let calls = 0
    const { toggle } = setup({
      add: async () => {
        calls += 1
        return { reactions: [thumbsUp([you], true)] }
      }
    })

    await Promise.all([toggle.toggle('m1', 'thumbs_up'), toggle.toggle('m1', 'thumbs_up')])

    assert.equal(calls, 1)
  })

  it('rolls back and reports a refused tap', async () => {
    const refusal = new Error('refusé')
    const { held, errors, toggle } = setup({
      add: async () => {
        throw refusal
      }
    })

    await toggle.toggle('m1', 'thumbs_up')

    assert.deepEqual(held.get('m1').reactions, [])
    assert.deepEqual(errors, [refusal])
  })

  it('takes the viewer back off a pill others hold when the tap is refused', async () => {
    let fail
    const { held, toggle } = setup({
      reactions: [thumbsUp([lou], false)],
      add: () =>
        new Promise((_resolve, reject) => {
          fail = reject
        })
    })

    const done = toggle.toggle('m1', 'thumbs_up')
    // A list opened while the request is in flight already has the viewer in it, first.
    assert.deepEqual(held.get('m1').reactions, [thumbsUp([you, lou], true)])

    fail(new Error('refusé'))
    await done
    assert.deepEqual(held.get('m1').reactions, [thumbsUp([lou], false)])
  })

  it('reports nothing once the message is no longer held', async () => {
    let fail
    const { held, errors, toggle } = setup({
      add: () =>
        new Promise((_resolve, reject) => {
          fail = reject
        })
    })

    const done = toggle.toggle('m1', 'thumbs_up')
    held.delete('m1')
    fail(new Error('refusé'))
    await done

    assert.deepEqual(errors, [])
  })

  it('does nothing for a message that is not held', async () => {
    let calls = 0
    const { toggle } = setup({
      add: async () => {
        calls += 1
      }
    })

    await toggle.toggle('elsewhere', 'thumbs_up')

    assert.equal(calls, 0)
  })
})
