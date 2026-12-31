<template>
  <ChatMediaFailure
    v-if="player.hasFailed"
    :button-id="retryButtonId"
    :message="labels.failed"
    @retry="player.retry()"
  />
  <div v-else ref="controls" class="flex max-w-full items-center gap-3">
    <!-- Busy rather than disabled while the sound loads, which would drop the focus. -->
    <button
      :id="playButtonId"
      type="button"
      class="touch-target flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-current/15 transition-colors hover:bg-current/25 aria-busy:opacity-60"
      :aria-label="player.isPlaying ? labels.pause : labels.play"
      :aria-busy="player.isLoading"
      @click="player.togglePlayback"
    >
      <i class="pi" :class="player.isLoading ? 'pi-spin pi-spinner' : player.isPlaying ? 'pi-pause' : 'pi-play'" aria-hidden="true" />
    </button>
    <!-- The bar is what is seen, filling as the sound plays. The range input lies on top of it, invisible, so pointer and
         keyboard seeking and the screen reader all come with it. -->
    <div class="relative h-9 min-w-0 flex-1 rounded has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-current">
      <slot :progress="shownProgress">
        <div class="absolute inset-x-0 top-1/2 h-1 -translate-y-1/2 overflow-hidden rounded-full bg-current/35">
          <div class="h-full rounded-full bg-current" :style="{ width: `${shownProgress * 100}%` }" />
        </div>
      </slot>
      <!-- A finger held on it moves through the sound: the message's own long press stays out of it (#1681). -->
      <input
        type="range"
        class="absolute inset-0 h-full w-full cursor-pointer opacity-0 pointer-coarse:-top-1 pointer-coarse:h-11"
        min="0"
        :max="player.totalSeconds"
        step="0.1"
        :value="shownSeconds"
        :aria-label="labels.position"
        :aria-valuetext="formatVoiceNoteDuration(shownSeconds)"
        @pointerdown.stop
        @contextmenu.stop
        @input="draggedSeconds = Number($event.target.value)"
        @change="seekTo(Number($event.target.value))"
      />
    </div>
    <!-- Not for a screen reader: the messages are a live region, which would read it every second. The bar says it. -->
    <span v-if="time" aria-hidden="true" class="shrink-0 text-xs tabular-nums opacity-80">{{ time }}</span>
  </div>
</template>

<script setup>
import { computed, ref, useId, useTemplateRef, watch } from 'vue'
import { formatVoiceNoteDuration, playerTimeLabel } from '../../../utils/chatVoiceNote.js'
import { focusWhenLost } from '../../../utils/lostFocus.js'
import ChatMediaFailure from './ChatMediaFailure.vue'

/**
 * The chat's audio player, for a voice note (#974) and an audio file card (#1549). The default slot draws what fills as
 * it plays, a plain bar unless the caller has a waveform.
 */
const props = defineProps({
  /** What useAudioPlayer returns, wrapped in reactive(). */
  player: { type: Object, required: true },
  /** `play`, `pause` and `position` for the screen reader, and `failed` in place of a sound that did not load. */
  labels: { type: Object, required: true },
  /** The length beside how far it has played, for a sound nobody measured before it loads. */
  withTotal: { type: Boolean, default: false },
  /** For the parent to give the play button the focus. */
  buttonId: { type: String, default: null }
})

const playButtonId = props.buttonId ?? useId()
const retryButtonId = useId()
const controls = useTemplateRef('controls')
// Each of the two replaces the other. A sound can fail while it plays, the reader gone elsewhere.
watch(
  () => props.player.hasFailed,
  (hasFailed) => {
    if (!hasFailed) focusWhenLost(playButtonId)
    else if (controls.value?.contains(document.activeElement)) focusWhenLost(retryButtonId)
  }
)

/**
 * Where the bar is while it is dragged. The sound moves once it is let go, so a streamed file is not asked for a range
 * at every step of the drag.
 */
const draggedSeconds = ref(null)
const shownSeconds = computed(() => draggedSeconds.value ?? props.player.currentSeconds)
const shownProgress = computed(() =>
  draggedSeconds.value === null
    ? props.player.progress
    : Math.min(1, draggedSeconds.value / props.player.totalSeconds)
)

function seekTo(seconds) {
  draggedSeconds.value = null
  props.player.seek(seconds)
}

const time = computed(() =>
  playerTimeLabel(
    {
      currentSeconds: shownSeconds.value,
      totalSeconds: props.player.totalSeconds,
      isPlaying: props.player.isPlaying
    },
    { withTotal: props.withTotal }
  )
)
</script>
