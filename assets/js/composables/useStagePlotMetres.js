import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { METRE_FRACTION_DIGITS } from '../constants/stagePlot.js'
import { intlLocale } from '../i18n/formatLocale.js'

/** A length as the stage plot writes it, « 1,25 m », the same in the Plan and the 3D views. */
export function useStagePlotMetres() {
  const { t } = useI18n()
  const format = computed(
    () => new Intl.NumberFormat(intlLocale(), { maximumFractionDigits: METRE_FRACTION_DIGITS })
  )

  return (metres) =>
    t('band_space_tech_rider.stage_plot.metres', { value: format.value.format(metres) })
}
