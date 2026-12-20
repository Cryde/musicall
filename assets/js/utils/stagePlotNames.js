import { describePosition } from '../constants/stagePlot.js'
import { i18n } from '../i18n/index.js'

/**
 * What a stage plot element is called, for the plot and for the patch list rows linked to it (#1466).
 * Kept apart from stagePlotPatch.js so the patch list section does not load the suggestions.
 */

/**
 * A catalogue entry's name in the rider's language (#1498), the page's: what a new element is labelled,
 * and a kit's group (#1538).
 */
export function catalogueName(icon, language) {
  return icon?.document_labels?.[language] ?? icon?.label ?? ''
}

/** The element as the band reads it: its label, else its catalogue name, else its slug. */
export function elementName(element, iconsBySlug = {}) {
  return element.label?.trim() || iconsBySlug[element.icon]?.label || element.icon
}

/** Every element's name by id. */
export function elementNamesOf(elements, iconsBySlug = {}) {
  return Object.fromEntries(
    elements.map((element) => [element.id, elementName(element, iconsBySlug)])
  )
}

/**
 * What a screen reader hears of an element, the same on the Plan and in the plot's text summary:
 * its name, its place in words, and whether it is locked.
 */
export function describeElement(element, iconsBySlug = {}) {
  const key = element.locked
    ? 'band_space_tech_rider.stage_plot.element_description_locked'
    : 'band_space_tech_rider.stage_plot.element_description'

  return i18n.global.t(key, {
    name: elementName(element, iconsBySlug),
    position: describePosition(element.x, element.y)
  })
}

/**
 * What a screen reader hears of an element group (#1536), where Tab stops on it: its label, how many
 * elements it holds, and where their middle stands.
 */
export function describeGroup(members, label) {
  const x = members.reduce((sum, member) => sum + member.x, 0) / members.length
  const y = members.reduce((sum, member) => sum + member.y, 0) / members.length
  const params = {
    label: label?.trim() ?? '',
    elements: i18n.global.t('band_space_tech_rider.stage_plot.group_size', members.length),
    position: describePosition(x, y)
  }

  return params.label
    ? i18n.global.t('band_space_tech_rider.stage_plot.group_description', params)
    : i18n.global.t('band_space_tech_rider.stage_plot.group_description_unlabelled', params)
}
