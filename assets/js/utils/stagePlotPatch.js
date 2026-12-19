import {
  DI_TYPES,
  MONITOR_TYPES,
  PATCH_STANDS,
  patchOptionIn
} from '../constants/techRiderPatchOptions.js'
import { SUGGESTIONS } from '../stagePlot/suggestions.js'
import { blankBacklineRow } from './backlineGrid.js'
import { blankPatchRow, nextChannelFor } from './patchGrid.js'
import { PATCH_DIRECTIONS } from './patchListTabs.js'
import { DEFAULT_RIDER_LANGUAGE, inRiderLanguage } from './riderLanguage.js'
import { elementName } from './stagePlotNames.js'
import { stageWidthOf, storedSize, toMetres } from './stagePlotScale.js'

/**
 * The patch list and the backline a stage plot proposes, and the rules of the stage around each
 * element (#1466, #1467).
 *
 * A plot is read as `{ elements, stage, rows: { inputs, outputs, backline }, iconsBySlug, language }`:
 * the elements in the order placed, the rows of each list, the catalogue by slug and the rider's
 * language, which the rows are written in (#1498). A list the rider has no section for is left out of
 * `rows`, and nothing is proposed for it.
 */

/** Every list an element's rows go to. */
export const ROW_LISTS = [...PATCH_DIRECTIONS, 'backline']

/** The usual order of a patch list: drums first, then the rhythm section, the melody, the voices. */
export const GROUP_ORDER = [
  'drums',
  'percussion',
  'bass',
  'guitars',
  'keys',
  'brass_strings',
  'machines',
  'vocals',
  'monitors',
  'other'
]

/** The rows each role must suggest, because the rules below look them up by key. */
export const ROLE_KEYS = {
  'electric-guitar': ['inputs:di'],
  'guitar-amp': [],
  bass: ['inputs:di'],
  'bass-amp': ['inputs:di'],
  kit: ['backline:throne', 'backline:rug'],
  'kit-part': [],
  'extra-input': ['inputs:line']
}

// A DI or a mic this close to a source is probably that source's; an amp this close to a guitar is that guitar's.
const NEAR = 1.5
const BESIDE = 3

/** The groups a DI or a mic standing beside one of their sources joins. */
const SOURCE_GROUPS = ['drums', 'percussion', 'bass', 'guitars', 'keys', 'brass_strings']

/** What an element is to the rules, whatever its model: every guitar body is an `electric-guitar`. */
function roleOf(element) {
  return SUGGESTIONS[element.icon]?.role ?? null
}

/** The rows an element made, or only the one its suggestion `key` made. Rows carry the API's field names. */
export function rowMatcher(elementId, key = null) {
  return (row) => row.element_id === elementId && (key === null || row.suggestion === key)
}

/** The row an element's suggestion `key` made in one list, or null. */
export function linkedRow(rows, elementId, key) {
  return rows.find(rowMatcher(elementId, key)) ?? null
}

/** The rider's language, French on a plot read without one. */
const languageOf = (plot) => plot.language ?? DEFAULT_RIDER_LANGUAGE

/** The rows an element's model suggests: its variant's own (#1528), else its entry's. */
function itemsOf({ icon, variant }) {
  const entry = SUGGESTIONS[icon]

  return entry?.variants?.[variant] ?? entry?.items ?? []
}

/**
 * An element's suggestions written in `language`. A line of backline and a monitor name themselves
 * in each language, a DI, a stand or a monitor type follows the patch list's own lists, and the trade
 * English of an input name or a microphone model is the same in both.
 */
function suggestionItems(element, language) {
  return itemsOf(element).map((item) => {
    const written = { ...item, name: inRiderLanguage(item.name, language) }
    if (item.microphone !== undefined) {
      written.microphone = patchOptionIn(DI_TYPES, item.microphone, language)
    }
    if (item.stand !== undefined) written.stand = patchOptionIn(PATCH_STANDS, item.stand, language)
    if (item.type !== undefined) written.type = patchOptionIn(MONITOR_TYPES, item.type, language)

    return written
  })
}

