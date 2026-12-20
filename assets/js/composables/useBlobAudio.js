import { useAudioPlayer } from './useAudioPlayer.js'

/**
 * Plays a sound fetched whole into a blob, on the first play or seek. Voice notes (#974), « Avant, après » (#1410)
 * and the files attached to a song (#1431). Left from before the API served byte ranges (#1549): these could stream
 * through useAudioPlayer now.
 *
 * @param {() => Promise<Blob>} fetchBlob
 * @param {import('vue').MaybeRefOrGetter<number>} durationSeconds see useAudioPlayer
 */
export function useBlobAudio(fetchBlob, durationSeconds) {
  let objectUrl = null

  return useAudioPlayer(
    async () => {
      objectUrl = URL.createObjectURL(await fetchBlob())
      return objectUrl
    },
    durationSeconds,
    () => {
      if (objectUrl) URL.revokeObjectURL(objectUrl)
    }
  )
}
