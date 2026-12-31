<template>
  <!-- Paste and drop are caught on the whole composer, before the editor sees them, so an image
       never lands in the text as markup (#973). -->
  <div
    class="border-t border-surface-200 dark:border-surface-700 p-4 short:py-2"
    @paste.capture="handlePaste"
    @dragover.prevent
    @drop.prevent="handleDrop"
  >
    <Message v-if="sendError" severity="error" :closable="false" class="mb-2">
      {{ sendError }}
    </Message>

    <Message v-if="attachmentError" severity="warn" :closable="false" class="mb-2">
      {{ attachmentError }}
    </Message>

    <Message v-if="recorder.error.value" severity="warn" :closable="false" class="mb-2">
      {{ recorder.error.value }}
    </Message>

    <!-- Always there, as a live region is only read when it changes. Without the time, which would be every second. -->
    <p class="sr-only" role="status">
      {{ voiceNoteStatus }}
    </p>

    <!-- What the parent wants said about the draft, such as the message it answers (#1377). -->
    <slot />

    <div v-if="image" class="relative mb-2 inline-block">
      <img
        :src="image.previewUrl"
        :alt="t('band_space_chat.composer.image_alt')"
        class="h-20 w-20 rounded-md object-cover border border-surface-200 dark:border-surface-700"
      />
      <button
        type="button"
        class="touch-target absolute -right-2 -top-2 flex size-6 cursor-pointer items-center justify-center rounded-full bg-surface-100 text-surface-600 hover:bg-surface-200 focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-primary-500 disabled:cursor-not-allowed disabled:opacity-60 dark:bg-surface-800 dark:text-surface-300 dark:hover:bg-surface-700"
        :aria-label="t('band_space_chat.composer.remove_image')"
        :disabled="isSending"
        @click="takeImageOut"
      >
        <i class="pi pi-times text-xs" aria-hidden="true" />
      </button>
    </div>

    <ChatComposerAttachments
      v-if="attachments.length > 0"
      :attachments="attachments"
      :disabled="isSending"
      @remove="removeAttachment"
    />

    <!-- While recording, the row is the recording: nothing else can be added to a voice note (#974). -->
    <div v-if="recorder.isRecording.value" class="flex gap-2 items-center">
      <Button
        icon="pi pi-trash"
        severity="secondary"
        outlined
        class="shrink-0 pointer-coarse:size-11!"
        :aria-label="t('band_space_chat.composer.cancel_voice_note')"
        @click="recorder.cancel()"
      />
      <div class="flex min-w-0 flex-1 items-center gap-2 self-stretch rounded-md border border-surface-200 dark:border-surface-700 px-3 text-sm">
        <span class="h-2.5 w-2.5 shrink-0 animate-pulse rounded-full bg-red-600" aria-hidden="true" />
        <!-- No room for the word on a phone, beside two buttons. -->
        <span class="max-sm:hidden">{{ t('band_space_chat.composer.recording') }}</span>
        <span class="whitespace-nowrap tabular-nums text-surface-600 dark:text-surface-300">
          {{ formatVoiceNoteDuration(recorder.elapsedSeconds.value) }} /
          {{ formatVoiceNoteDuration(MAX_VOICE_NOTE_SECONDS) }}
        </span>
      </div>
      <Button
        icon="pi pi-stop-circle"
        severity="secondary"
        outlined
        class="shrink-0 pointer-coarse:size-11!"
        :aria-label="t('band_space_chat.composer.stop_to_listen')"
        @click="stopToListen"
      />
      <Button
        :id="buttonIds.sendRecording"
        icon="pi pi-send"
        class="shrink-0 pointer-coarse:size-11!"
        :aria-label="t('band_space_chat.composer.send_voice_note')"
        @click="stopAndSendVoiceNote"
      />
    </div>

    <!-- It goes alone, so the text box and the microphone stay away until it is sent or discarded (#1057). -->
    <ChatVoiceNoteDraft
      v-else-if="voiceNoteDraft"
      :key="voiceNoteDraft.playbackUrl"
      :draft="voiceNoteDraft"
      :is-sending="isSending"
      :play-button-id="buttonIds.playDraft"
      :send-button-id="buttonIds.sendDraft"
      @discard="discardVoiceNote"
      @send="sendWaitingVoiceNote"
    />

    <div v-else class="flex gap-2 items-end">
      <ChatComposerMenu
        v-if="canAttach"
        :button-id="buttonIds.add"
        :disabled="isSending"
        @attach="isPickerVisible = true"
        @photo="imageInput?.click()"
        @poll="emit('create-poll')"
      />
      <!-- A button as well as paste and drop: on a phone, the picker is the only way to a photo. -->
      <Button
        v-else-if="media"
        :id="buttonIds.add"
        icon="pi pi-image"
        severity="secondary"
        outlined
        class="shrink-0 pointer-coarse:size-11!"
        :aria-label="t('band_space_chat.composer.add_image')"
        :disabled="isSending"
        @click="imageInput?.click()"
      />
      <input
        v-if="media"
        ref="imageInput"
        type="file"
        class="hidden"
        :accept="ACCEPTED_IMAGE_TYPES.join(',')"
        @change="handleImagePicked"
      />
      <MentionEditor
        ref="composer"
        v-model="content"
        class="flex-1"
        :members="suggestionSource"
        :aria-label="t('band_space_chat.composer.message_label')"
        :placeholder="t('band_space_chat.composer.message_placeholder')"
        editor-class="min-h-[3.5rem] max-h-40 short:min-h-11 rounded-md px-3 py-2"
        submit-on="enter"
        :disabled="isSending"
        @update:model-value="handleTyped"
        @submit="send"
      />
      <!-- Offered on an empty draft only, as on every messaging app: a voice note goes alone. -->
      <Button
        v-if="canRecord && !canSend && !isResolvingLink"
        :id="buttonIds.record"
        icon="pi pi-microphone"
        severity="secondary"
        outlined
        class="shrink-0 pointer-coarse:size-11!"
        :aria-label="t('band_space_chat.composer.record_voice_note')"
        :disabled="isSending"
        @click="recorder.start()"
      />
      <BusyButton
        v-else
        icon="pi pi-send"
        class="shrink-0 pointer-coarse:size-11!"
        :aria-label="t('band_space_chat.composer.send')"
        :busy="isSending || isResolvingLink"
        :disabled="!canSend"
        @click="send"
      />
    </div>

    <ChatAttachmentPicker
      v-if="canAttach && isPickerVisible !== null"
      v-model:visible="isPickerVisible"
      :band-space-id="bandSpaceId"
      :picked-ids="pickedTargets"
      @pick="addAttachment"
    />
  </div>
</template>

<script setup>
import Button from 'primevue/button'
import Message from 'primevue/message'
import { useToast } from 'primevue/usetoast'
import { computed, nextTick, onBeforeUnmount, ref, useId, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'
import bandSpaceChatApi from '../../../api/bandSpace/band-space-chat.js'
import { useUnsentChatDraft } from '../../../composables/useUnsentChatDraft.js'
import { useVoiceRecorder } from '../../../composables/useVoiceRecorder.js'
import { EVERYONE_MEMBER } from '../../../constants/chatMention.js'
import {
  addToDraft,
  canSendDraft,
  draftAfterSend,
  draftIdentifiers,
  draftTargets,
  removeFromDraft
} from '../../../utils/chatAttachmentDraft.js'
import {
  ACCEPTED_IMAGE_TYPES,
  firstImageAmong,
  imageRefusalFor
} from '../../../utils/chatImageDraft.js'
import { attachmentIdentifierForUrl } from '../../../utils/chatPastedUrl.js'
import { chatSendErrorMessage } from '../../../utils/chatSendError.js'
import { formatVoiceNoteDuration, MAX_VOICE_NOTE_SECONDS } from '../../../utils/chatVoiceNote.js'
import { createVoiceNoteSender, unsentVoiceNote } from '../../../utils/chatVoiceNoteDraft.js'
import { focusWhenLost } from '../../../utils/lostFocus.js'
import BusyButton from '../../Global/BusyButton.vue'
import MentionEditor from '../../Global/MentionEditor.vue'
import { windowOnDemand } from '../../Global/windowOnDemand.js'
import ChatComposerAttachments from './ChatComposerAttachments.vue'
import ChatComposerMenu from './ChatComposerMenu.vue'
import ChatVoiceNoteDraft from './ChatVoiceNoteDraft.vue'

const ChatAttachmentPicker = windowOnDemand(() => import('./ChatAttachmentPicker.vue'))

const props = defineProps({
  members: { type: Array, default: () => [] },
  /**
   * Where the message goes, supplied by the parent rather than reached for here: a band's chat sends
   * through the band store, a direct conversation through the message store (#1244).
   */
  sendMessage: { type: Function, required: true },
  /** Which conversation the draft belongs to. Read once: another one mounts another composer. */
  draftKey: { type: Array, required: true },
  /**
   * Which space the picker searches, and by its presence whether « + » offers it, with a poll (#1644) and
   * the photo (#971). A direct conversation has none, and keeps a button of its own for the photo.
   */
  bandSpaceId: { type: String, default: null },
  /**
   * Images and voice notes, on in the band chat. A direct conversation turns them on once the other
   * person has replied, which the server also enforces (#1247).
   */
  media: { type: Boolean, default: false },
  /**
   * Off in a direct conversation (#1244): two people and nobody to mention, and the server leaves an
   * `@` there as plain text.
   */
  mentions: { type: Boolean, default: true }
})

const emit = defineEmits(['sent', 'typing', 'create-poll'])

const router = useRouter()
const { t } = useI18n()
const toast = useToast()

const EMPTY_DRAFT = { content: '', attachments: [], image: null, voiceNote: null }

/**
 * Pasted links still being resolved (#972). Sending, or starting a voice note, waits for them: the URL
 * has already been taken out of the text, so a message sent meanwhile would lose it, and the chip
 * would then land in the next draft instead.
 */
const pendingLinks = ref(0)
const isResolvingLink = computed(() => pendingLinks.value > 0)

const composer = ref(null)
/** What gets sent: the composer's content in the stored `@[uuid]` format, never what is on screen. */
const content = ref('')

/** Each keystroke into a non empty message; the store throttles what actually goes out (#1040). */
function handleTyped(value) {
  if (value.trim() !== '') emit('typing')
}
const sendError = ref('')

/** The Band Space objects this message will point at, see chatAttachmentDraft. */
const attachments = ref([])
/** The image this message will carry (#973), with a local preview URL to revoke once it is gone. */
const image = ref(null)
const imageInput = ref(null)
const canSend = computed(
  () => canSendDraft(content.value, attachments.value) || image.value !== null
)
const attachmentError = ref('')
const isPickerVisible = ref(null)

const canAttach = computed(() => !!props.bandSpaceId)

const recorder = useVoiceRecorder({
  onLimitReached: sendVoiceNote,
  onInterrupted: (recording) => {
    holdRecording(recording)
    focusWhenLost(buttonIds.sendDraft)
  }
})
/** The voice note waiting to be sent, see chatVoiceNoteDraft. */
const voiceNoteDraft = ref(null)
const voiceNotes = createVoiceNoteSender({
  deliver: (file, durationSeconds) =>
    deliver({ ...EMPTY_DRAFT, voiceNote: { file, durationSeconds, hasFailed: true } }),
  onDraftChange: (draft) => {
    voiceNoteDraft.value = draft
  }
})
const voiceNoteStatus = computed(() => {
  if (recorder.isRecording.value) return t('band_space_chat.composer.recording')
  if (!voiceNoteDraft.value) return ''
  return voiceNoteDraft.value.hasFailed
    ? t('band_space_chat.composer.voice_note_not_sent')
    : t('band_space_chat.composer.voice_note_ready')
})

/**
 * For the focus to go back to what started an action when its own button leaves (#1665). Not to the text
 * box, which would bring up the keyboard of a phone.
 */
const buttonIds = {
  add: useId(),
  record: useId(),
  sendRecording: useId(),
  playDraft: useId(),
  sendDraft: useId()
}

// The recording takes the place of the button that started it, then gives it back.
watch(recorder.isRecording, (isRecording) =>
  focusWhenLost(isRecording ? buttonIds.sendRecording : buttonIds.record)
)
const canRecord = computed(() => props.media && recorder.isSupported.value)
const pickedTargets = computed(() => draftTargets(attachments.value))

const suggestionSource = computed(() => (props.mentions ? [EVERYONE_MEMBER, ...props.members] : []))

/**
 * The single way into the draft, whatever found the object. The picker refuses a duplicate and a
 * full list on its own, so the message below is what the next producer gets for free (#972).
 */
function addAttachment(result) {
  const { attachments: next, error } = addToDraft(attachments.value, result)
  attachments.value = next
  attachmentError.value = error ?? ''
}

function removeAttachment(id) {
  attachments.value = removeFromDraft(attachments.value, id)
  attachmentError.value = ''
  focusWhenLost(buttonIds.add)
}

function setImage(file) {
  const refusal = imageRefusalFor(file)
  if (refusal) {
    attachmentError.value = refusal
    return
  }

  removeImage()
  image.value = withPreview(file)
}

function withPreview(file) {
  return { file, previewUrl: URL.createObjectURL(file) }
}

function removeImage() {
  if (image.value) {
    URL.revokeObjectURL(image.value.previewUrl)
  }
  image.value = null
  attachmentError.value = ''
}

function takeImageOut() {
  removeImage()
  focusWhenLost(buttonIds.add)
}

/**
 * Text pastes as it always did. Two pastes are taken over: an image (#973), and a link to an object
 * of this Band Space (#972), which becomes an attachment instead of a raw URL in the text.
 */
function handlePaste(event) {
  // Nothing joins a voice note waiting to be sent: it goes alone.
  if (voiceNoteDraft.value) {
    return
  }

  const file = props.media ? firstImageAmong(event.clipboardData?.files ?? []) : null
  if (file) {
    event.preventDefault()
    event.stopPropagation()
    setImage(file)
    return
  }
  if (!canAttach.value) {
    return
  }

  const pasted = event.clipboardData?.getData('text/plain') ?? ''
  const identifier = attachmentIdentifierForUrl(pasted, {
    origin: window.location.origin,
    bandSpaceId: props.bandSpaceId,
    resolve: (path) => router.resolve(path)
  })
  if (identifier) {
    event.preventDefault()
    event.stopPropagation()
    attachPastedLink(identifier, pasted.trim())
  }
}

/**
 * The server decides, since the link may name something this member cannot point at. When it says no,
 * the link goes back into the text where it was pasted, or at the end if the caret has moved away.
 */
async function attachPastedLink(identifier, url) {
  pendingLinks.value++
  try {
    addAttachment(await bandSpaceChatApi.getAttachmentPreview(props.bandSpaceId, identifier))
  } catch {
    if (!composer.value?.insertText(url)) {
      content.value = content.value === '' ? url : `${content.value} ${url}`
    }
  } finally {
    pendingLinks.value--
  }
}

function handleDrop(event) {
  if (voiceNoteDraft.value) {
    return
  }

  const file = props.media ? firstImageAmong(event.dataTransfer?.files ?? []) : null
  if (file) {
    setImage(file)
  }
}

function handleImagePicked(event) {
  const [file] = event.target.files ?? []
  if (file) {
    setImage(file)
  }
  // Cleared so picking the same photo again after removing it still fires a change.
  event.target.value = ''
}

function currentDraft() {
  const { file, durationSeconds, hasFailed } = voiceNoteDraft.value ?? {}

  return {
    content: content.value,
    attachments: attachments.value,
    image: image.value?.file ?? null,
    voiceNote: file ? { file, durationSeconds, hasFailed } : null
  }
}

function putBack(draft) {
  content.value = draft.content
  attachments.value = draft.attachments
  image.value = draft.image && withPreview(draft.image)
  if (draft.voiceNote) voiceNotes.restore(draft.voiceNote)
}

// Before the hook below, which empties what it keeps.
const { isSending, whileSending, keepIfLeft } = useUnsentChatDraft({
  draftKey: props.draftKey,
  isBlank: () => !canSend.value && !voiceNoteDraft.value,
  currentDraft,
  putBack,
  onFailedAfterLeaving: (e) =>
    toast.add({ severity: 'error', summary: chatSendErrorMessage(e), life: 5000 })
})

onBeforeUnmount(() => {
  removeImage()
  voiceNotes.dispose()
})

async function send() {
  if (!canSend.value || isSending.value || isResolvingLink.value) {
    return
  }

  const wasSent = await deliver(currentDraft())

  // The text, the references and the image leave together and stay together: a failure keeps them
  // all, so the retry is one click rather than a search for each object again.
  attachments.value = draftAfterSend(attachments.value, wasSent)
  if (wasSent) {
    content.value = ''
    removeImage()
    emit('sent')
  }
  // Sending turned the text box off, whether it went out or not.
  await focusTextBox()
}

async function stopAndSendVoiceNote() {
  const recording = await recorder.stop()
  if (recording) {
    await sendVoiceNote(recording)
  }
}

async function stopToListen() {
  const recording = await recorder.stop()
  if (!recording) return
  holdRecording(recording)
  focusWhenLost(buttonIds.playDraft)
}

/** Here, or with the unsent drafts when the conversation was left before the recording ended (#1683). */
function holdRecording(recording) {
  const voiceNote = unsentVoiceNote(recording, recorder.elapsedSeconds.value)
  if (!keepIfLeft({ ...EMPTY_DRAFT, voiceNote })) voiceNotes.restore(voiceNote)
}

/** The five minute limit sends through here too, so its failure is kept for a resend as well. */
async function sendVoiceNote(recording) {
  const wasSent = await voiceNotes.send(recording, recorder.elapsedSeconds.value)
  if (wasSent) emit('sent')
  focusWhenLost(wasSent ? buttonIds.record : buttonIds.sendDraft)
}

async function sendWaitingVoiceNote() {
  recorder.error.value = ''
  if (await voiceNotes.sendDraft()) {
    emit('sent')
    focusWhenLost(buttonIds.record)
  }
}

function discardVoiceNote() {
  voiceNotes.discard()
  sendError.value = ''
  recorder.error.value = ''
  focusWhenLost(buttonIds.record)
}

async function focusTextBox() {
  await nextTick()
  composer.value?.focus()
}

// Picking a message to answer puts the member in the text box (#1377); another screen can hand the
// draft a chip (#1548).
defineExpose({ focus: focusTextBox, attach: addAttachment })

/**
 * @param {object} draft as currentDraft() gives it
 * @returns {Promise<boolean>} whether the message went out
 */
async function deliver(draft) {
  sendError.value = ''
  attachmentError.value = ''

  try {
    await whileSending(draft, () =>
      props.sendMessage(draft.content, draftIdentifiers(draft.attachments), mediaOf(draft))
    )
    return true
  } catch (e) {
    sendError.value = chatSendErrorMessage(e)
    return false
  }
}

function mediaOf({ image: imageFile, voiceNote }) {
  if (imageFile) return { image: imageFile }
  return voiceNote ? { voiceNote: voiceNote.file } : null
}
</script>
