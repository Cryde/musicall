import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import {
  endApproached,
  followsAfterScroll,
  isNearBottom,
  scrollTopCentring,
  scrollTopRevealing,
  unseenCount
} from './conversationFollower.js'

const viewAt = (scrollTop, scrollHeight = 2000) => ({ scrollTop, scrollHeight, clientHeight: 500 })

describe('isNearBottom', () => {
  it('counts the last 120px as the bottom', () => {
    assert.equal(isNearBottom(viewAt(1500)), true)
    assert.equal(isNearBottom(viewAt(1381)), true)
    assert.equal(isNearBottom(viewAt(1380)), false)
  })

  it('is true of a conversation shorter than its pane', () => {
    assert.equal(isNearBottom({ scrollTop: 0, scrollHeight: 500, clientHeight: 500 }), true)
  })
})

describe('followsAfterScroll', () => {
  const follows = (wasFollowing, previousScrollTop, view) =>
    followsAfterScroll({ wasFollowing, previousScrollTop, view })

  it('stops when the reader scrolls up, past the last 120px', () => {
    assert.equal(follows(true, 1500, viewAt(1450)), true)
    assert.equal(follows(true, 1500, viewAt(1000)), false)
  })

  it('goes on when the content grew below a reader who did not move up', () => {
    assert.equal(follows(true, 1500, viewAt(1500, 2600)), true)
    assert.equal(follows(true, 1490, viewAt(1500, 2600)), true)
  })

  it('starts again at the bottom only', () => {
    assert.equal(follows(false, 1000, viewAt(1200)), false)
    assert.equal(follows(false, 1200, viewAt(1500)), true)
  })
})

describe('endApproached', () => {
  it('is the first message, once the reader scrolls up to within a screen of it', () => {
    assert.equal(endApproached(700, viewAt(500)), null)
    assert.equal(endApproached(700, viewAt(499)), 'older')
  })

  it('is the last one, once they scroll down to within a screen of it', () => {
    assert.equal(endApproached(900, viewAt(1000)), null)
    assert.equal(endApproached(900, viewAt(1001)), 'newer')
  })

  it('is neither for a reader close to one who goes away from it, or does not move', () => {
    assert.equal(endApproached(100, viewAt(200)), null)
    assert.equal(endApproached(1400, viewAt(1300)), null)
    assert.equal(endApproached(200, viewAt(200)), null)
  })

  it('is the one they go to when both are within a screen', () => {
    const shortView = (scrollTop) => viewAt(scrollTop, 800)
    assert.equal(endApproached(200, shortView(100)), 'older')
    assert.equal(endApproached(100, shortView(200)), 'newer')
  })
})

describe('scrollTopCentring', () => {
  const VIEW = { top: 120, height: 500 }

  it('puts the message in the middle of the list, wherever the list is on screen', () => {
    // 330px below the top of the list, to be 230px below it.
    assert.equal(scrollTopCentring(200, VIEW, { top: 450, height: 40 }), 300)
    assert.equal(scrollTopCentring(200, VIEW, { top: 50, height: 40 }), -100)
  })

  it('starts at the top of a message taller than the list', () => {
    assert.equal(scrollTopCentring(200, VIEW, { top: 450, height: 900 }), 530)
  })
})

describe('scrollTopRevealing', () => {
  const list = { top: 100, height: 500 }

  it('stays put when the message is in view', () => {
    assert.equal(scrollTopRevealing(800, list, { top: 300, height: 60 }), 800)
  })

  it('scrolls by the least it takes, with a little room around the message', () => {
    assert.equal(scrollTopRevealing(800, list, { top: 60, height: 60 }), 744)
    assert.equal(scrollTopRevealing(800, list, { top: 580, height: 60 }), 856)
  })

  it('shows the start of a message taller than the list', () => {
    assert.equal(scrollTopRevealing(800, list, { top: 580, height: 900 }), 1264)
    assert.equal(scrollTopRevealing(800, list, { top: -400, height: 900 }), 284)
  })
})

describe('unseenCount', () => {
  const MINE = 'mine'
  const isMine = (message) => message.author === MINE
  const conversation = [
    { id: 'm1', author: 'lea' },
    { id: 'm2', author: 'lea' },
    { id: 'm3', author: MINE },
    { id: 'm4', author: 'max' },
    { id: 'm5', author: 'max', is_deleted: true }
  ]

  it('counts what others wrote after the last message seen, deleted ones left out', () => {
    assert.equal(unseenCount(conversation, 'm1', isMine), 2)
    assert.equal(unseenCount(conversation, 'm4', isMine), 0)
    assert.equal(unseenCount(conversation, 'm5', isMine), 0)
  })

  it('counts nothing while that message is not held', () => {
    assert.equal(unseenCount(conversation, null, isMine), 0)
    assert.equal(unseenCount(conversation, 'm0', isMine), 0)
    assert.equal(unseenCount([], 'm1', isMine), 0)
  })
})
