<template>
  <div>
    <div
      v-if="techRidersStore.loadError"
      class="flex flex-col items-center justify-center min-h-[400px] p-8 gap-4"
    >
      <Message severity="error" :closable="false">{{ techRidersStore.loadError }}</Message>
      <Button :label="t('band_space_tech_rider.common.retry')" icon="pi pi-refresh" severity="secondary" @click="load" />
    </div>

    <div v-else-if="techRidersStore.isLoading" class="p-8 flex justify-center">
      <ProgressSpinner style="width: 2.5rem; height: 2.5rem" />
    </div>

    <div v-else-if="!hasAnyRider" class="flex flex-col gap-4">
      <div>
        <h1 class="text-2xl font-bold">{{ t('band_space_tech_rider.page.title') }}</h1>
        <p class="text-surface-600 dark:text-surface-300 mt-1">
          {{ t('band_space_tech_rider.page.intro') }}
        </p>
      </div>
      <div
        class="bg-surface-0 dark:bg-surface-900 rounded-2xl border border-surface-200 dark:border-surface-700 p-10 text-center"
      >
        <i
          class="pi pi-sliders-h text-4xl text-surface-400 dark:text-surface-500"
          aria-hidden="true"
        />
        <p class="mt-3 font-medium">{{ t('band_space_tech_rider.page.empty_title') }}</p>
        <p class="mt-1 text-surface-600 dark:text-surface-300">
          {{ t('band_space_tech_rider.page.empty_text') }}
        </p>
        <Button
          :label="t('band_space_tech_rider.common.new_rider')"
          icon="pi pi-plus"
          class="mt-4"
          @click="openCreateDialog"
        />
      </div>
    </div>

    <div v-else class="flex flex-col gap-4">
      <!-- The stage plot's « Plein écran » takes the rider's head away, its bar names the rider. -->
      <div v-if="!isFullScreen" class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap items-center gap-3 min-w-0">
          <h1 class="text-2xl font-bold shrink-0">{{ t('band_space_tech_rider.page.title') }}</h1>
          <TechRiderSelector
            :live-riders="[...techRidersStore.liveRiders]"
            :archived-riders="[...techRidersStore.archivedRiders]"
            :selected-id="selectedRiderId"
            @select="selectRider"
            @create="openCreateDialog"
          />
        </div>
        <div v-if="rider" class="flex flex-wrap items-center gap-3">
          <span
            v-if="!isArchived"
            class="text-sm text-surface-600 dark:text-surface-300 flex items-center gap-2"
            aria-live="polite"
          >
            <template v-if="techRidersStore.saveStatus === 'error'">
              <i class="pi pi-times text-red-600 dark:text-red-400" aria-hidden="true" />
              <span>{{ refusedLabel }}</span>
              <Button :label="t('band_space_tech_rider.common.retry')" size="small" severity="secondary" text @click="techRidersStore.retryRefusedSaves()" />
            </template>
            <template v-else-if="techRidersStore.saveStatus === 'saving'">
              <i class="pi pi-spin pi-spinner" aria-hidden="true" />
              <span>{{ t('band_space_tech_rider.page.saving') }}</span>
            </template>
            <template v-else>
              <i class="pi pi-check text-teal-700 dark:text-teal-300" aria-hidden="true" />
              <span>{{ t('band_space_tech_rider.page.saved') }}</span>
            </template>
          </span>
          <Button
            ref="previewToggleRef"
            :label="t('band_space_tech_rider.page.preview')"
            icon="pi pi-eye"
            severity="secondary"
            outlined
            :aria-expanded="isPreviewShown"
            @click="togglePreview"
          />
          <!-- Offered on an archived rider too, like Dupliquer: last year's rider is exactly the
               thing you send when a venue asks what you used. It names the language it prints in,
               and changing it is a write, so an archived rider has no shortcut. -->
          <SplitButton
            v-if="!isArchived"
            :label="exportLabel"
            :icon="exportIcon"
            :disabled="isExporting"
            :model="languageMenuItems"
            :menu-button-props="{ 'aria-label': t('band_space_tech_rider.page.pdf_language') }"
            @click="handleExport"
          />
          <Button
            v-else
            :label="exportLabel"
            :icon="exportIcon"
            :disabled="isExporting"
            @click="handleExport"
          />
          <Button
            icon="pi pi-ellipsis-v"
            severity="secondary"
            outlined
            aria-haspopup="menu"
            :aria-label="t('band_space_tech_rider.page.more_actions')"
            @click="(event) => riderMenuRef.toggle(event)"
          />
          <Menu ref="riderMenuRef" :model="riderMenuItems" :popup="true" />
        </div>
      </div>

      <Message v-if="isArchived" severity="warn" :closable="false">
        <div class="flex flex-wrap items-center justify-between gap-3 w-full">
          <span>{{ t('band_space_tech_rider.page.archived_notice') }}</span>
          <Button :label="t('band_space_tech_rider.common.restore')" icon="pi pi-replay" size="small" @click="handleUnarchive" />
        </div>
      </Message>

      <div class="flex gap-4 items-start">
        <div
          class="flex-1 min-w-0 bg-surface-0 dark:bg-surface-900 rounded-2xl border border-surface-200 dark:border-surface-700 p-4"
        >
          <div v-if="techRidersStore.isLoadingActive" class="p-8 flex justify-center">
            <ProgressSpinner style="width: 2.5rem; height: 2.5rem" />
          </div>

          <template v-else-if="rider">
            <p v-if="!isFullScreen" class="text-surface-600 dark:text-surface-300 text-sm mb-3">
              {{
                rider.created_by_username
                  ? t('band_space_tech_rider.page.created_on_by', {
                      date: formatDate(rider.creation_datetime),
                      name: rider.created_by_display_name ?? rider.created_by_username
                    })
                  : t('band_space_tech_rider.page.created_on', {
                      date: formatDate(rider.creation_datetime)
                    })
              }}
            </p>

            <!-- Keyed per rider: switching rider remounts it, so a section's last save is sent with
                 the rider it belongs to. The items are passed as the store holds them, never copied
                 here, or every status change would hand the outline a new array mid-drag. -->
            <RiderWorkspace
              :key="rider.id"
              :band-space-id="bandSpaceId"
              :rider-id="rider.id"
              :items="rider.items"
              :read-only="isArchived"
            />
          </template>
        </div>

        <!-- Docked beside the editor where there is room for both, a drawer otherwise. -->
        <aside
          v-if="isWide && isPreviewDocked && rider && !isFullScreen"
          :aria-label="t('band_space_tech_rider.common.pdf_preview')"
          class="w-[450px] shrink-0 sticky top-4 h-[calc(100vh-2rem)] flex flex-col gap-2 bg-surface-0 dark:bg-surface-900 rounded-2xl border border-surface-200 dark:border-surface-700 p-4"
        >
          <div class="flex items-center justify-between">
            <h2 class="font-semibold">{{ t('band_space_tech_rider.common.pdf_preview') }}</h2>
            <Button
              icon="pi pi-times"
              severity="secondary"
              text
              rounded
              :aria-label="t('band_space_tech_rider.page.close_preview')"
              @click="closeDockedPreview"
            />
          </div>
          <RiderPdfPreview
            :key="rider.id"
            class="flex-1"
            :band-space-id="bandSpaceId"
            :rider-id="rider.id"
            :selected-item-id="selectedItemId"
          />
        </aside>
      </div>
    </div>

    <Drawer
      v-if="!isWide"
      v-model:visible="isDrawerOpen"
      position="right"
      :header="t('band_space_tech_rider.common.pdf_preview')"
      class="!w-full md:!w-[450px]"
    >
      <RiderPdfPreview
        v-if="rider"
        :key="rider.id"
        :band-space-id="bandSpaceId"
        :rider-id="rider.id"
        :selected-item-id="selectedItemId"
      />
    </Drawer>

    <TechRiderFormDialog
      v-model:visible="formDialogOpen"
      :band-space-id="bandSpaceId"
      :mode="formDialogMode"
      :rider-id="formDialogMode === 'create' ? null : selectedRiderId"
      :initial-name="dialogInitialName"
      :initial-language="riderLanguage"
      @saved="handleSaved"
    />
  </div>
