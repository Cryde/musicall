<template>
  <!-- Deleted from Files: the bubble says so rather than offering a dead button. -->
  <span
    v-if="!voiceNote.is_available"
    class="mb-2 last:mb-0 flex items-center gap-2 text-sm italic opacity-80"
  >
    <i class="pi pi-microphone text-xs" aria-hidden="true" />
    {{ t('band_space_chat.voice_note.deleted') }}
  </span>
  <ChatAudioPlayer v-else class="mb-2 w-64 last:mb-0" :player="player" :labels="labels">
    <!-- The envelope fills as the note plays (#974). -->
    <template #default="{ progress }">
      <svg
        class="block h-full w-full"
        :viewBox="`0 0 ${ENVELOPE_WIDTH} ${ENVELOPE_HEIGHT}`"
        preserveAspectRatio="none"
        aria-hidden="true"
      >
        <defs>
          <clipPath :id="clipId">
            <rect :width="ENVELOPE_WIDTH * progress" :height="ENVELOPE_HEIGHT" />
          </clipPath>
        </defs>
        <path :d="envelope" fill="currentColor" opacity="0.35" />
        <path :d="envelope" fill="currentColor" :clip-path="`url(#${clipId})`" />
      </svg>
    </template>
  </ChatAudioPlayer>
</template>

<script setup>
import { computed, reactive, useId } from 'vue'
import { useI18n } from 'vue-i18n'
import { useBlobAudio } from '../../../composables/useBlobAudio.js'
import { voiceNoteEnvelopePath } from '../../../utils/chatVoiceNote.js'
import ChatAudioPlayer from './ChatAudioPlayer.vue'

const ENVELOPE_WIDTH = 170
const ENVELOPE_HEIGHT = 34

const props = defineProps({
  /** The `voice_note` of one ChatMessage, straight from the API. */
  voiceNote: { type: Object, required: true },
  /** Fetches the recording as a blob, from whichever conversation owns it. */
  fetchBlob: { type: Function, required: true }
})

const { t } = useI18n()
const player = reactive(
  useBlobAudio(
    () => props.fetchBlob(props.voiceNote.file_id),
    () => props.voiceNote.duration_seconds
  )
)
const labels = computed(() => ({
  play: t('band_space_chat.voice_note.play'),
  pause: t('band_space_chat.voice_note.pause'),
  position: t('band_space_chat.voice_note.position'),
  failed: t('band_space_chat.voice_note.load_failed')
}))

/** One per player: two notes on a page must not share the clip that shows how far each has played. */
const clipId = `voice-note-clip-${useId()}`
const envelope = computed(() =>
  voiceNoteEnvelopePath(props.voiceNote.peaks ?? [], ENVELOPE_WIDTH, ENVELOPE_HEIGHT)
)
</script>
