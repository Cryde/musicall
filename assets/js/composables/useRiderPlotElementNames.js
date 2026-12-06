import { computed } from 'vue'
import { useBandTechRidersStore } from '../store/bandSpace/bandSpaceTechRiders.js'
import { elementNamesOf } from '../utils/stagePlotNames.js'

/** Every element of the rider's plots by id, so a row keeps showing its link outside the plot. */
export function useRiderPlotElementNames() {
  const techRidersStore = useBandTechRidersStore()

  return computed(() =>
    elementNamesOf(
      (techRidersStore.activeTechRider?.items ?? [])
        .filter((item) => item.type === 'stage_plot')
        .flatMap((item) => item.content?.elements ?? []),
      techRidersStore.stagePlotIconsBySlug
    )
  )
}