</template>

<script setup>
import { useMediaQuery } from '@vueuse/core'
import Button from 'primevue/button'
import Drawer from 'primevue/drawer'
import Menu from 'primevue/menu'
import Message from 'primevue/message'
import ProgressSpinner from 'primevue/progressspinner'
import SplitButton from 'primevue/splitbutton'
import { useConfirm } from 'primevue/useconfirm'
import { useToast } from 'primevue/usetoast'
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { onBeforeRouteLeave, onBeforeRouteUpdate, useRoute, useRouter } from 'vue-router'
import bandSpaceTechRidersApi from '../../api/bandSpace/band-space-tech-riders.js'
import RiderPdfPreview from '../../components/BandSpace/TechRider/RiderPdfPreview.vue'
import RiderWorkspace from '../../components/BandSpace/TechRider/RiderWorkspace.vue'
import TechRiderFormDialog from '../../components/BandSpace/TechRider/TechRiderFormDialog.vue'
import TechRiderSelector from '../../components/BandSpace/TechRider/TechRiderSelector.vue'
import { useBandLayoutFocus } from '../../composables/useBandLayoutFocus.js'
import { useBandSpaceLiveRefresh } from '../../composables/useBandSpaceLiveRefresh.js'
import { LAST_TECH_RIDER_KEY, TECH_RIDER_PREVIEW_KEY } from '../../constants/bandSpace.js'
import { COPY_SUFFIX, MAX_NAME_LENGTH } from '../../constants/techRider.js'
import { intlLocale, noValue } from '../../i18n/formatLocale.js'
import { useBandTechRidersStore } from '../../store/bandSpace/bandSpaceTechRiders.js'
import { languageName } from '../../utils/announceLanguages.js'
import { downloadBlob } from '../../utils/downloadBlob.js'
import { PDF_EXPORT_RATE_LIMITED, pdfExportFailure } from '../../utils/pdfExportFailure.js'
import { RIDER_LANGUAGES } from '../../utils/riderLanguage.js'
import { selectableItemId } from '../../utils/riderWorkspace.js'

