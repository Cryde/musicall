<template>
  <div class="flex items-center gap-2">
    <Button
      icon="pi pi-trash"
      severity="secondary"
      outlined
      class="shrink-0 pointer-coarse:size-11!"
      :aria-label="t('band_space_chat.composer.discard_voice_note')"
      :disabled="isSending"
      @click="emit('discard')"
    />
    <div
      class="flex min-w-0 flex-1 flex-col justify-center self-stretch rounded-md border border-surface-200 pr-3 pl-1 dark:border-surface-700"
      :class="{ 'py-1': draft.hasFailed }"
    >
      <span v-if="draft.hasFailed" class="pl-2 text-xs">
        {{ t('band_space_chat.composer.voice_note_not_sent') }}
      </span>
      <ChatAudioPlayer :button-id="playButtonId" :player="audio" :labels="labels" />
    </div>
    <!-- A spinner rather than `loading`, which disables the button and so drops the focus a failed send
         should leave on it. A second click is refused by the sender instead. -->
    <Button
      :id="sendButtonId"
      :icon="sendIcon"
      class="shrink-0 pointer-coarse:size-11!"
      :aria-label="draft.hasFailed ? t('band_space_chat.composer.resend_voice_note') : t('band_space_chat.composer.send_voice_note')"
      @click="emit('send')"
    />
  </div>
</template>

<script setup>
import Button from 'primevue/button'
import { computed, reactive } from 'vue'
import { useI18n } from 'vue-i18n'
import { useAudioPlayer } from '../../../composables/useAudioPlayer.js'
import { voiceNoteLabels } from '../../../utils/chatVoiceNote.js'
import ChatAudioPlayer from './ChatAudioPlayer.vue'

/**
 * A voice note waiting in the composer: stopped to be heard first (#1681), cut short, or one that could not
 * be sent (#1057). Mounted anew for each note.
 */
const props = defineProps({
  /** A VoiceNoteDraft, see chatVoiceNoteDraft. */
  draft: { type: Object, required: true },
  isSending: { type: Boolean, default: false },
  /** For the parent to give either of them the focus. */
  playButtonId: { type: String, required: true },
  sendButtonId: { type: String, required: true }
})

const emit = defineEmits(['discard', 'send'])

const { t } = useI18n()
const audio = reactive(
  useAudioPlayer(
    () => props.draft.playbackUrl,
    () => props.draft.durationSeconds
  )
)
const labels = computed(voiceNoteLabels)
const sendIcon = computed(() => {
  if (props.isSending) return 'pi pi-spin pi-spinner'
  return props.draft.hasFailed ? 'pi pi-refresh' : 'pi pi-send'
})
</script>