/**
 * A label the band typed, not the catalogue name every element starts with: the interface's, or
 * the one of a rider language it was placed in.
 */
function ownLabel(element, iconsBySlug) {
  const label = element.label?.trim() ?? ''
  const icon = iconsBySlug[element.icon]
  const catalogueNames = [icon?.label, ...Object.values(icon?.document_labels ?? {})]

  return label && !catalogueNames.includes(label) ? label : null
}

/**
 * How an element's own label names its rows, by the `naming` of its suggestions. Without a label
 * of its own, a row keeps the suggestion's name.
 */
export const NAMING_RULES = {
  // « LEAD VOX » from « Chant lead », « BACK VOX » from « Chœurs », else the label.
  vocal: (label, upper) => {
    if (/lead|principal/i.test(label)) return 'LEAD VOX'
    if (/ch(œ|oe)ur|back/i.test(label)) return 'BACK VOX'
    return upper
  },
  // « RETOUR 2 » from « Retour 2 ».
  label: (_label, upper) => upper,
  // « IEM BATTERIE » from « In-ear batterie ».
  'in-ear': (_label, upper) => `IEM ${upper.replace(/^IN-?EAR\s*/, '')}`.trim()
}

/** « 2,5 » for 2.5 in French, "2.5" in English: a size as the rider prints it, one decimal at most. */
const sizeMetres = (language) => new Intl.NumberFormat(language, { maximumFractionDigits: 1 })

/**
 * The line of backline a resizable element brings names the size the venue must provide (#1490):
 * a riser's, a drum rug's. Known once the catalogue says the element is resizable.
 */
function isSizedLine(suggestion, element, iconsBySlug) {
  return suggestion.list === 'backline' && Boolean(iconsBySlug[element.icon]?.size_ranges)
}

/** « Praticable 2,5 × 1,5 m », width by depth, or only the width of an element sized along it. */
function sizedName(name, element, iconsBySlug, stage, language) {
  const size = storedSize(element, iconsBySlug[element.icon], stageWidthOf(stage))
  const metres = sizeMetres(language)
  const sides = [size.width, size.depth].filter((side) => side !== undefined)

  return `${name} ${sides.map((side) => metres.format(side)).join(' × ')} m`
}

function suggestedName(element, suggestion, iconsBySlug, stage, language) {
  if (isSizedLine(suggestion, element, iconsBySlug)) {
    return sizedName(suggestion.name, element, iconsBySlug, stage, language)
  }
  // A console's scribble strip is named after the element, a line of backline names the gear.
  if (suggestion.list === 'backline') return suggestion.name
  const rule = NAMING_RULES[SUGGESTIONS[element.icon]?.naming]
  const label = ownLabel(element, iconsBySlug)

  return rule && label ? rule(label, label.toLocaleUpperCase('fr-FR')) : suggestion.name
}

/**
 * The rows an element suggests, in the rider's language and named after it, each with its rank among
 * its suggestions. The stage sizes a riser saved with only its `scale`.
 */
export function suggestionsFor(
  element,
  iconsBySlug = {},
  stage = null,
  language = DEFAULT_RIDER_LANGUAGE
) {
  return suggestionItems(element, language).map((suggestion, index) => ({
    ...suggestion,
    index,
    name: suggestedName(element, suggestion, iconsBySlug, stage, language)
  }))
}

/**
 * A resizable element's line once it is resized (#1490): the row and the name of its new size, or
 * null when it has no line or keeps its name. A line is renamed only while its name is still one the
 * plot gives it in the rider's language, the previous size's or the bare name of a line made before
 * sizes were named: a name the band typed stays, and so does one of another language.
 *
 * @param {object}   element   the element, at its new size
 * @param {{width?: number, depth?: number}} previous its `width` and `depth` before, as stored:
 *                             undefined on an element not sized yet
 * @param {{rows: object, iconsBySlug: object, stage: object, language?: string}} plot
 * @returns {{ row: object, name: string } | null}
 */