const { t } = useI18n()
const route = useRoute()
const router = useRouter()
const techRidersStore = useBandTechRidersStore()
const confirm = useConfirm()
const toast = useToast()
const { focused: isFullScreen } = useBandLayoutFocus()

const bandSpaceId = computed(() => route.params.id)
const rider = computed(() => techRidersStore.activeTechRider)
const isArchived = computed(() => Boolean(rider.value?.archive_datetime))
const riderLanguage = computed(() => techRidersStore.activeRiderLanguage)
const hasAnyRider = computed(
  () => techRidersStore.liveRiders.length > 0 || techRidersStore.archivedRiders.length > 0
)

const selectedRiderId = ref(null)
const isExporting = ref(false)
const riderMenuRef = ref(null)

const isWide = useMediaQuery('(min-width: 1280px)')
const isPreviewDocked = ref(readPreviewDocked())
const isDrawerOpen = ref(false)
const previewToggleRef = ref(null)
const isPreviewShown = computed(() => (isWide.value ? isPreviewDocked.value : isDrawerOpen.value))

// The section the workspace shows, resolved the same way, so the preview opens on its page.
const selectedItemId = computed(() =>
  selectableItemId(rider.value?.items.map((item) => item.id) ?? [], route.query.item)
)

/** Closed until asked for: docked, it leaves the section editor little room below a wide screen. */
function readPreviewDocked() {
  try {
    return localStorage.getItem(TECH_RIDER_PREVIEW_KEY) === 'open'
  } catch {
    return false
  }
}

// Left open, the drawer would come back by itself on the way down past the breakpoint again.
watch(isWide, (wide) => {
  if (wide) isDrawerOpen.value = false
})

/** The close button goes with the panel, so focus moves back to the toggle that reopens it. */
async function closeDockedPreview() {
  togglePreview()
  await nextTick()
  previewToggleRef.value?.$el.focus()
}

function togglePreview() {
  if (!isWide.value) {
    isDrawerOpen.value = !isDrawerOpen.value
    return
  }
  isPreviewDocked.value = !isPreviewDocked.value
  try {
    localStorage.setItem(TECH_RIDER_PREVIEW_KEY, isPreviewDocked.value ? 'open' : 'closed')
  } catch {
    // Only the preference is lost.
  }
}

const exportLabel = computed(() =>
  isExporting.value
    ? t('band_space_tech_rider.page.exporting')
    : t('band_space_tech_rider.page.download_pdf', { language: languageName(riderLanguage.value) })
)
const exportIcon = computed(() => (isExporting.value ? 'pi pi-spin pi-spinner' : 'pi pi-download'))

/** The other languages the PDF can print in, one click away from the export (#1498). */
const languageMenuItems = computed(() =>
  RIDER_LANGUAGES.filter((language) => language !== riderLanguage.value).map((language) => ({
    label: t('band_space_tech_rider.page.switch_language', { language: languageName(language) }),
    icon: 'pi pi-language',
    command: () => switchLanguage(language)
  }))
)

