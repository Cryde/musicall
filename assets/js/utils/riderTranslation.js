import {
  DI_TYPES,
  MONITOR_TYPES,
  PATCH_STANDS,
  patchOptionIn
} from '../constants/techRiderPatchOptions.js'
import { KITS } from '../stagePlot/kits.js'
import { LINEUPS } from '../stagePlot/lineups.js'
import { PATCH_DIRECTIONS } from './patchListTabs.js'
import { asRiderLanguage } from './riderLanguage.js'
import { withLabelSides } from './stagePlotLabels.js'
import { givenNames, isNumbered } from './stagePlotPatch.js'

/**
 * What duplicating a rider into another language translates (#1521). A value is the app's while it is
 * still exactly what the app writes in the rider's language; anything else is the band's, and stays.
 * The section titles are left to the server, which wrote them.
 */

/** The names the catalogue gives an icon, by language. */
const catalogueNames = (icon, { iconsBySlug }) =>
  [iconsBySlug[icon]?.document_labels].filter(Boolean)

/** The labels the app places an icon with, by language: the catalogue's name or a line-up's own. */
function placedLabels(icon, context) {
  const lineupLabels = LINEUPS.flatMap((lineup) => lineup.elements)
    .filter((element) => element.icon === icon && element.label !== null)
    .map((element) => element.label)

  return [...catalogueNames(icon, context), ...lineupLabels]
}

/** `entries` with each label the app wrote, one of `labelsOf(entry)`, in the other language. */
function relabelled(entries, labelsOf, { from, to }) {
  return entries.map((entry) => ({
    ...entry,
    label: labelsOf(entry).find((label) => label[from] === entry.label)?.[to] ?? entry.label
  }))
}

/** A plot in the other language, its labels' sides decided again for their new widths. */
function translatedPlot(plot, context) {
  const kitNames = Object.keys(KITS).flatMap((slug) => placedLabels(slug, context))

  return withLabelSides(
    {
      ...plot,
      elements: relabelled(plot.elements, ({ icon }) => placedLabels(icon, context), context),
      groups: relabelled(plot.groups, () => kitNames, context),
      legend: relabelled(plot.legend, ({ icon }) => catalogueNames(icon, context), context)
    },
    context.iconsBySlug
  )
}

/** What changed in each of `entries`, under its id. */
function changesIn(entries, translated) {
  return entries.flatMap((entry, index) => {
    const changed = Object.entries(translated[index]).filter(
      ([field, value]) => value !== entry[field]
    )

    return changed.length > 0 ? [{ id: entry.id, ...Object.fromEntries(changed) }] : []
  })
}

/**
 * The names an element gives its row in both languages, the most likely first: under its label, or as
 * before the band wrote one.
 */
function rowNames({ element, translated, plot }, row, { iconsBySlug, from, to }) {
  return [{}, { label: null }].flatMap((state) => {
    const written = givenNames({ ...translated, ...state }, row, {
      ...plot,
      iconsBySlug,
      language: to
    })

    return givenNames({ ...element, ...state }, row, { ...plot, iconsBySlug, language: from }).map(
      (name, index) => [name, written[index]]
    )
  })
}

/** A row's name in the other language, or as it is once the band wrote it. */
function translatedName(row, list, context) {
  const names = (context.placed.get(row.element_id) ?? []).flatMap((place) =>
    rowNames(place, { list, key: row.suggestion }, context)
  )
  const match =
    names.find(([given]) => given === row.name) ??
    // Only the patch list tells two rows of one name apart by a number, which stays.
    (list === 'backline' ? null : names.find(([given]) => isNumbered(row.name ?? '', given)))

  return match ? match[1] + row.name.slice(match[0].length) : row.name
}

/** A patch row's changes: its name, and what was picked from the patch list's own lists. */
function patchRowChanges(rows, list, context) {
  const { from, to } = context

  return changesIn(
    rows,
    rows.map((row) => ({
      name: translatedName(row, list, context),
      microphone: patchOptionIn(DI_TYPES, row.microphone, to, from),
      stand: patchOptionIn(PATCH_STANDS, row.stand, to, from),
      monitor_type: patchOptionIn(MONITOR_TYPES, row.monitor_type, to, from)
    }))
  )
}

/** Every place an element stands by its id: a plot copied within the rider keeps its elements' ids. */
function placedElements(plots) {
  const placed = new Map()
  for (const { plot, translated } of plots) {
    plot.elements.forEach((element, index) => {
      const place = { element, translated: translated.elements[index], plot }
      placed.set(element.id, [...(placed.get(element.id) ?? []), place])
    })
  }

  return placed
}

/**
 * What the app wrote in `rider`, in the language `to`, keyed by the rider's own ids, as the duplicate
 * endpoint takes it. Only what changes is listed.
 *
 * @returns {{ stage_plots: object[], patch_rows: object[], backline_rows: object[] }}
 */
export function riderTranslations(rider, iconsBySlug, to) {
  const context = { iconsBySlug, from: asRiderLanguage(rider.language), to }
  const plots = rider.items
    .filter((item) => item.type === 'stage_plot' && item.content)
    .map((item) => {
      const { elements, groups, legend } = item.content
      const plot = {
        ...item.content,
        elements: elements ?? [],
        groups: groups ?? [],
        legend: legend ?? []
      }

      return { itemId: item.id, plot, translated: translatedPlot(plot, context) }
    })
  const rowContext = { ...context, placed: placedElements(plots) }

  return {
    stage_plots: plots
      .map(({ itemId, plot, translated }) => ({
        item_id: itemId,
        elements: changesIn(plot.elements, translated.elements),
        groups: changesIn(plot.groups, translated.groups),
        legend: translated.legend.flatMap(({ label }, index) =>
          label === plot.legend[index].label ? [] : [{ index, label }]
        )
      }))
      .filter(
        ({ elements, groups, legend }) => elements.length + groups.length + legend.length > 0
      ),
    patch_rows: rider.items.flatMap((item) =>
      PATCH_DIRECTIONS.flatMap((list) =>
        patchRowChanges(item.patch_list?.[list] ?? [], list, rowContext)
      )
    ),
    backline_rows: rider.items.flatMap((item) => {
      const rows = item.backline?.rows ?? []

      return changesIn(
        rows,
        rows.map((row) => ({ name: translatedName(row, 'backline', rowContext) }))
      )
    })
  }
}
