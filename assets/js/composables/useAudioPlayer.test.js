import assert from 'node:assert/strict'
import { afterEach, beforeEach, describe, it, mock } from 'node:test'
import { mountComposable, settled } from './mountComposable.testHelper.js'
import { useAudioPlayer } from './useAudioPlayer.js'

const originalAudio = globalThis.Audio

/** As the browser's where it matters: it plays, or fails for good with the URL it was made from. */
class FakeAudio extends EventTarget {
  static made = []

  constructor(url) {
    super()
    this.url = url
    this.isFreed = false
    FakeAudio.made.push(this)
  }

  async play() {
    if (this.url === 'broken') {
      this.dispatchEvent(new Event('error'))
      throw new Error('NotSupportedError')
    }
    this.dispatchEvent(new Event('play'))
  }

  pause() {}

  load() {}

  removeAttribute() {
    this.isFreed = true
  }
}

describe('a sound that could not be loaded', () => {
  let urls
  let released
  let player
  let unmount

  beforeEach(() => {
    mock.method(console, 'error', () => {})
    globalThis.Audio = FakeAudio
    FakeAudio.made = []
    released = 0
    ;({ result: player, unmount } = mountComposable(() =>
      useAudioPlayer(
        async () => {
          const url = urls.shift()
          if (!url) throw new Error('Network Error')
          return url
        },
        10,
        () => released++
      )
    ))
  })

  afterEach(() => {
    unmount()
    mock.restoreAll()
    globalThis.Audio = originalAudio
  })

  it('plays once asked for again, when it was the download that failed', async () => {
    urls = [null, 'sound']
    await player.togglePlayback()
    assert.equal(player.hasFailed.value, true)

    await player.retry()
    assert.equal(player.hasFailed.value, false)
    assert.equal(player.isPlaying.value, true)
  })

  it('is loaded again from the start when it was the sound itself', async () => {
    urls = ['broken', 'sound']
    await player.togglePlayback()
    assert.equal(player.hasFailed.value, true)

    await player.retry()
    assert.deepEqual(
      FakeAudio.made.map(({ url, isFreed }) => [url, isFreed]),
      [
        ['broken', true],
        ['sound', false]
      ]
    )
    assert.equal(released, 1)
    assert.equal(player.isPlaying.value, true)
  })

  it('plays again after it broke while playing', async () => {
    urls = ['sound', 'sound again']
    await player.togglePlayback()
    FakeAudio.made[0].dispatchEvent(new Event('error'))
    assert.equal(player.hasFailed.value, true)

    await player.retry()
    assert.equal(FakeAudio.made.length, 2)
    assert.equal(player.isPlaying.value, true)
  })

  it('says so again when it fails again', async () => {
    urls = [null, null]
    await player.togglePlayback()
    await player.retry()
    await settled()
    assert.equal(player.hasFailed.value, true)
    assert.equal(player.isLoading.value, false)
  })
})
