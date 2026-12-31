import { computed, getCurrentInstance, onBeforeUnmount, readonly, ref } from 'vue'
import {
  interruptedRecordingMessage,
  MAX_VOICE_NOTE_SECONDS,
  MIN_VOICE_NOTE_SECONDS,
  pickRecordingMimeType,
  recordingErrorMessage
} from '../utils/chatVoiceNote.js'

const TICK_MS = 250

/**
 * Records a voice note from the microphone (#974).
 *
 * `onLimitReached` is called with the recording when the five minute cap stops it, so the caller can
 * send it as if the member had pressed send. The microphone is released as soon as a recording ends,
 * whichever way it ends, so the browser's « recording » indicator never outlives the note.
 *
 * `onInterrupted` is called with what was recorded when the recording ends by itself, the microphone
 * unplugged or its permission withdrawn, or the conversation left (#1683): nobody asked for it to be sent.
 *
 * @param {{onLimitReached: (recording: Blob) => void, onInterrupted: (recording: Blob) => void}} options
 */
export function useVoiceRecorder({ onLimitReached, onInterrupted }) {
  const isRecording = ref(false)
  const elapsedSeconds = ref(0)
  const error = ref('')

  const isSupported = computed(
    () =>
      typeof window !== 'undefined' &&
      !!navigator.mediaDevices?.getUserMedia &&
      typeof window.MediaRecorder !== 'undefined' &&
      pickRecordingMimeType((type) => window.MediaRecorder.isTypeSupported(type)) !== null
  )

  let recorder = null
  let stream = null
  let chunks = []
  let startedAt = 0
  let timer = null
  let settle = null
  /** The start() waiting for the microphone. release() clears it, and that start then records nothing (#1663). */
  let pendingStart = null

  async function start() {
    if (isRecording.value || pendingStart) {
      return
    }
    error.value = ''

    const mimeType = pickRecordingMimeType((type) => window.MediaRecorder.isTypeSupported(type))
    const thisStart = Symbol('start')
    pendingStart = thisStart
    try {
      const opened = await navigator.mediaDevices.getUserMedia({ audio: true })
      if (pendingStart !== thisStart) {
        stopTracks(opened)
        return
      }
      stream = opened
      recorder = new window.MediaRecorder(stream, { mimeType })
      chunks = []
      recorder.ondataavailable = (event) => {
        if (event.data.size > 0) chunks.push(event.data)
      }
      recorder.onstop = () => finish(mimeType)
      recorder.start()
      pendingStart = null
    } catch (e) {
      if (pendingStart !== thisStart) {
        return
      }
      release()
      error.value = recordingErrorMessage(e)
      return
    }

    startedAt = Date.now()
    elapsedSeconds.value = 0
    isRecording.value = true
    timer = setInterval(tick, TICK_MS)
  }

  function finish(mimeType) {
    const blob = new Blob(chunks, { type: recorder?.mimeType || mimeType })
    const seconds = (Date.now() - startedAt) / 1000
    const recording = seconds >= MIN_VOICE_NOTE_SECONDS ? blob : null
    release()
    if (settle) {
      settle(recording)
      settle = null
      return
    }

    // Nobody asked for it to end.
    error.value = interruptedRecordingMessage(recording !== null)
    if (recording) onInterrupted(recording)
  }

  function tick() {
    elapsedSeconds.value = (Date.now() - startedAt) / 1000
    if (elapsedSeconds.value >= MAX_VOICE_NOTE_SECONDS) {
      // Stopped here, or the next tick would stop it again before the recorder has settled.
      clearInterval(timer)
      timer = null
      stop().then((recording) => recording && onLimitReached(recording))
    }
  }

  /** @returns {Promise<Blob|null>} null for a recording too short to be a note */
  function stop() {
    if (!recorder || recorder.state === 'inactive') {
      return Promise.resolve(null)
    }

    return new Promise((resolve) => {
      settle = resolve
      recorder.stop()
    })
  }

  /**
   * Safe at any point, including while the microphone opens or a stop() is still settling: `onstop` fires
   * later than `state` turns inactive, so a pending stop() is answered here, and `onstop` hands nothing back.
   */
  function cancel() {
    settle?.(null)
    settle = null
    if (recorder) {
      recorder.onstop = null
      if (recorder.state !== 'inactive') recorder.stop()
    }
    release()
  }

  function release() {
    clearInterval(timer)
    timer = null
    stopTracks(stream)
    stream = null
    recorder = null
    pendingStart = null
    isRecording.value = false
  }

  function stopTracks(source) {
    for (const track of source?.getTracks() ?? []) {
      track.stop()
    }
  }

  /** A stop() still settling goes on: what was sent, or stopped to be heard, is not lost for leaving at once. */
  function leave() {
    if (!isRecording.value) {
      // The microphone may still be opening.
      cancel()
    } else if (recorder.state !== 'inactive') {
      recorder.stop()
    }
  }

  // Outside a component (a unit test) there is nothing to unmount.
  if (getCurrentInstance()) {
    onBeforeUnmount(leave)
  }

  return {
    isSupported,
    isRecording: readonly(isRecording),
    elapsedSeconds: readonly(elapsedSeconds),
    error,
    start,
    stop,
    cancel
  }
}
