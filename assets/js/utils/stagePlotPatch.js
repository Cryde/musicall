import { DEFAULT_BACKLINE_PROVIDER } from '../constants/techRiderBacklineColumns.js'
import {
  DI_TYPES,
  MONITOR_TYPES,
  PATCH_STANDS,
  patchOptionIn
} from '../constants/techRiderPatchOptions.js'
import { KIT_SERIES } from '../stagePlot/families/drums/suggestions.js'
import { propertyValues, propsUnder } from '../stagePlot/properties.js'
import { SUGGESTIONS } from '../stagePlot/suggestions.js'
import { modelOf } from '../stagePlot/variants.js'
import { blankBacklineRow } from './backlineGrid.js'
import { blankPatchRow, nextChannelFor } from './patchGrid.js'
import { PATCH_DIRECTIONS } from './patchListTabs.js'
import { DEFAULT_RIDER_LANGUAGE, inRiderLanguage } from './riderLanguage.js'
import { groupMembers } from './stagePlotElementGroups.js'
import { elementName } from './stagePlotNames.js'
import { rowMatcher } from './stagePlotRowSections.js'
import { measureIn, sizeFormat, stageWidthOf, storedSize, toMetres } from './stagePlotScale.js'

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

/** The row an element's suggestion `key` made in one list, or null. */
export function linkedRow(rows, elementId, key) {
  return rows.find(rowMatcher([elementId], key)) ?? null
}

/** The rider's language, French on a plot read without one. */
const languageOf = (plot) => plot.language ?? DEFAULT_RIDER_LANGUAGE

/** An element's property values (#1537), as the catalogue declares them for its version. */
const valuesOf = (element, iconsBySlug) =>
  propertyValues(modelOf(element, iconsBySlug)?.properties, element.props)

/**
 * The rows an element's model suggests: its variant's own (#1528), else its entry's, and those its
 * property values bring, a ride's mic for a stand's ride (#1538).
 */
function itemsOf({ icon, variant }, values) {
  const entry = SUGGESTIONS[icon]
  const own = entry?.variants?.[variant] ?? entry?.items ?? []
  const byProperty = Object.entries(entry?.byProperty ?? {}).flatMap(
    ([name, byValue]) => byValue[values[name]] ?? []
  )

  return [...own, ...byProperty]
}

/** Each kit input key's place in a kit's order, its series in KIT_SERIES (#1538). */
const KIT_RANKS = new Map(
  KIT_SERIES.flatMap((series, rank) => series.keys.map((key) => [key, rank]))
)

const SIDES = ['L', 'R']

/**
 * The elements an element's kit inputs are told apart among: its group's pieces, in the order placed.
 * A kit drawn as one model, saved before #1538, keeps naming its own inputs.
 */
function kitMembers(element, elements) {
  const isPiece = (candidate) => roleOf(candidate) !== 'kit'
  const members =
    element.group && isPiece(element) ? groupMembers(elements, element.group).filter(isPiece) : []

  return members.some((member) => member.id === element.id)
    ? members.map((member) => (member.id === element.id ? element : member))
    : [element]
}

/**
 * The inputs of `members` (`{ element, items }`) sharing a series with another (#1538), each
 * `{ name, place }` by `${id} ${key}`: a pair by side, left first as the audience sees it, the others
 * numbered from the drummer's left, as they count their toms.
 */
function seriesNames(members) {
  const named = new Map()
  KIT_SERIES.forEach((series, rank) => {
    const found = members.flatMap(({ element, items }) =>
      items.flatMap((item, index) =>
        item.list === 'inputs' && KIT_RANKS.get(item.key) === rank ? [{ element, item, index }] : []
      )
    )
    if (found.length < 2) return
    const sided = series.sides && found.length === SIDES.length
    found.sort(
      (a, b) => (sided ? a.element.x - b.element.x : b.element.x - a.element.x) || a.index - b.index
    )
    found.forEach(({ element, item }, place) => {
      const name = `${series.name} ${sided ? SIDES[place] : place + 1}`
      named.set(`${element.id} ${item.key}`, { name, place })
    })
  })

  return named
}

