import assert from 'node:assert/strict'
import { describe, it } from 'node:test'
import { createExclusivePlayback } from './exclusivePlayback.js'

function fakePlayer() {
  return {
    pauses: 0,
    pause() {
      this.pauses++
    }
  }
}

describe('createExclusivePlayback', () => {
  it('pauses the player already playing when another one starts', () => {
    const playback = createExclusivePlayback()
    const demo = fakePlayer()
    const voiceNote = fakePlayer()

    playback.started(demo)
    playback.started(voiceNote)

    assert.equal(demo.pauses, 1)
    assert.equal(voiceNote.pauses, 0)
  })

  it('leaves a player alone when it starts again', () => {
    const playback = createExclusivePlayback()
    const demo = fakePlayer()

    playback.started(demo)
    playback.started(demo)

    assert.equal(demo.pauses, 0)
  })

  it('pauses nothing once the playing one has stopped by itself', () => {
    const playback = createExclusivePlayback()
    const demo = fakePlayer()
    const voiceNote = fakePlayer()

    playback.started(demo)
    playback.stopped(demo)
    playback.started(voiceNote)

    assert.equal(demo.pauses, 0)
  })

  it('keeps the new player when the paused one reports it stopped', () => {
    // The pause event of the player just paused arrives after the new one started.
    const playback = createExclusivePlayback()
    const demo = fakePlayer()
    const voiceNote = fakePlayer()
    const otherDemo = fakePlayer()

    playback.started(demo)
    playback.started(voiceNote)
    playback.stopped(demo)
    playback.started(otherDemo)

    assert.equal(voiceNote.pauses, 1)
  })
})
