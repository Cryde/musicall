<template>
  <Dialog
    v-model:visible="visible"
    modal
    dismissableMask
    :header="dateStep ? t('band_space_chat.picker.date_step.header') : t('band_space_chat.picker.header')"
    :style="{ width: '38rem' }"
    :breakpoints="{ '40rem': '95vw' }"
    :close-button-props="{ 'aria-label': t('band_space_chat.picker.close') }"
    content-class="p-0!"
    @show="handleShow"
  >
    <!-- A recurring agenda entry is one card per date (#1547), so it asks which one before joining. -->
    <div v-if="dateStep" class="border-t border-surface p-4">
      <p ref="dateIntro" tabindex="-1" class="m-0 mb-3 text-sm text-surface-700 outline-none dark:text-surface-200">
        {{ t('band_space_chat.picker.date_step.intro', { title: dateStep.title }) }}
      </p>

      <Message v-if="dateStep.error" severity="error" :closable="false" class="mb-3">
        {{ t('band_space_chat.picker.date_step.error') }}
      </Message>
      <!-- Always there, as a live region is only read when it changes. -->
      <div role="status">
        <p
          v-if="!dateStep.error && !dateStep.isLoading && dateStep.occurrences.length === 0"
          class="m-0 text-sm text-surface-600 dark:text-surface-300"
        >
          {{ t('band_space_chat.picker.date_step.none') }}
        </p>
      </div>

      <ul
        v-if="dateStep.occurrences.length > 0"
        role="radiogroup"
        class="m-0 flex list-none flex-col gap-2 p-0"
        :aria-label="t('band_space_chat.picker.date_step.dates_label', { title: dateStep.title })"
      >
        <li v-for="(occurrence, index) in dateStep.occurrences" :key="occurrence.metadata.occurrence_date">
          <label
            class="flex cursor-pointer items-center gap-3 rounded-lg border px-3 py-2"
            :class="
              dateStep.chosen === occurrence.metadata.occurrence_date
                ? 'border-primary bg-primary-50 dark:bg-primary-900/30'
                : 'border-surface-200 dark:border-surface-700'
            "
          >
            <RadioButton
              v-model="dateStep.chosen"
              :value="occurrence.metadata.occurrence_date"
              :name="radioName"
            />
            <span class="flex min-w-0 flex-1 flex-col">
              <span class="font-semibold">{{ agendaDayLabel(occurrence.datetime, occurrence.is_all_day) }}</span>
              <span class="text-sm text-surface-600 dark:text-surface-300">{{ agendaHoursLabel(occurrence) }}</span>
            </span>
            <span
              v-if="index === 0"
              class="shrink-0 rounded-md bg-primary-100 px-1.5 py-0.5 text-xs font-semibold text-primary-800 dark:bg-primary-900/50 dark:text-primary-200"
            >
              {{ t('band_space_chat.picker.date_step.next') }}
            </span>
          </label>
        </li>
      </ul>

      <p v-if="dateStep.isLoading && dateStep.occurrences.length === 0" class="m-0 mt-3 text-sm text-surface-600 dark:text-surface-300" aria-live="polite">
        <i class="pi pi-spin pi-spinner mr-2 text-xs" aria-hidden="true" />{{ t('band_space_chat.picker.date_step.loading') }}
      </p>
      <BusyButton
        v-else-if="dateStep.hasMore || dateStep.error"
        :label="t('band_space_chat.picker.date_step.more')"
        icon="pi pi-angle-down"
        :busy="dateStep.isLoading"
        severity="secondary"
        text
        size="small"
        class="mt-2"
        @click="loadDates"
      />
    </div>

    <div v-else class="flex w-full items-center px-4 pt-1 pb-3">
      <IconField class="flex-1">
        <InputIcon class="pi pi-search text-surface-500 dark:text-surface-300" />
        <InputText
          ref="searchInput"
          v-model="query"
          autofocus
          class="w-full"
          role="combobox"
          aria-autocomplete="list"
          :aria-label="t('band_space_chat.picker.search_label')"
          :aria-expanded="flatResults.length > 0"
          :aria-controls="flatResults.length > 0 ? listboxId : undefined"
          :aria-activedescendant="activeOptionId"
          :placeholder="t('band_space_chat.picker.search_placeholder')"
          @keydown.down.prevent="moveActive(1)"
          @keydown.up.prevent="moveActive(-1)"
          @keydown.enter.prevent="pickActiveResult"
        />
      </IconField>
    </div>

    <div v-if="!dateStep" class="border-t border-surface p-4">
      <!-- Before the list rather than after: the reason the rows stopped responding has to be read
           before they are clicked, not once nothing happens. -->
      <Message v-if="isFull" severity="warn" :closable="false" class="mb-3">
        {{ fullDraftMessage() }} {{ t('band_space_chat.picker.remove_one') }}
      </Message>
      <Message v-if="pickError" severity="error" :closable="false" class="mb-3">
        {{ pickError }}
      </Message>

      <BandSpaceSearchResults
        :groups="groups"
        :recents="recents"
        :is-loading-recents="isLoadingRecents"
        :selected-type="selectedType"
        :order="order"
        :active-result="activeResult"
        :query="query"
        :is-searching="isSearching"
        :search-error="searchError"
        :has-searched="hasSearched"
        :listbox-id="listboxId"
        :picked-ids="pickedIds"
        :disabled="isFull || isResolving"
        :label="t('band_space_chat.picker.results_label')"
        :picked-label="t('band_space_chat.picker.picked')"
        @select="pick"
        @activate="setActiveResult"
        @toggle-type="toggleType"
        @toggle-order="toggleOrder"
      />
    </div>

    <template #footer>
      <div v-if="dateStep" class="flex w-full items-center justify-end gap-3">
        <Button :label="t('band_space_chat.picker.date_step.cancel')" severity="secondary" text @click="backToSearch" />
        <Button
          :label="t('band_space_chat.picker.date_step.attach')"
          icon="pi pi-paperclip"
          :disabled="!dateStep.chosen"
          @click="attachChosenDate"
        />
      </div>
      <div v-else class="flex w-full items-center justify-between gap-3">
        <span class="text-xs text-surface-600 dark:text-surface-300 tabular-nums" aria-live="polite">
          {{ t('band_space_chat.picker.picked_count', { count: pickedIds.length, max: MAX_CHAT_ATTACHMENTS }) }}
        </span>
        <Button :label="t('band_space_chat.picker.close')" severity="secondary" text @click="visible = false" />
      </div>
    </template>
  </Dialog>
</template>

<script setup>
import Button from 'primevue/button'
import Dialog from 'primevue/dialog'
import IconField from 'primevue/iconfield'
import InputIcon from 'primevue/inputicon'
import InputText from 'primevue/inputtext'
import Message from 'primevue/message'
import RadioButton from 'primevue/radiobutton'
import { computed, nextTick, ref, useId } from 'vue'
import { useI18n } from 'vue-i18n'
import bandSpaceAgendaApi from '../../../api/bandSpace/band-space-agenda.js'
import {
  recentsOrderStorageKey,
  useBandSpaceSearch
} from '../../../composables/useBandSpaceSearch.js'
import { useUserSecurityStore } from '../../../store/user/security.js'
import {
  agendaDayLabel,
  agendaDraftAttachment,
  agendaHoursLabel
} from '../../../utils/chatAgendaCard.js'
import { readUpcomingOccurrences } from '../../../utils/chatAgendaDates.js'
import { fullDraftMessage, MAX_CHAT_ATTACHMENTS } from '../../../utils/chatAttachmentDraft.js'
import { focusWhenLost } from '../../../utils/lostFocus.js'
import BusyButton from '../../Global/BusyButton.vue'
import BandSpaceSearchResults from '../BandSpaceSearchResults.vue'

/**
 * The command palette's search in a different container: it writes a reference into the composer
 * instead of navigating to what it found (#971). Same endpoint, same grouping, same keyboard, which
 * is why nothing here knows how a task differs from a setlist.
 *
 * It stays open after a pick. The cap is five, so picking more than one is the expected case, and
 * the row the member just took says « Joint » where they are already looking.
 */
const props = defineProps({
  bandSpaceId: { type: String, required: true },
  /** What the composer's draft points at, dates left out, so a reference cannot be taken twice. */
  pickedIds: { type: Array, default: () => [] }
})

/** How many dates of a series the date step offers at once, and « Plus de dates » adds. */
const DATES_PER_READ = 4

const emit = defineEmits(['pick'])

const { t } = useI18n()

const visible = defineModel('visible', { type: Boolean, default: false })

const searchInput = ref(null)

// Per instance, because the palette and this picker each own a listbox and two elements cannot
// share a DOM id.
const listboxId = useId()
const radioName = useId()
const userSecurityStore = useUserSecurityStore()

const {
  activeOptionId,
  activeResult,
  flatResults,
  groups,
  hasSearched,
  isLoadingRecents,
  isSearching,
  moveActive,
  order,
  query,
  recents,
  reset,
  searchError,
  selectedType,
  setActiveResult,
  toggleOrder,
  toggleType
} = useBandSpaceSearch(() => props.bandSpaceId, listboxId, {
  orderStorageKey: () => recentsOrderStorageKey(userSecurityStore.user?.username)
})

const isFull = computed(() => props.pickedIds.length >= MAX_CHAT_ATTACHMENTS)

function pickActiveResult() {
  if (activeResult.value) {
    pick(activeResult.value)
  }
}

/**
 * The term is deliberately left alone: one search often turns up two things worth pointing at, and
 * clearing it would make the second one a retype. Focus goes back to the input because a click on a
 * row takes it away, and the next thing the member does is type.
 *
 * The two refusals are checked here and not only on the row, because a disabled option stays in the
 * arrow keys' path, as it should: the member can land on a « Joint » row and press Enter. The
 * composer would refuse it anyway, but its warning renders behind this dialog's mask, so the only
 * honest place to stop is before it is emitted.
 */
function pick(result) {
  if (isFull.value || props.pickedIds.includes(result.id) || isResolving.value) {
    return
  }

  if (result.type === 'agenda') {
    pickAgendaEntry(result)
    return
  }
  emitPick(result)
}

function emitPick(result) {
  emit('pick', result)
  nextTick(() => searchInput.value?.$el?.focus())
}

// --- « Quelle date ? » (#1547) --------------------------------------------------------------------

const dateStep = ref(null)
const dateIntro = ref(null)
const isResolving = ref(false)
const pickError = ref('')
// Bumped on every open and close, so an answer for a step the member has left lands nowhere.
let dateStepToken = 0

function handleShow() {
  closeDateStep()
  pickError.value = ''
  reset()
}

/** An entry on its own joins at once; a series asks for its date first. */
async function pickAgendaEntry(result) {
  const token = ++dateStepToken
  isResolving.value = true
  pickError.value = ''
  try {
    const entry = await bandSpaceAgendaApi.getEntry(props.bandSpaceId, result.resource_id)
    if (token !== dateStepToken) return
    if (!entry.recurrence_frequency) {
      emitPick(result)
      return
    }

    dateStep.value = {
      title: result.title,
      entry,
      occurrences: [],
      chosen: null,
      // The UTC day, the one isOccurrencePast() keeps: an earlier start costs nothing, it is filtered.
      nextFrom: new Date().toISOString().slice(0, 10),
      hasMore: false,
      isLoading: false,
      error: false
    }
    nextTick(() => dateIntro.value?.focus())
    await loadDates()
  } catch {
    if (token === dateStepToken) {
      pickError.value = t('band_space_chat.picker.date_step.error')
    }
  } finally {
    if (token === dateStepToken) {
      isResolving.value = false
    }
  }
}

/** The next dates of the series, the first read and every « Plus de dates » alike. */
async function loadDates() {
  const step = dateStep.value
  const token = dateStepToken
  step.isLoading = true
  step.error = false
  try {
    const { occurrences, nextFrom, hasMore } = await readUpcomingOccurrences({
      fetchAgenda: (range) => bandSpaceAgendaApi.getAgenda(props.bandSpaceId, range),
      entry: step.entry,
      from: step.nextFrom,
      count: DATES_PER_READ,
      offered: step.occurrences.map((occurrence) => occurrence.metadata.occurrence_date)
    })
    if (token !== dateStepToken) return
    step.occurrences = [...step.occurrences, ...occurrences]
    step.chosen ??= step.occurrences[0]?.metadata.occurrence_date ?? null
    step.nextFrom = nextFrom
    step.hasMore = hasMore
  } catch {
    if (token === dateStepToken) step.error = true
  } finally {
    if (token === dateStepToken) {
      step.isLoading = false
      // « Plus de dates » leaves with the last of them, and while a first read is tried again.
      focusWhenLost(dateIntro.value)
    }
  }
}

function closeDateStep() {
  dateStepToken += 1
  dateStep.value = null
  isResolving.value = false
}

function backToSearch() {
  closeDateStep()
  nextTick(() => searchInput.value?.$el?.focus())
}

function attachChosenDate() {
  const step = dateStep.value
  const occurrence = step.occurrences.find((item) => item.metadata.occurrence_date === step.chosen)
  if (!occurrence) return

  closeDateStep()
  emitPick(agendaDraftAttachment(occurrence))
}
</script>
