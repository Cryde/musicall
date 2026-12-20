/**
 * One sound at a time (#1549): a player that starts pauses the one already playing, a voice note as well as a file.
 *
 * @returns {{ started: (player: { pause: () => void }) => void, stopped: (player: object) => void }}
 */
export function createExclusivePlayback() {
  let playing = null

  return {
    started(player) {
      if (playing && playing !== player) {
        playing.pause()
      }
      playing = player
    },
    stopped(player) {
      if (playing === player) {
        playing = null
      }
    }
  }
}

/** The page's, shared by every player useAudioPlayer makes. */
export const exclusivePlayback = createExclusivePlayback()