export function resizedLine(element, previous, plot) {
  const language = languageOf(plot)
  const suggestion = suggestionItems(element, language).find((candidate) =>
    isSizedLine(candidate, element, plot.iconsBySlug)
  )
  const row = suggestion ? linkedRow(plot.rows.backline ?? [], element.id, suggestion.key) : null
  if (!row) return null

  const nameOf = (sized) =>
    sizedName(suggestion.name, sized, plot.iconsBySlug, plot.stage, language)
  const before = nameOf({ ...element, ...previous })
  const name = nameOf(element)

  // A grip let go where it was taken resized nothing.
  return name !== before && [suggestion.name, before].includes(row.name) ? { row, name } : null
}

/**
 * The lines of backline an element's new variant renames (#1528): a kick's once its pedal is double.
 * As for a size, only a line still named as the previous variant suggested it follows.
 *
 * @param {object}      element  the element, with its new `variant`
 * @param {string|null} previous its variant before
 * @returns {Array<{ row: object, name: string }>}
 */
export function variantLines(element, previous, plot) {
  const language = languageOf(plot)
  const lines = (variant) =>
    suggestionItems({ ...element, variant }, language).filter((item) => item.list === 'backline')
  const before = lines(previous)

  return lines(element.variant).flatMap((suggestion) => {
    const was = before.find((item) => item.key === suggestion.key)
    const row = was ? linkedRow(plot.rows.backline ?? [], element.id, suggestion.key) : null

    return row && row.name === was.name && was.name !== suggestion.name
      ? [{ row, name: suggestion.name }]
      : []
  })
}

function distanceBetween(a, b, stage) {
  const [from, to] = [toMetres(a, stage), toMetres(b, stage)]

  return Math.hypot(from.x - to.x, from.y - to.y)
}

function nearestElement(element, plot, test, within) {
  let best = null
  for (const other of plot.elements) {
    if (other.id === element.id || !test(other)) continue
    const distance = distanceBetween(element, other, plot.stage)
    if (distance <= within && (!best || distance < best.distance)) best = { other, distance }
  }

  return best?.other ?? null
}

const hasRow = (plot, element, list, key) =>
  linkedRow(plot.rows[list] ?? [], element.id, key) !== null

const hasInputs = (plot, element) => (plot.rows.inputs ?? []).some(rowMatcher(element.id))

// Whole keys, written out, so the catalogue tests find each one in use.
function hint(key, params, remove = null) {
  return { key, params, remove }
}

const removal = (element, key) => ({ elementId: element.id, list: 'inputs', key })

/**
 * An input a neighbour most likely gives already: unchecked when placed beside it, and a hint that
 * says why, or that the row doubles the neighbour's once ticked anyway.
 */
function neighbourRule(element, plot, context, rule) {
  const neighbour = nearestElement(element, plot, rule.test, rule.within)
  if (!neighbour) return

  context.unchecked.add(`inputs:${rule.key}`)
  const params = { [rule.param]: elementName(neighbour, plot.iconsBySlug) }
  context.hints.push(
    hasRow(plot, element, 'inputs', rule.key)
      ? hint(rule.doubled, params, rule.removable ? removal(element, rule.key) : null)
      : hint(rule.unchecked, params)
  )
}

function guitarRule(element, plot, context) {
  neighbourRule(element, plot, context, {
    test: (other) => roleOf(other) === 'guitar-amp',
    within: BESIDE,
    key: 'di',
    param: 'amp',
    removable: true,
    doubled: 'band_space_tech_rider.patch_suggestions.guitar_beside_amp_doubled',
    unchecked: 'band_space_tech_rider.patch_suggestions.guitar_beside_amp_unchecked'
  })
}

function guitarAmpRule(element, plot, context) {
  const guitar = nearestElement(
    element,
    plot,
    (other) => roleOf(other) === 'electric-guitar' && hasRow(plot, other, 'inputs', 'di'),
    BESIDE
  )
  if (!guitar) return

  context.hints.push(
    hint(
      'band_space_tech_rider.patch_suggestions.amp_beside_guitar_with_di',
      { guitar: elementName(guitar, plot.iconsBySlug) },
      removal(guitar, 'di')
    )
  )
}

