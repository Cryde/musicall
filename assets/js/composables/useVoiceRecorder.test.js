import assert from 'node:assert/strict'
import { afterEach, beforeEach, describe, it, mock } from 'node:test'
import { MAX_VOICE_NOTE_SECONDS } from '../utils/chatVoiceNote.js'
import { createVoiceNoteSender } from '../utils/chatVoiceNoteDraft.js'
import { mountComposable } from './mountComposable.testHelper.js'
import { useVoiceRecorder } from './useVoiceRecorder.js'

/**
 * The recorder's state machine against a fake MediaRecorder that behaves like the real one where it
 * matters: `state` turns inactive as soon as stop() is called, `onstop` fires later.
 *
 * Run with `npm test`.
 */

let now = 0
let recorders = []
let stoppedTracks = 0

class FakeMediaRecorder {
  static isTypeSupported(type) {
    return type === 'audio/webm;codecs=opus'
  }

  constructor(stream, { mimeType }) {
    this.stream = stream
    this.mimeType = mimeType
    this.state = 'inactive'
    recorders.push(this)
  }

  start() {
    this.state = 'recording'
  }

  /** By stop(), or by itself once the microphone is gone. */
  stop() {
    this.state = 'inactive'
    setTimeout(() => {
      this.ondataavailable?.({ data: new Blob(['sound'], { type: this.mimeType }) })
      this.onstop?.()
    }, 0)
  }
}

function fakeStream() {
  return { getTracks: () => [{ stop: () => stoppedTracks++ }] }
}

/** Past the fake recorder's own `setTimeout(0)`. */
const settled = () => new Promise((resolve) => setTimeout(resolve, 5))

/** Holds the microphone back, as the permission prompt or a slow device does. */
function holdMicrophone() {
  const requests = []
  navigator.mediaDevices.getUserMedia = () =>
    new Promise((open, refuse) => requests.push({ open: () => open(fakeStream()), refuse }))

  return requests
}

function microphoneRefusal() {
  return Object.assign(new Error('denied'), { name: 'NotAllowedError' })
}

beforeEach(() => {
  now = 0
  recorders = []
  stoppedTracks = 0
  mock.method(Date, 'now', () => now)
  globalThis.window = { MediaRecorder: FakeMediaRecorder }
  Object.defineProperty(globalThis, 'navigator', {
    configurable: true,
    value: { mediaDevices: { getUserMedia: async () => fakeStream() } }
  })
})

afterEach(() => {
  mock.restoreAll()
})

