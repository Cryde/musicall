<template>
  <section class="flex flex-col gap-2 min-w-0" :aria-label="t('band_space_tech_rider.patch_dock.label')">
    <div class="flex flex-wrap items-center gap-3">
      <h4 class="font-semibold text-sm">{{ t('band_space_tech_rider.patch_dock.title') }}</h4>
      <div v-if="patchItems.length > 1" class="flex items-center gap-2 ml-auto">
        <span :id="`${uid}-section`" class="text-xs">{{ t('band_space_tech_rider.patch_dock.section') }}</span>
        <Select
          :model-value="currentItem.id"
          :options="patchItems"
          option-label="title"
          option-value="id"
          size="small"
          :aria-labelledby="`${uid}-section`"
          @update:model-value="(id) => (chosenId = id)"
        />
      </div>
    </div>

    <Message v-if="notice" severity="warn" :closable="false">{{ notice }}</Message>

    <div
      v-if="!currentItem"
      class="flex flex-wrap items-center gap-3 rounded-lg border border-dashed border-surface-300 dark:border-surface-600 p-3 text-sm"
    >
      <span class="text-surface-600 dark:text-surface-300">{{ t('band_space_tech_rider.patch_dock.none') }}</span>
      <Button
        v-if="!readOnly"
        :label="t('band_space_tech_rider.patch_dock.create')"
        icon="pi pi-plus"
        size="small"
        :loading="isCreating"
        @click="createPatchList"
      />
    </div>
    <!-- The patch list section's own editor, so the dock and the section are the same grid with the
         same autosave. Only one of the two is ever mounted: the section panel shows one section. -->
    <RiderPatchListEditor
      v-else
      ref="editorRef"
      :key="currentItem.id"
      :band-space-id="bandSpaceId"
      :rider-id="riderId"
      :item-id="currentItem.id"
      :patch-list="currentItem.patch_list"
      :update-datetime="currentItem.update_datetime"
      :read-only="readOnly"
      :element-names="elementNames"
      :highlighted-element-id="highlightedElementId"
      @row-hover="(elementId) => emit('row-hover', elementId)"
    />
  </section>
</template>

<script setup>
import Button from 'primevue/button'
import Message from 'primevue/message'
import Select from 'primevue/select'
import { useToast } from 'primevue/usetoast'
import { computed, nextTick, ref, useId } from 'vue'
import { useI18n } from 'vue-i18n'
import { useBandTechRidersStore } from '../../../../store/bandSpace/bandSpaceTechRiders.js'
import RiderPatchListEditor from '../RiderPatchListEditor.vue'

/**
 * The rider's patch list, under the stage (#1466). It writes the first patch list section, or the
 * one picked when there are several, and offers to create one when there is none.
 */
const props = defineProps({
  bandSpaceId: { type: String, required: true },
  riderId: { type: String, required: true },
  readOnly: { type: Boolean, default: false },
  /** The plot's element names by id, for the rows linked to one. */
  elementNames: { type: Object, default: () => ({}) },
  highlightedElementId: { type: String, default: null }
})

/** `created` once a new patch list is ready to take the rows of the elements already placed. */
const emit = defineEmits(['row-hover', 'created'])

const { t } = useI18n()
const toast = useToast()
const uid = useId()
const techRidersStore = useBandTechRidersStore()

const editorRef = ref(null)
const chosenId = ref(null)
const isCreating = ref(false)
const notice = ref(null)

const patchItems = computed(() =>
  (techRidersStore.activeTechRider?.items ?? [])
    .filter((item) => item.type === 'patch_list')
    .sort((a, b) => a.position - b.position)
)

const currentItem = computed(
  () => patchItems.value.find((item) => item.id === chosenId.value) ?? patchItems.value[0] ?? null
)

/** The rows of the list on screen, or null while there is none. */
const rows = computed(() =>
  editorRef.value ? { inputs: editorRef.value.inputs, outputs: editorRef.value.outputs } : null
)

/** Says how many rows the limit kept out, rather than dropping them without a word. */
function addRows(added) {
  if (!editorRef.value) return
  const skipped = editorRef.value.addRows(added)
  notice.value =
    skipped > 0
      ? t(
          'band_space_tech_rider.patch_dock.limit',
          { max: editorRef.value.maxRows, count: skipped },
          skipped
        )
      : null
}

function removeRows(test) {
  editorRef.value?.removeRows(test)
}

async function createPatchList() {
  isCreating.value = true
  try {
    const created = await techRidersStore.createItem(props.bandSpaceId, props.riderId, {
      title: t('band_space_tech_rider.section_type.patch_list'),
      type: 'patch_list'
    })
    chosenId.value = created.id
    // The editor mounts on the next render; the rows go in once it is there.
    await nextTick()
    emit('created')
  } catch (e) {
    toast.add({
      severity: 'error',
      summary: t('band_space_tech_rider.common.error'),
      detail: e.message,
      life: 5000
    })
  } finally {
    isCreating.value = false
  }
}

defineExpose({ rows, addRows, removeRows })
</script>