/** A bass and its amp share one DI, whichever of the two has it. */
function bassRule(element, plot, context) {
  const partner = roleOf(element) === 'bass-amp' ? 'bass' : 'bass-amp'
  neighbourRule(element, plot, context, {
    test: (other) => roleOf(other) === partner && hasRow(plot, other, 'inputs', 'di'),
    within: BESIDE,
    key: 'di',
    param: 'other',
    removable: true,
    doubled: 'band_space_tech_rider.patch_suggestions.bass_di_doubled',
    unchecked: 'band_space_tech_rider.patch_suggestions.bass_di_unchecked'
  })
}

/** A DI or a mic beside a source that already has its inputs is most likely that same source. */
function extraInputRule(element, plot, context) {
  neighbourRule(element, plot, context, {
    test: (other) => roleOf(other) !== 'extra-input' && hasInputs(plot, other),
    within: NEAR,
    key: 'line',
    param: 'source',
    // A mic is not a DI: the only fix offered is « Retirer la DI en double ».
    removable: false,
    doubled: 'band_space_tech_rider.patch_suggestions.extra_input_doubled',
    unchecked: 'band_space_tech_rider.patch_suggestions.extra_input_unchecked'
  })
}

/**
 * Gear a neighbour already counts: a kit and a separate part of one (a kick, a stool, a rug) suggest
 * it under the same keys, so whichever is placed second starts without those rows, either way round.
 */
function sharedGearRule(partnerRole) {
  return (element, plot, context) => {
    const shared = suggestionItems(element, languageOf(plot))
      .map((item) => ({
        item,
        partner: nearestElement(
          element,
          plot,
          (other) => roleOf(other) === partnerRole && hasRow(plot, other, item.list, item.key),
          NEAR
        )
      }))
      .filter(({ partner }) => partner !== null)
    if (shared.length === 0) return

    for (const { item } of shared) context.unchecked.add(`${item.list}:${item.key}`)
    const doubled = shared.filter(({ item }) => hasRow(plot, element, item.list, item.key))
    const listed = doubled.length > 0 ? doubled : shared
    const params = {
      neighbours: [
        ...new Set(listed.map(({ partner }) => elementName(partner, plot.iconsBySlug)))
      ].join(', '),
      rows: listed.map(({ item }) => item.name).join(', ')
    }
    context.hints.push(
      doubled.length > 0
        ? hint('band_space_tech_rider.patch_suggestions.shared_gear_doubled', params)
        : hint('band_space_tech_rider.patch_suggestions.shared_gear_unchecked', params)
    )
  }
}

const RULES = {
  kit: sharedGearRule('kit-part'),
  'electric-guitar': guitarRule,
  'guitar-amp': guitarAmpRule,
  bass: bassRule,
  'bass-amp': bassRule,
  'kit-part': sharedGearRule('kit'),
  'extra-input': extraInputRule
}

/**
 * What the stage around an element says about its suggestions: which start unchecked when it is
 * placed (as `list:key`), and what to tell the band about the rows already there. A rule only
 * changes what starts checked or offers a fix: nothing is removed behind the band's back.
 *
 * @returns {{ unchecked: Set<string>, hints: Array<{ key: string, params: object, remove: {elementId: string, list: string, key: string}|null }> }}
 */
export function contextFor(element, plot) {
  const context = { unchecked: new Set(), hints: [] }
  RULES[roleOf(element)]?.(element, plot, context)

  return context
}

/**
 * The suggestions placing an element adds: those checked by default that the stage does not
 * uncheck, in the lists the rider has a section for.
 */
export function placedSuggestions(element, plot) {
  const { unchecked } = contextFor(element, plot)

  return suggestionsFor(element, plot.iconsBySlug, plot.stage, languageOf(plot)).filter(
    (suggestion) =>
      suggestion.checked &&
      plot.rows[suggestion.list] !== undefined &&
      !unchecked.has(`${suggestion.list}:${suggestion.key}`)
  )
}

/**
 * The suggestions placing `elements` one after the other adds to `lists`. Each sees the rows of
 * those before it, so a bass amp placed after its bass does not get a second DI. A list just created
 * is filled alone: the others already hold what the band kept, and unticked.
 *
 * @returns {Array<{ element: object, suggestion: object }>}
 */
