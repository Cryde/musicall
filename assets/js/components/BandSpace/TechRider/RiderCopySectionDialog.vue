<template>
  <Dialog
    v-model:visible="visible"
    modal
    :header="t('band_space_tech_rider.add_section.copy')"
    :style="{ width: '36rem' }"
    :breakpoints="{ '40rem': '95vw' }"
    @show="reset"
    @after-hide="handleAfterHide"
  >
    <div class="flex flex-col gap-4">
      <p class="text-sm text-surface-600 dark:text-surface-300">
        {{ t('band_space_tech_rider.copy_section.hint') }}
      </p>

      <div class="flex flex-col gap-2">
        <label for="rider-copy-source" class="text-sm font-medium">
          {{ t('band_space_tech_rider.copy_section.rider_label') }}
        </label>
        <Select
          v-model="sourceRiderId"
          input-id="rider-copy-source"
          :options="riderGroups"
          option-label="name"
          option-value="id"
          option-group-label="label"
          option-group-children="items"
          :placeholder="t('band_space_tech_rider.copy_section.rider_placeholder')"
          class="w-full"
          :disabled="copyingId !== null"
          @update:model-value="loadSections"
        >
          <template #optiongroup="{ option }">
            <span class="text-xs font-semibold uppercase tracking-wide text-surface-500">
              {{ option.label }}
            </span>
          </template>
        </Select>
      </div>

      <div v-if="isLoading" class="py-6 flex justify-center">
        <ProgressSpinner style="width: 2rem; height: 2rem" />
      </div>

      <Message v-else-if="loadError" severity="error" :closable="false">{{ loadError }}</Message>

      <template v-else-if="sourceRiderId">
        <p v-if="sections.length === 0" class="py-4 text-center text-surface-600 dark:text-surface-300">
          {{ t('band_space_tech_rider.workspace.no_sections') }}
        </p>

        <div v-else class="flex flex-col gap-2">
          <span id="rider-copy-sections" class="text-sm font-medium">
            {{ t('band_space_tech_rider.copy_section.sections_label') }}
          </span>
          <Message v-if="copyError" severity="error" :closable="false">{{ copyError }}</Message>
          <ul aria-labelledby="rider-copy-sections" class="flex flex-col gap-1 max-h-80 overflow-y-auto">
            <li v-for="section in sections" :key="section.id">
              <button
                type="button"
                class="w-full flex items-center gap-3 px-3 py-2 rounded-lg text-left cursor-pointer hover:bg-surface-100 dark:hover:bg-surface-800 disabled:cursor-default disabled:opacity-60 focus-visible:outline-2 focus-visible:outline-offset-[-2px] focus-visible:outline-primary-500"
                :disabled="copyingId !== null"
                @click="copy(section)"
              >
                <i
                  :class="['pi', riderSectionTypeIcon(section.type), 'text-surface-500 shrink-0']"
                  aria-hidden="true"
                />
                <span class="flex-1 min-w-0 flex flex-col">
                  <span class="truncate font-medium">{{ sectionTitle(section) }}</span>
                  <span class="text-xs text-surface-600 dark:text-surface-300">
                    {{ sectionDetail(section) }}
                  </span>
                </span>
                <i v-if="copyingId === section.id" class="pi pi-spin pi-spinner shrink-0" aria-hidden="true" />
              </button>
            </li>
          </ul>
        </div>
      </template>
    </div>
  </Dialog>
</template>

<script setup>
import Dialog from 'primevue/dialog'
import Message from 'primevue/message'
import ProgressSpinner from 'primevue/progressspinner'
import Select from 'primevue/select'
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import bandSpaceTechRidersApi from '../../../api/bandSpace/band-space-tech-riders.js'
import { riderSectionTypeIcon, riderSectionTypeLabel } from '../../../constants/techRider.js'
import { useBandTechRidersStore } from '../../../store/bandSpace/bandSpaceTechRiders.js'
import { isRepeatedSection } from '../../../utils/riderWorkspace.js'

/**
 * « Copier depuis un autre rider » (#1497): a rider of the space, archived or not, then one of its
 * sections, copied to the end of this rider with its title.
 */
const props = defineProps({
  bandSpaceId: { type: String, required: true },
  riderId: { type: String, required: true },
  /** `{ live, archived }`, from copySourceRiders. */
  sources: { type: Object, required: true },
  /** The types already in this rider, so a second contacts section is flagged as such. */
  presentTypes: { type: Array, default: () => [] }
})

const emit = defineEmits(['copied'])
const visible = defineModel('visible', { type: Boolean, default: false })

const { t } = useI18n()
const techRidersStore = useBandTechRidersStore()

const sourceRiderId = ref(null)
const sections = ref([])
const isLoading = ref(false)
const loadError = ref(null)
const copyingId = ref(null)
const copyError = ref(null)

let requestId = 0
// Announced once the dialog is gone: it hands focus back to the add button as it closes, and the
// new section's heading must take it after that.
let copiedItemId = null

const riderGroups = computed(() => {
  const groups = []
  if (props.sources.live.length > 0) groups.push({ label: '', items: props.sources.live })
  if (props.sources.archived.length > 0) {
    groups.push({
      label: t('band_space_tech_rider.selector.archives'),
      items: props.sources.archived
    })
  }
  return groups
})

/** Read through the API, not the store: the store's open rider is the one being edited. */
async function loadSections(riderId) {
  const currentRequest = ++requestId
  sections.value = []
  copyError.value = null
  loadError.value = null
  if (!riderId) return

  isLoading.value = true
  try {
    const rider = await bandSpaceTechRidersApi.getTechRider(props.bandSpaceId, riderId)
    if (currentRequest !== requestId) return
    sections.value = rider.items
  } catch (e) {
    if (currentRequest !== requestId) return
    loadError.value = e.message
  } finally {
    if (currentRequest === requestId) isLoading.value = false
  }
}

/** Reopened, it starts over; with a single rider to copy from, that rider is already picked. */
function reset() {
  const riders = [...props.sources.live, ...props.sources.archived]
  sourceRiderId.value = riders.length === 1 ? riders[0].id : null
  loadSections(sourceRiderId.value)
}

function sectionTitle(section) {
  return section.is_included
    ? section.title
    : t('band_space_tech_rider.workspace.hidden_option', { title: section.title })
}

function sectionDetail(section) {
  const label = riderSectionTypeLabel(section.type)
  return isRepeatedSection(section.type, props.presentTypes)
    ? `${label} · ${t('band_space_tech_rider.add_section.already_present')}`
    : label
}

async function copy(section) {
  copyingId.value = section.id
  copyError.value = null
  try {
    const copied = await techRidersStore.copyItem(props.bandSpaceId, props.riderId, section.id)
    copiedItemId = copied.id
    visible.value = false
  } catch (e) {
    copyError.value = e.message
  } finally {
    copyingId.value = null
  }
}

function handleAfterHide() {
  if (copiedItemId) emit('copied', copiedItemId)
  copiedItemId = null
}
</script>
