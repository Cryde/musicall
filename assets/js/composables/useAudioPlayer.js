import { computed, onBeforeUnmount, ref, toValue } from 'vue'
import { exclusivePlayback } from '../utils/exclusivePlayback.js'

/**
 * Plays a sound from a URL made on the first play or seek, so a page of sounds loads no audio until one is listened to.
 * One sound plays at a time on the page (#1549).
 *
 * @param {() => string|Promise<string>} loadUrl
 * @param {import('vue').MaybeRefOrGetter<number>} durationSeconds the measured length, for the progress before loading;
 *   0 or null when nothing measured it, as for a Band Space file (#1431): the sound's own length counts once loaded
 * @param {() => void} [release] frees what loadUrl made, once the player is gone
 */
export function useAudioPlayer(loadUrl, durationSeconds = 0, release = () => {}) {
  const isPlaying = ref(false)
  const isLoading = ref(false)
  const hasFailed = ref(false)
  const currentSeconds = ref(0)
  /** The sound's own length, read once it has loaded. */
  const loadedSeconds = ref(0)
  const totalSeconds = computed(() => toValue(durationSeconds) || loadedSeconds.value)

  const progress = computed(() => {
    const duration = totalSeconds.value
    return duration > 0 ? Math.min(1, currentSeconds.value / duration) : 0
  })

  let audio = null
  /** A sound that loads after the player is gone keeps nothing. */
  let isUnmounted = false
  /** Shared by every caller while the sound loads, so seeking early cannot load it twice. */
  let loading = null

  async function togglePlayback() {
    if (isPlaying.value) {
      audio.pause()
      return
    }

    if (!audio && !(await load())) {
      return
    }

    try {
      await audio.play()
    } catch (e) {
      // Paused by another player before it had started: nothing failed.
      if (e?.name === 'AbortError') return
      console.error('Failed to play the sound:', e)
      hasFailed.value = true
    }
  }

  function load() {
    loading ??= createAudio().finally(() => {
      loading = null
    })

    return loading
  }

  async function createAudio() {
    isLoading.value = true
    try {
      const url = await loadUrl()
      if (isUnmounted) {
        release()
        return false
      }
      const element = new Audio(url)
      element.addEventListener('play', () => {
        isPlaying.value = true
        exclusivePlayback.started(element)
      })
      element.addEventListener('pause', () => {
        isPlaying.value = false
        exclusivePlayback.stopped(element)
      })
      element.addEventListener('timeupdate', () => (currentSeconds.value = element.currentTime))
      element.addEventListener('loadedmetadata', () => {
        if (Number.isFinite(element.duration)) loadedSeconds.value = element.duration
      })
      element.addEventListener('ended', () => {
        isPlaying.value = false
        currentSeconds.value = 0
      })
      element.addEventListener('error', () => (hasFailed.value = true))
      audio = element
      return true
    } catch (e) {
      console.error('Failed to load the sound:', e)
      hasFailed.value = true
      return false
    } finally {
      isLoading.value = false
    }
  }

  async function seek(seconds) {
    currentSeconds.value = seconds
    if (!audio && !(await load())) {
      return
    }
    audio.currentTime = seconds
  }

  /** An element that failed keeps its error, so the sound is loaded again from the start. */
  function retry() {
    discardAudio()
    hasFailed.value = false
    return togglePlayback()
  }

  function discardAudio() {
    if (audio) {
      audio.pause()
      // Ends a stream still downloading rather than leaving it to the garbage collector.
      audio.removeAttribute('src')
      audio.load()
      // load() drops the `pause` event on its way, and a sound that breaks as it plays sends none.
      isPlaying.value = false
      exclusivePlayback.stopped(audio)
      audio = null
    }
    release()
  }

  onBeforeUnmount(() => {
    isUnmounted = true
    discardAudio()
  })

  return {
    isPlaying,
    isLoading,
    hasFailed,
    currentSeconds,
    totalSeconds,
    progress,
    togglePlayback,
    seek,
    retry
  }
}