async function switchLanguage(language) {
  try {
    await techRidersStore.updateTechRider(bandSpaceId.value, rider.value.id, { language })
    toast.add({
      severity: 'success',
      summary: t('band_space_tech_rider.page.language_switched', {
        language: languageName(language)
      }),
      detail: t('band_space_tech_rider.page.language_switched_detail'),
      life: 5000
    })
  } catch (e) {
    toast.add({
      severity: 'error',
      summary: t('band_space_tech_rider.common.error'),
      detail: e.message,
      life: 5000
    })
  }
}

const refusedLabel = computed(() =>
  t('band_space_tech_rider.page.save_error', techRidersStore.refusedItemIds.length)
)

// Secondary actions, out of the header's way. Restaurer stays in the archived banner as well,
// where it explains why the rider cannot be edited.
const riderMenuItems = computed(() => [
  {
    label: t('band_space_tech_rider.common.duplicate'),
    icon: 'pi pi-copy',
    command: openDuplicateDialog
  },
  ...(isArchived.value
    ? [
        {
          label: t('band_space_tech_rider.common.restore'),
          icon: 'pi pi-replay',
          command: handleUnarchive
        }
      ]
    : [
        {
          label: t('band_space_tech_rider.common.edit'),
          icon: 'pi pi-pencil',
          command: openEditDialog
        },
        {
          label: t('band_space_tech_rider.common.archive'),
          icon: 'pi pi-inbox',
          command: confirmArchive
        }
      ])
])
const formDialogOpen = ref(false)
const formDialogMode = ref('create')

/**
 * What the dialog's field starts with. The duplicate suffix is proposed here rather than left to
 * the server default, so the band sees it and can replace it with the year they actually mean.
 *
 * Capped with the same arithmetic the server uses, because the dialog always submits the field as
 * an explicit name and never falls through to that default. Without the cap, duplicating a rider
 * whose name is already near the limit would pre-fill something over it and 422 on submit, which
 * is the one-click path breaking for exactly the people with the most descriptive names. The
 * source is trimmed rather than the result, so the suffix survives: it is what tells a reader
 * which of two identically named riders is the new one.
 */
const dialogInitialName = computed(() => {
  const current = rider.value?.name ?? ''
  if (formDialogMode.value === 'edit') return current
  if (formDialogMode.value !== 'duplicate' || current === '') return ''

  return current.slice(0, MAX_NAME_LENGTH - COPY_SUFFIX.length) + COPY_SUFFIX
})

/** localStorage key is per space: each band remembers its own rider. */
function rememberedKey() {
  return `${LAST_TECH_RIDER_KEY}:${bandSpaceId.value}`
}

/**
 * Resolution order: the URL wins so a shared link lands where the sender was, then the
 * rider last looked at in this space, then the newest live one. A remembered rider is
 * honoured even once archived, because that is still where the user left off and the
 * archived banner explains the state.
 */
function resolveInitialRider() {
  const fromUrl = typeof route.query.rider === 'string' ? route.query.rider : null
  if (fromUrl && techRidersStore.findRider(fromUrl)) {
    return fromUrl
  }

  const remembered = localStorage.getItem(rememberedKey())
  if (remembered && techRidersStore.findRider(remembered)) {
    return remembered
  }

  return techRidersStore.liveRiders[0]?.id ?? techRidersStore.archivedRiders[0]?.id ?? null
}

/**
 * Switching rider destroys the open editors. Each one flushes its pending save on the way out, so
 * this only asks about edits the server refused, which no save would ever carry.
 */
function selectRider(riderId) {
  if (!riderId || riderId === selectedRiderId.value) return
  if (!techRidersStore.confirmDiscardingEdits()) return
  selectedRiderId.value = riderId
  localStorage.setItem(rememberedKey(), riderId)
  syncQuery()
  techRidersStore.fetchActive(bandSpaceId.value, riderId)
}

// The open rider lives in the query so a reload or a shared link restores it.
function syncQuery() {
  const next = { ...route.query, rider: selectedRiderId.value ?? undefined }
  if (route.query.rider !== next.rider) {
    // The open section belongs to the rider being left.
    delete next.item
    router.replace({ query: next })
  }
}

// The list only. The open rider is left alone: its sections save as the member types, with no
// version check to tell another member's edit from their own, so re-reading it could wipe a field.
useBandSpaceLiveRefresh({
  bandSpaceId,
  modules: ['rider'],
  refresh: () => techRidersStore.fetchRiders(bandSpaceId.value)
})

async function load() {
  if (!bandSpaceId.value) return
  await techRidersStore.fetchRiders(bandSpaceId.value)

  const initial = resolveInitialRider()
  if (initial) {
    selectRider(initial)
  }
}