/** `{diameter}` in a line's name: its element's property of that name (#1537). */
const PROPERTY_PLACEHOLDER = /\{(\w+)\}/g

/**
 * A name with its element's properties written in, each a size in inches in the rider's language,
 * or null when the catalogue gives no value for one of them.
 */
function withPropertiesIn(name, values, language) {
  const named = [...name.matchAll(PROPERTY_PLACEHOLDER)].map(([, property]) => property)
  if (named.length === 0) return name
  if (named.some((property) => typeof values[property] !== 'number')) return null
  const measure = measureIn(language)

  return name.replace(PROPERTY_PLACEHOLDER, (_placeholder, property) =>
    measure(values[property], 'inch')
  )
}

/**
 * An element's suggestions written in `language`. A line of backline and a monitor name themselves
 * in each language, a line naming its element's sizes with the catalogue's (#1537), a DI, a stand or
 * a monitor type follows the patch list's own lists, and the trade English of an input name or a
 * microphone model is the same in both.
 */
function suggestionItems(element, language, iconsBySlug) {
  const values = valuesOf(element, iconsBySlug)

  return itemsOf(element, values).map((item) => {
    const name = inRiderLanguage(item.name, language)
    const former = item.former ? inRiderLanguage(item.former, language) : null
    // Without the catalogue's sizes, a line keeps the name it had before it named them.
    const written = { ...item, name: withPropertiesIn(name, values, language) ?? former ?? name }
    if (former) written.former = former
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

/**
 * The line of backline a resizable element brings names the size the venue must provide (#1490):
 * a riser's, a drum rug's. Known once the catalogue says the element is resizable.
 */
function isSizedLine(suggestion, element, iconsBySlug) {
  return suggestion.list === 'backline' && Boolean(iconsBySlug[element.icon]?.size_ranges)
}

/** How a sized line names a height (#1540): « , hauteur 60 cm », « , 60 cm high ». */
const HEIGHT_IN_LINE = {
  fr: (measure) => `, hauteur ${measure}`,
  en: (measure) => `, ${measure} high`
}

/** A riser's height set away from its default (#1540), or null: at 40 cm it keeps the line it had. */
function changedHeight(element, iconsBySlug) {
  return propsUnder(modelOf(element, iconsBySlug)?.properties, element.props).height ?? null
}

/**
 * « Praticable 2,5 × 1,5 m », width by depth, or only the width of an element sized along it, then
 * its height when it is not the default: « Praticable 2,5 × 1,5 m, hauteur 60 cm ».
 */
function sizedName(name, element, iconsBySlug, stage, language) {
  const size = storedSize(element, iconsBySlug[element.icon], stageWidthOf(stage))
  const metres = sizeFormat(language)
  const sides = [size.width, size.depth].filter((side) => side !== undefined)
  const height = changedHeight(element, iconsBySlug)
  const sized = `${name} ${sides.map((side) => metres.format(side)).join(' × ')} m`

  return height === null
    ? sized
    : `${sized}${HEIGHT_IN_LINE[language](measureIn(language)(height, 'cm'))}`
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
 * its suggestions. The stage sizes a riser saved with only its `scale`. Among `elements`, the plot's,
 * an input a kit's piece shares with another of its group is told apart, with its `place` (#1538).
 */
export function suggestionsFor(
  element,
  iconsBySlug = {},
  stage = null,
  language = DEFAULT_RIDER_LANGUAGE,
  elements = []
) {
  const series = seriesNames(
    kitMembers(element, elements).map((member) => ({
      element: member,
      items: itemsOf(member, valuesOf(member, iconsBySlug))
    }))
  )

  return suggestionItems(element, language, iconsBySlug).map((suggestion, index) => {
    const inSeries =
      suggestion.list === 'inputs' ? series.get(`${element.id} ${suggestion.key}`) : null

    return {
      ...suggestion,
      index,
      name: inSeries?.name ?? suggestedName(element, suggestion, iconsBySlug, stage, language),
      ...(inSeries ? { place: inSeries.place } : {}),
      // Named bare before sizes were (#1490).
      ...(isSizedLine(suggestion, element, iconsBySlug) ? { former: suggestion.name } : {})
    }
  })
}

/**
 * The backline lines a resize, a version or a property renames (#1490, #1528, #1537), only while the
 * plot named them, now or before they named sizes: a name the band typed stays.
 *
 * @param {object} previous the element before, whole or only what changed
 * @returns {Array<{ row: object, name: string }>}
 */
export function renamedLines(element, previous, plot) {
  const language = languageOf(plot)
  const linesOf = (state) =>
    suggestionsFor(state, plot.iconsBySlug, plot.stage, language).filter(
      (line) => line.list === 'backline'
    )
  const before = linesOf({ ...element, ...previous })

  return linesOf(element).flatMap((line) => {
    const was = before.find((item) => item.key === line.key)
    const row = was ? linkedRow(plot.rows.backline ?? [], element.id, line.key) : null
    const namedByPlot = row !== null && [was.name, was.former].includes(row.name)

    // A grip let go where it was taken, or a property set back as it was, renames nothing.
    return namedByPlot && line.name !== was.name ? [{ row, name: line.name }] : []
  })
}

/**
 * The names the plot may have given an element's row, in the plot's language, always in the same order:
 * among its group, then alone, as a kit's input placed before its group was, each now then before the
 * names said sizes. None for a row the element does not suggest.
 */
export function givenNames(element, { list, key }, plot) {
  return [plot.elements, []].flatMap((elements) =>
    suggestionsFor(element, plot.iconsBySlug, plot.stage, languageOf(plot), elements)
      .filter((suggestion) => suggestion.list === list && suggestion.key === key)
      .flatMap(({ name, former }) => [name, former ?? name])
  )
}

/** A row's place in its element's suggestions, `list:key`. */
const suggestionKey = ({ list, key }) => `${list}:${key}`

/**
 * The rows a new version adds and removes (#1539), so a kick down to no tom loses its toms' rows; a row
 * the band renamed is theirs and stays. `previous` is the element before, whole or only what changed.
 */
export function versionRows(element, previous, plot) {
  const before = { ...element, ...previous }
  const language = languageOf(plot)
  const old = suggestionsFor(before, plot.iconsBySlug, plot.stage, language, plot.elements)
  const oldKeys = new Set(old.map(suggestionKey))
  const newKeys = new Set(
    suggestionsFor(element, plot.iconsBySlug, plot.stage, language, plot.elements).map(
      suggestionKey
    )
  )

  const added = placedEntries([element], plot).filter(
    ({ suggestion }) =>
      !oldKeys.has(suggestionKey(suggestion)) &&
      !hasRow(plot, element, suggestion.list, suggestion.key)
  )
  const removed = old
    .filter((was) => {
      const row = linkedRow(plot.rows[was.list] ?? [], element.id, was.key)

      return (
        !newKeys.has(suggestionKey(was)) &&
        row !== null &&
        isPlotName(row.name ?? '', givenNames(before, was, plot))
      )
    })
    .map(({ list, key }) => ({ list, key }))

  return { added, removed }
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

const hasInputs = (plot, element) => (plot.rows.inputs ?? []).some(rowMatcher([element.id]))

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
    const shared = suggestionItems(element, languageOf(plot), plot.iconsBySlug)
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

  return suggestionsFor(
    element,
    plot.iconsBySlug,
    plot.stage,
    languageOf(plot),
    plot.elements
  ).filter(
    (suggestion) =>
      suggestion.checked &&
      plot.rows[suggestion.list] !== undefined &&
      !unchecked.has(`${suggestion.list}:${suggestion.key}`)
  )
}

/**
 * The suggestions placing `elements` one after the other adds to `lists`. Each sees the rows of
 * those before it, so a bass amp placed after its bass does not get a second DI. A list just created
 * is filled alone: the others already hold what the band kept, and unticked. A kit tile ticks the
 * inputs `tickedInputs` holds by id for a piece, when it ticks fewer than the piece would (#1538).
 *
 * @param {Map<string, string[]>} tickedInputs
 * @returns {Array<{ element: object, suggestion: object }>}
 */
export function placedEntries(elements, plot, lists = ROW_LISTS, tickedInputs = new Map()) {
  const rows = Object.fromEntries(
    Object.entries(plot.rows).map(([list, listRows]) => [list, [...listRows]])
  )
  const entries = []
  for (const element of elements) {
    const ticked = tickedInputs.get(element.id)
    for (const suggestion of placedSuggestions(element, { ...plot, rows })) {
      if (!lists.includes(suggestion.list)) continue
      if (ticked && suggestion.list === 'inputs' && !ticked.includes(suggestion.key)) continue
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

/** Each element's place in the order placed, and each element group's, its first member's. */
function placesOf(elements) {
  const places = new Map()
  elements.forEach((element, index) => {
    places.set(element.id, index)
    if (element.group && !places.has(element.group)) places.set(element.group, index)
  })

  return places
}

/**
 * Where a new row goes among the others added with it: its group, its element group or its element in
 * the order placed, a drum input by the kit's order (#1538), its element, its rank.
 */
function orderOf({ element, suggestion }, plot, places) {
  const group = suggestion.list === 'outputs' ? 'monitors' : groupFor(element, plot)
  const kitRank = suggestion.list === 'inputs' ? KIT_RANKS.get(suggestion.key) : undefined

  return [
    GROUP_ORDER.indexOf(group),
    places.get(element.group) ?? places.get(element.id),
    kitRank ?? KIT_SERIES.length,
    suggestion.place ?? 0,
    places.get(element.id),
    suggestion.index
  ]
}

function compareOrder(a, b) {
  for (let i = 0; i < a.length; i++) if (a[i] !== b[i]) return a[i] - b[i]
  return 0
}

/** « BACK VOX 2 »: `name` told apart from the rows already bearing it, which isNumbered() reads back. */
const numberedName = (name, n) => `${name} ${n}`

/** Whether `name` is `given` as uniqueName() numbers it. */
export function isNumbered(name, given) {
  const numbered = numberedName(given, '')

  return name.startsWith(numbered) && /^\d+$/.test(name.slice(numbered.length))
}

/** Two « BACK VOX » become « BACK VOX » and « BACK VOX 2 », so the console's scribble strips tell them apart. */
function uniqueName(name, rows) {
  const taken = new Set(rows.map((row) => (row.name ?? '').toLocaleUpperCase('fr-FR')))
  if (!taken.has(name.toLocaleUpperCase('fr-FR'))) return name
  let n = 2
  while (taken.has(numberedName(name, n).toLocaleUpperCase('fr-FR'))) n++

  return numberedName(name, n)
}

/**
 * Whether `name` is one of `names` the plot gave a row, or one of them as uniqueName() numbers it. A
 * band's own « TOM 3 » beside a plot's « TOM » reads as the plot's too.
 */
function isPlotName(name, names) {
  return names.some((given) => name === given || isNumbered(name, given))
}

/**
 * The provider each element's lines of backline share, by element id, null for an element whose lines
 * name several (#1539).
 */
function sharedProviders(lines) {
  const providers = new Map()
  for (const { element_id: id, provided_by: provider } of lines) {
    providers.set(id, providers.has(id) && providers.get(id) !== provider ? null : provider)
  }

  return providers
}

/** A line of backline counts its gear, provided by `provider`. */
function backlineRowFrom(element, suggestion, provider) {
  return {
    ...blankBacklineRow(),
    name: suggestion.name,
    quantity: suggestion.qty ?? 1,
    provided_by: provider,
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
  const places = placesOf(plot.elements)
  // A new line takes the provider its element's other lines share, else the organiser's (#1539).
  const providers = sharedProviders(plot.rows.backline ?? [])
  const ordered = entries
    .map((entry) => ({ entry, order: orderOf(entry, plot, places) }))
    .sort((a, b) => compareOrder(a.order, b.order))

  for (const { entry } of ordered) {
    const { element, suggestion } = entry
    if (suggestion.list === 'backline') {
      const provider = providers.get(element.id) ?? DEFAULT_BACKLINE_PROVIDER
      added.backline.push(backlineRowFrom(element, suggestion, provider))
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
