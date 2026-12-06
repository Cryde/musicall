/**
 * What a stage plot element is called, for the plot and for the patch list rows linked to it (#1466).
 * Kept apart from stagePlotPatch.js so the patch list section does not load the suggestions.
 */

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