function openCreateDialog() {
  formDialogMode.value = 'create'
  formDialogOpen.value = true
}

function openEditDialog() {
  formDialogMode.value = 'edit'
  formDialogOpen.value = true
}

async function handleExport() {
  if (isExporting.value || !rider.value) {
    return
  }

  isExporting.value = true

  try {
    const { blob, filename } = await bandSpaceTechRidersApi.downloadPdf(
      bandSpaceId.value,
      rider.value.id
    )
    downloadBlob(blob, filename ?? 'tech-rider.pdf')
  } catch (error) {
    // A 401 already redirects to the login page through the global interceptor, so a toast on top of
    // that is only noise. Everything else says so here, because API Platform blanks the message on a
    // 5xx and the response carries no usable detail. The preview spends the same budget as this button.
    if (error?.response?.status !== 401) {
      toast.add({
        severity: 'error',
        summary: t('band_space_tech_rider.page.export_failed_summary'),
        detail:
          pdfExportFailure(error) === PDF_EXPORT_RATE_LIMITED
            ? t('band_space_tech_rider.page.export_rate_limited_detail')
            : t('band_space_tech_rider.page.export_failed_detail'),
        life: 6000
      })
    }
  } finally {
    isExporting.value = false
  }
}

function openDuplicateDialog() {
  formDialogMode.value = 'duplicate'
  formDialogOpen.value = true
}

/**
 * A create or a duplicate both produce a new rider worth opening; an edit does not move anywhere.
 * The dirty guard inside selectRider still applies, so an unsaved plot is not lost by duplicating.
 */
function handleSaved(saved) {
  if (formDialogMode.value !== 'edit') {
    selectRider(saved.id)
  }
}

function confirmArchive() {
  confirm.require({
    message: t('band_space_tech_rider.page.archive_confirm_message', { name: rider.value.name }),
    header: t('band_space_tech_rider.page.archive_confirm_header'),
    icon: 'pi pi-exclamation-triangle',
    acceptLabel: t('band_space_tech_rider.common.archive'),
    rejectLabel: t('band_space_tech_rider.common.cancel'),
    accept: async () => {
      try {
        await techRidersStore.archiveTechRider(bandSpaceId.value, selectedRiderId.value)
        toast.add({
          severity: 'success',
          summary: t('band_space_tech_rider.page.archived'),
          life: 3000
        })
      } catch (e) {
        toast.add({
          severity: 'error',
          summary: t('band_space_tech_rider.common.error'),
          detail: e.message,
          life: 5000
        })
      }
    }
  })
}

async function handleUnarchive() {
  try {
    await techRidersStore.unarchiveTechRider(bandSpaceId.value, selectedRiderId.value)
    toast.add({
      severity: 'success',
      summary: t('band_space_tech_rider.page.restored'),
      life: 3000
    })
  } catch (e) {
    toast.add({
      severity: 'error',
      summary: t('band_space_tech_rider.common.error'),
      detail: e.message,
      life: 5000
    })
  }
}

function formatDate(value) {
  if (!value) return noValue()
  return new Date(value).toLocaleDateString(intlLocale(), {
    day: '2-digit',
    month: 'short',
    year: 'numeric'
  })
}

// Switching band space keeps this route mounted, only the id param changes.
watch(bandSpaceId, () => {
  techRidersStore.clearActive()
  selectedRiderId.value = null
  load()
})

onBeforeRouteLeave(() => techRidersStore.confirmDiscardingEdits())

// Switching band space changes only the id param, which keeps this route mounted and so never
// fires onBeforeRouteLeave. The bandSpaceId watcher below then clears the open rider and every
// editor with it, so the question has to be asked here, before the param change is committed.
// Guarding the watcher instead would be too late: the URL would already say the new space.
onBeforeRouteUpdate(() => techRidersStore.confirmDiscardingEdits())

/**
 * Covers closing the tab and reloading, which the router never sees. The browser shows its own
 * wording here; returnValue is what makes it show anything at all.
 */
function warnOnUnload(event) {
  if (!techRidersStore.hasUnconfirmedEdits) return
  event.preventDefault()
  event.returnValue = ''
}

onMounted(() => {
  // A save that failed after the last visit left, with nobody to report to, would otherwise make
  // this visit warn about edits that are not on screen.
  techRidersStore.forgetSaveStates()
  window.addEventListener('beforeunload', warnOnUnload)
  load()
})

onBeforeUnmount(() => window.removeEventListener('beforeunload', warnOnUnload))
</script>