export function placedEntries(elements, plot, lists = ROW_LISTS) {
  const rows = Object.fromEntries(
    Object.entries(plot.rows).map(([list, listRows]) => [list, [...listRows]])
  )
  const entries = []
  for (const element of elements) {
    for (const suggestion of placedSuggestions(element, { ...plot, rows })) {
      if (!lists.includes(suggestion.list)) continue
      entries.push({ element, suggestion })
      rows[suggestion.list].push({ element_id: element.id, suggestion: suggestion.key })
    }
  }

  return entries
}

/** A DI or a mic joins the group of the source it stands next to. */
function groupFor(element, plot) {
  const own = SUGGESTIONS[element.icon]?.group
  if (own) return own
  const source = nearestElement(
    element,
    plot,
    (other) => SOURCE_GROUPS.includes(SUGGESTIONS[other.icon]?.group),
    NEAR
  )

  return source ? SUGGESTIONS[source.icon].group : 'machines'
}

/** Where a new row goes among the others added with it: its group, its element in the order placed, its rank. */
function orderOf({ element, suggestion }, plot) {
  const group = suggestion.list === 'outputs' ? 'monitors' : groupFor(element, plot)

  return [
    GROUP_ORDER.indexOf(group),
    plot.elements.findIndex((other) => other.id === element.id),
    suggestion.index
  ]
}

function compareOrder(a, b) {
  for (let i = 0; i < a.length; i++) if (a[i] !== b[i]) return a[i] - b[i]
  return 0
}

/** Two « BACK VOX » become « BACK VOX » and « BACK VOX 2 », so the console's scribble strips tell them apart. */
function uniqueName(name, rows) {
  const taken = new Set(rows.map((row) => (row.name ?? '').toLocaleUpperCase('fr-FR')))
  if (!taken.has(name.toLocaleUpperCase('fr-FR'))) return name
  let n = 2
  while (taken.has(`${name} ${n}`.toLocaleUpperCase('fr-FR'))) n++

  return `${name} ${n}`
}

/** A line of backline counts its gear, and the organiser provides it until the band says otherwise. */
function backlineRowFrom(element, suggestion) {
  return {
    ...blankBacklineRow(),
    name: suggestion.name,
    quantity: suggestion.qty ?? 1,
    element_id: element.id,
    suggestion: suggestion.key
  }
}

/** An input suggests its microphone, stand and 48V, an output its monitor type. */
function rowFrom(element, suggestion) {
  return {
    ...blankPatchRow(),
    stereo: suggestion.stereo,
    microphone: suggestion.microphone ?? '',
    element_id: element.id,
    suggestion: suggestion.key,
    stand: suggestion.stand ?? '',
    phantom_power: suggestion.phantom ?? false,
    monitor_type: suggestion.type ?? ''
  }
}

/**
 * The rows for `entries` (`{ element, suggestion }`), by list, in the order of GROUP_ORDER. A patch
 * row takes the next free channel after the plot's rows and those before it, as patchGrid.js numbers
 * a new row; a line of backline has no channel.
 *
 * @returns {{ inputs: object[], outputs: object[], backline: object[] }}
 */
export function suggestedRows(entries, plot) {
  const added = Object.fromEntries(ROW_LISTS.map((list) => [list, []]))
  const ordered = entries
    .map((entry) => ({ entry, order: orderOf(entry, plot) }))
    .sort((a, b) => compareOrder(a.order, b.order))

  for (const { entry } of ordered) {
    const { element, suggestion } = entry
    if (suggestion.list === 'backline') {
      added.backline.push(backlineRowFrom(element, suggestion))
      continue
    }
    const taken = [...(plot.rows[suggestion.list] ?? []), ...added[suggestion.list]]
    const row = rowFrom(element, suggestion)
    added[suggestion.list].push({
      ...row,
      name: uniqueName(suggestion.name, taken),
      channel: nextChannelFor(row, taken)
    })
  }

  return added
}
