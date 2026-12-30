<template>
  <!-- Deleted from Files: the bubble says so rather than drawing a broken image. -->
  <span
    v-if="!image.is_available"
    class="mb-2 last:mb-0 flex items-center gap-2 text-sm italic opacity-80"
  >
    <i class="pi pi-image text-xs" aria-hidden="true" />
    {{ t('band_space_chat.image.deleted') }}
  </span>
  <ChatMediaFailure
    v-else-if="hasFailed"
    class="mb-2 last:mb-0"
    :button-id="retryButtonId"
    :message="t('band_space_chat.image.load_failed')"
    @retry="hasFailed = false"
  />
  <!-- A fixed size until it loads, so the conversation does not move. The limit is on the frame: a share of it
       on the photo would not count in the width of the bubble. -->
  <Image
    v-else
    :src="previewSrc"
    :alt="t('band_space_chat.image.alt')"
    preview
    :preview-button-props="{ id: previewButtonId }"
    class="mb-2 last:mb-0 block max-w-64"
    :image-class="['h-48 rounded-lg object-cover', { 'w-64 bg-current/10': !isLoaded }]"
    loading="lazy"
    :pt="{
      mask: { 'aria-label': t('band_space_chat.image.viewer') },
      original: {
        src: isFullLoaded ? src : previewSrc,
        alt: t('band_space_chat.image.alt'),
        class: 'max-h-[90vh]! max-w-[90vw]! object-contain'
      }
    }"
    @load="handleLoaded"
    @error="hasFailed = true"
    @show="loadFull"
    @hide="focusPreviewButton"
  />
</template>

<script setup>
import Image from 'primevue/image'
import { ref, useId, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { isReducedPhoto } from '../../../utils/chatImagePreview.js'
import { focusWhenLost } from '../../../utils/lostFocus.js'
import ChatMediaFailure from './ChatMediaFailure.vue'

const props = defineProps({
  /** The `image` of one ChatMessage, straight from the API. */
  image: { type: Object, required: true },
  /** Where the conversation that owns the image serves it from. */
  src: { type: String, required: true },
  /** The same photo, smaller: what the bubble shows. */
  previewSrc: { type: String, required: true }
})

const { t } = useI18n()
const hasFailed = ref(false)

const previewButtonId = useId()
const retryButtonId = useId()
// Each of the two buttons replaces the other. A photo fails by itself, so only when it had the focus.
watch(hasFailed, (failed) => {
  const [leavingId, nextId] = failed
    ? [previewButtonId, retryButtonId]
    : [retryButtonId, previewButtonId]
  if (document.activeElement?.id === leavingId) focusWhenLost(nextId)
})

const isLoaded = ref(false)
// The viewer opens on the photo the bubble already has, and sharpens once the full one is here.
const isFullLoaded = ref(false)
let hasMoreToLoad = true

function handleLoaded({ target: preview }) {
  isLoaded.value = true
  hasMoreToLoad = isReducedPhoto(preview)
}

function loadFull() {
  if (!hasMoreToLoad) return
  const full = document.createElement('img')
  full.onload = () => {
    isFullLoaded.value = true
  }
  full.src = props.src
}

// PrimeVue gives the focus back on Escape only. Its close button still has it here, on its way out.
function focusPreviewButton() {
  document.getElementById(previewButtonId)?.focus({ preventScroll: true })
}
</script>