describe('useVoiceRecorder', () => {
  it('records, then hands the recording back and releases the microphone', async () => {
    const recorder = useVoiceRecorder({ onLimitReached: () => {} })
    await recorder.start()
    assert.equal(recorder.isRecording.value, true)

    now = 3000
    const recording = await recorder.stop()

    assert.equal(recording.type, 'audio/webm;codecs=opus')
    assert.equal(recorder.isRecording.value, false)
    assert.equal(stoppedTracks, 1)
  })

  it('drops a recording shorter than a second', async () => {
    const recorder = useVoiceRecorder({ onLimitReached: () => {} })
    await recorder.start()

    now = 400
    assert.equal(await recorder.stop(), null)
    assert.equal(stoppedTracks, 1)
  })

  it('ignores a second start while recording', async () => {
    const recorder = useVoiceRecorder({ onLimitReached: () => {} })
    await recorder.start()
    await recorder.start()

    assert.equal(recorders.length, 1)
    recorder.cancel()
    // Let the cancelled recorder settle here, not during the next test.
    await settled()
  })

  it('answers a stop that is still settling with null when cancelled, rather than never', async () => {
    const recorder = useVoiceRecorder({ onLimitReached: () => {} })
    await recorder.start()
    now = 3000

    const stopping = recorder.stop()
    recorder.cancel()

    assert.equal(await stopping, null)
    await settled()
    assert.equal(recorder.isRecording.value, false)
    assert.equal(stoppedTracks, 1)
  })

  it('cancels a running recording and releases the microphone', async () => {
    const recorder = useVoiceRecorder({ onLimitReached: () => {} })
    await recorder.start()

    recorder.cancel()
    await settled()

    assert.equal(recorder.isRecording.value, false)
    assert.equal(stoppedTracks, 1)
  })

  // Wired as ChatComposer wires it (#1057): the note the limit sends by itself is the one with the
  // most to lose, so its failed send is kept for a resend too.
  it('keeps the note the five minute limit sent by itself when that send fails', async () => {
    let onKept
    const kept = new Promise((resolve) => {
      onKept = resolve
    })
    const sender = createVoiceNoteSender({
      deliver: async () => false,
      onDraftChange: onKept,
      urls: { create: () => 'blob:limit', revoke: () => {} }
    })
    const recorder = useVoiceRecorder({
      onLimitReached: (recording) => sender.send(recording, recorder.elapsedSeconds.value)
    })
    await recorder.start()

    now = MAX_VOICE_NOTE_SECONDS * 1000
    // The recorder's next tick, a quarter of a second away, stops the recording and sends it.
    const draft = await kept

    assert.equal(draft.durationSeconds, MAX_VOICE_NOTE_SECONDS)
    assert.equal(draft.file.type, 'audio/webm;codecs=opus')
    assert.equal(draft.playbackUrl, 'blob:limit')
    assert.equal(recorder.isRecording.value, false)
    assert.equal(stoppedTracks, 1)
  })

  it('explains a refused microphone and records nothing', async () => {
    navigator.mediaDevices.getUserMedia = async () => {
      throw microphoneRefusal()
    }
    const recorder = useVoiceRecorder({ onLimitReached: () => {} })

    await recorder.start()

    assert.equal(recorder.isRecording.value, false)
    assert.match(recorder.error.value, /L'accès au micro a été refusé/)
  })

  it('releases the microphone and says so when the recorder cannot be created', async () => {
    window.MediaRecorder = class extends FakeMediaRecorder {
      constructor(...args) {
        super(...args)
        throw new Error('unsupported')
      }
    }
    const recorder = useVoiceRecorder({ onLimitReached: () => {} })

    await recorder.start()

    assert.equal(stoppedTracks, 1)
    assert.equal(recorder.isRecording.value, false)
    assert.equal(recorder.error.value, "L'enregistrement n'a pas pu démarrer.")
  })

  it('releases the microphone and says so when the recorder cannot start', async () => {
    window.MediaRecorder = class extends FakeMediaRecorder {
      start() {
        throw new Error('NotSupportedError')
      }
    }
    const recorder = useVoiceRecorder({ onLimitReached: () => {} })

    await recorder.start()

    assert.equal(stoppedTracks, 1)
    assert.equal(recorder.isRecording.value, false)
    assert.equal(recorder.error.value, "L'enregistrement n'a pas pu démarrer.")
  })

  describe('when the microphone goes away while recording', () => {
    let kept
    let recorder

    beforeEach(async () => {
      kept = []
      recorder = useVoiceRecorder({
        onLimitReached: () => {},
        onInterrupted: (recording) => kept.push(recording)
      })
      await recorder.start()
    })

    it('hands back what it recorded, and says why it stopped', async () => {
      now = 3000
      recorders[0].stop()
      await settled()

      assert.deepEqual(
        kept.map(({ type }) => type),
        ['audio/webm;codecs=opus']
      )
      assert.match(recorder.error.value, /Le micro s'est coupé\. Ce qui était enregistré est gardé/)
      assert.equal(recorder.isRecording.value, false)
      assert.equal(stoppedTracks, 1)
    })

    it('says that nothing was recorded when it had only just started', async () => {
      now = 400
      recorders[0].stop()
      await settled()

      assert.deepEqual(kept, [])
      assert.equal(recorder.error.value, "Le micro s'est coupé, rien n'a été enregistré.")
    })

    it('hands nothing back once cancelled, whoever stopped it', async () => {
      now = 3000
      recorders[0].stop()
      recorder.cancel()
      await settled()
      assert.deepEqual(kept, [])

      await recorder.start()
      now = 6000
      recorder.stop()
      recorder.cancel()
      await settled()
      assert.deepEqual(kept, [])
      assert.equal(recorder.error.value, '')
      assert.equal(stoppedTracks, 2)
    })
  })

  describe('when the conversation is left while recording (#1683)', () => {
    let kept
    let recorder
    let leave

    beforeEach(async () => {
      kept = []
      const mounted = mountComposable(() =>
        useVoiceRecorder({
          onLimitReached: () => {},
          onInterrupted: (recording) => kept.push(recording.type)
        })
      )
      recorder = mounted.result
      leave = mounted.unmount
      await recorder.start()
    })

    it('hands back what it recorded, and releases the microphone', async () => {
      now = 3000
      leave()
      await settled()
      assert.deepEqual(kept, ['audio/webm;codecs=opus'])
      assert.equal(stoppedTracks, 1)
    })

    it('hands back nothing that lasted less than a second', async () => {
      now = 400
      leave()
      await settled()
      assert.deepEqual(kept, [])
      assert.equal(stoppedTracks, 1)
    })

    it('lets the note being sent go out, once', async () => {
      now = 3000
      const stopping = recorder.stop()
      leave()
      assert.equal((await stopping).type, 'audio/webm;codecs=opus')
      await settled()
      assert.deepEqual(kept, [])
      assert.equal(stoppedTracks, 1)
    })

    it('hands back once what the microphone had just cut short', async () => {
      now = 3000
      recorders[0].stop()
      leave()
      await settled()
      assert.equal(kept.length, 1)
      assert.equal(stoppedTracks, 1)
    })
  })

  // #1663: it recorded unseen, and the limit sent the note to the conversation open by then.
  it('records nothing when the conversation is left before the microphone opens', async () => {
    const requests = holdMicrophone()
    const { result: recorder, unmount } = mountComposable(() =>
      useVoiceRecorder({ onLimitReached: () => {} })
    )
    const starting = recorder.start()

    unmount()
    requests[0].open()
    await starting

    assert.equal(stoppedTracks, 1)
    assert.equal(recorders.length, 0)
    assert.equal(recorder.isRecording.value, false)
  })

  it('asks for the microphone once when pressed again before it opens', async () => {
    const requests = holdMicrophone()
    const recorder = useVoiceRecorder({ onLimitReached: () => {} })
    const presses = [recorder.start(), recorder.start()]

    for (const request of requests) request.open()
    await Promise.all(presses)
    assert.equal(requests.length, 1)
    assert.equal(recorder.isRecording.value, true)

    recorder.cancel()
    await settled()
    assert.equal(stoppedTracks, 1)
  })

  it('keeps a new start when the one cancelled before it gets its microphone late', async () => {
    const requests = holdMicrophone()
    const recorder = useVoiceRecorder({ onLimitReached: () => {} })
    const cancelled = recorder.start()
    recorder.cancel()
    const wanted = recorder.start()

    requests[1].open()
    await wanted
    requests[0].open()
    await cancelled

    assert.equal(recorders.length, 1)
    assert.equal(stoppedTracks, 1)
    assert.equal(recorder.isRecording.value, true)
    recorder.cancel()
    await settled()
    assert.equal(stoppedTracks, 2)
  })

  it('says nothing of a refusal that comes after leaving', async () => {
    const requests = holdMicrophone()
    const recorder = useVoiceRecorder({ onLimitReached: () => {} })
    const starting = recorder.start()

    recorder.cancel()
    requests[0].refuse(microphoneRefusal())
    await starting

    assert.equal(recorder.error.value, '')
  })

  it('can be started again after a refused microphone', async () => {
    const requests = holdMicrophone()
    const recorder = useVoiceRecorder({ onLimitReached: () => {} })
    const refused = recorder.start()
    requests[0].refuse(microphoneRefusal())
    await refused

    const allowed = recorder.start()
    requests[1].open()
    await allowed

    assert.equal(recorder.isRecording.value, true)
    assert.equal(recorder.error.value, '')
    recorder.cancel()
    await settled()
  })
})
