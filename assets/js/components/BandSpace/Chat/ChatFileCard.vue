<template>
  <div class="flex w-80 max-w-full flex-col gap-1.5 rounded-xl border border-surface-200 bg-surface-0 px-3 py-2.5 text-surface-900 dark:border-surface-700 dark:bg-surface-900 dark:text-surface-0">
    <RouterLink :to="route" class="flex min-w-0 items-center gap-2.5 text-inherit no-underline">
      <i :class="[fileIconClass(file.mime_type, attachment.label), 'shrink-0']" aria-hidden="true" />
      <span class="flex min-w-0 flex-col">
        <span class="truncate font-medium">{{ attachment.label }}</span>
        <span v-if="meta" class="text-xs tabular-nums opacity-80">{{ meta }}</span>
      </span>
    </RouterLink>

    <template v-if="isPlayable">
      <p v-if="player.hasFailed" role="alert" class="m-0 text-xs italic opacity-80">
        {{ t('band_space_chat.message_attachments.file.failed') }}
      </p>
      <ChatAudioPlayer v-else :player="player" :labels="labels" with-total />
    </template>
  </div>
</template>

<script setup>
import { computed, reactive } from 'vue'
import { useI18n } from 'vue-i18n'
import { RouterLink } from 'vue-router'
import bandSpaceFilesApi from '../../../api/bandSpace/band-space-files.js'
import { useAudioPlayer } from '../../../composables/useAudioPlayer.js'
import { attachedFileAction, FILE_ACTIONS } from '../../../utils/attachedFileAction.js'
import { fileCardMeta } from '../../../utils/chatFileCard.js'
import { fileIconClass } from '../../../utils/fileType.js'
import ChatAudioPlayer from './ChatAudioPlayer.vue'

/**
 * A file in the chat (#1549): its type, its size and its version, and a sound plays in place.
 */
const props = defineProps({
  /** One attachment of a ChatMessage carrying `file`, straight from the API. */
  attachment: { type: Object, required: true },
  bandSpaceId: { type: String, required: true },
  /** The file in « Fichiers ». */
  route: { type: Object, required: true }
})

const { t } = useI18n()

const file = computed(() => props.attachment.file)
const meta = computed(() => fileCardMeta(file.value))
const isPlayable = computed(
  () =>
    attachedFileAction(
      { mime_type: file.value.mime_type, original_name: props.attachment.label },
      { canReadTabs: false }
    ) === FILE_ACTIONS.PLAY
)

// Streamed, so it starts before the whole file is in. Pinned to the version the card shows, so the ranges a seek asks
// for keep coming from the same file if a new version is uploaded meanwhile.
const player = reactive(
  useAudioPlayer(() =>
    bandSpaceFilesApi.versionDownloadUrl(
      props.bandSpaceId,
      props.attachment.target_id,
      file.value.version_number
    )
  )
)
const labels = computed(() => ({
  play: t('band_space_chat.message_attachments.file.play', { name: props.attachment.label }),
  pause: t('band_space_chat.message_attachments.file.pause', { name: props.attachment.label }),
  position: t('band_space_chat.message_attachments.file.position', { name: props.attachment.label })
}))
</script>
