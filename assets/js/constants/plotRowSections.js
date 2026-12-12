import { i18n } from '../i18n/index.js'
import { channelCount, channelLabel } from '../utils/patchGrid.js'
import { PATCH_DIRECTIONS } from '../utils/patchListTabs.js'
import { backlineProviderLabel, DEFAULT_BACKLINE_PROVIDER } from './techRiderBacklineColumns.js'
import { patchDirectionLabel } from './techRiderPatchColumns.js'

/**
 * The rider sections the stage plot fills (#1466, #1467), in the order the dock, the element's panel
 * and the delete question show them. Each names its lists and the keys of what is said about it, so
 * a third section is one more entry here and its editor in the dock.
 */
export const PLOT_ROW_SECTIONS = Object.freeze([
  {
    type: 'patch_list',
    lists: PATCH_DIRECTIONS,
    listLabel: patchDirectionLabel,
    noneKey: 'band_space_tech_rider.patch_dock.none',
    createKey: 'band_space_tech_rider.patch_dock.create',
    limitKey: 'band_space_tech_rider.patch_dock.limit',
    missingKey: 'band_space_tech_rider.patch_suggestions.no_patch_list',
    rowsKey: 'band_space_tech_rider.patch_dock.rows_in_patch_list',
    /** What a list's tab counts: channels, as a console uses them, a stereo row taking two. */
    tabCount: channelCount,
    /** The row's channel, once it is in the list. */
    rowPosition: (suggestion) => (suggestion.row ? channelLabel(suggestion.row) : ''),
    /** The microphone or the monitor as the row has it now, else as suggested. */
    rowDetail: (suggestion) => {
      const equipment =
        suggestion.list === 'inputs'
          ? suggestion.row?.microphone || suggestion.microphone
          : suggestion.row?.monitor_type || suggestion.type
      const stereo = suggestion.stereo
        ? i18n.global.t('band_space_tech_rider.patch_suggestions.stereo')
        : null

      return [equipment, stereo].filter(Boolean).join(', ')
    }
  },
  {
    type: 'backline',
    lists: ['backline'],
    listLabel: () => i18n.global.t('band_space_tech_rider.section_type.backline'),
    noneKey: 'band_space_tech_rider.backline_dock.none',
    createKey: 'band_space_tech_rider.backline_dock.create',
    limitKey: 'band_space_tech_rider.backline_dock.limit',
    missingKey: 'band_space_tech_rider.patch_suggestions.no_backline',
    rowsKey: 'band_space_tech_rider.patch_dock.rows_in_backline',
    tabCount: (rows) => rows.length,
    rowPosition: (suggestion) =>
      i18n.global.t('band_space_tech_rider.patch_suggestions.quantity', {
        count: suggestion.row?.quantity ?? suggestion.qty
      }),
    // Only the exception: the organiser is the default, and naming it on every line crowds the name out.
    rowDetail: (suggestion) => {
      const provider = suggestion.row?.provided_by
      return provider && provider !== DEFAULT_BACKLINE_PROVIDER
        ? backlineProviderLabel(provider)
        : ''
    }
  }
])
