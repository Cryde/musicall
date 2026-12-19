import { useToast } from 'primevue/usetoast'
import { computed, shallowReactive, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { PLOT_ROW_SECTION_TYPES, PLOT_ROW_SECTIONS_BY_TYPE } from '../constants/plotRowSections.js'
import { useBandTechRidersStore } from '../store/bandSpace/bandSpaceTechRiders.js'
import { createOffDockRowsSync } from '../utils/offDockRowsSync.js'
import { rowSectionItems } from '../utils/stagePlotRowSections.js'

/**
 * The rider's patch lists and backlines the stage plot's dock does not show (#1486), read from the
 * rider and saved through its store: see offDockRowsSync.js.
 *
 * @param {object}   options
 * @param {function} options.bandSpaceId  () => string
 * @param {function} options.riderId      () => string
 * @param {function} options.shownItemIds () => string[], the sections the dock shows
 * @param {function} options.onReplaced   () => void, rows replaced by the server's
 */
export function useOffDockRowSections({ bandSpaceId, riderId, shownItemIds, onReplaced }) {
  const { t } = useI18n()
  const toast = useToast()
  const techRidersStore = useBandTechRidersStore()

  // Shallow: a section's rows are only ever replaced whole, and the history serialises them often.
  const rowsById = shallowReactive({})

  const serverSections = computed(() => {
    const shown = shownItemIds()

    return rowSectionItems(techRidersStore.activeTechRider?.items ?? [], PLOT_ROW_SECTION_TYPES)
      .filter((item) => !shown.includes(item.id))
      .map((item) => {
        const { payloadRowsOf, revisionOf } = PLOT_ROW_SECTIONS_BY_TYPE[item.type]

        return {
          id: item.id,
          type: item.type,
          title: item.title,
          revision: revisionOf(item),
          rows: payloadRowsOf(item)
        }
      })
  })

  const sync = createOffDockRowsSync({
    rowsById,
    serverSections: () => serverSections.value,
    save: async (section, rows, revision) => {
      const { save, revisionOf } = PLOT_ROW_SECTIONS_BY_TYPE[section.type]
      const ids = { bandSpaceId: bandSpaceId(), riderId: riderId(), itemId: section.id }

      return revisionOf(await save(techRidersStore, ids, rows, revision))
    },
    reload: (section) => techRidersStore.reloadItem(bandSpaceId(), riderId(), section.id),
    onRefused: (section, error) =>
      toast.add({
        severity: 'warn',
        summary: t('band_space_tech_rider.history.section_not_changed', { section: section.title }),
        detail: error.message,
        life: 8000
      }),
    onReplaced
  })

  // Seeded before the history takes its first step, so it starts from them.
  sync.reconcile()
  watch(serverSections, sync.follow)

  return {
    removeRows: sync.removeRows,
    restore: sync.restore,
    /** The rows a step of the history holds. */
    snapshot: () => rowsById,
    /** A section's rows by list, or undefined for one the dock shows. */
    rowsOf: (itemId) => rowsById[itemId]
  }
}
