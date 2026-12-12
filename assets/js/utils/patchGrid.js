import { i18n } from '../i18n/index.js'
import { gridRowOf, payloadRowOf } from './riderGridRows.js'

/**
 * The rules of the patch list table (#1099), kept out of the component so they can be tested:
 * which channels a row takes, what a new row is numbered, and how a selection grows.
 */

/**
 * A patch list row with every column at its blank value. The grid's new row, a row read from the API
 * and a row the stage plot proposes all start from it, so a new column is added here once.
 */
export function blankPatchRow() {
  return {
    channel: null,
    stereo: false,
    name: '',
    microphone: '',
    routing: '',
    colour: null,
    element_id: null,
    suggestion: null,
    stand: '',
    phantom_power: false,
    monitor_type: ''
  }
}

export function gridRowFrom(apiRow) {
  return gridRowOf(blankPatchRow(), apiRow)
}

export function payloadRowFrom(row) {
  return payloadRowOf(blankPatchRow(), row)
}

/** Whether an option contains what has been typed, ignoring case. An empty query matches all. */
export function queryMatcher(query) {
  const needle = (query ?? '').trim().toLowerCase()

  return (option) => needle === '' || option.toLowerCase().includes(needle)
}

/** A stereo row takes its channel and the next, as a pair on a console. */
export function occupiedChannels(row) {
  if (row.channel === null || row.channel === undefined) return []

  return row.stereo ? [row.channel, row.channel + 1] : [row.channel]
}

/**
 * The channels as a console reads them: « 1-8 », or « 1-8, 12 » around a gap. Null for none.
 * Mirrors TechRiderStagePlotPrintLayout::channelRanges(), so the Plan reads as the PDF prints.
 */
export function channelRanges(channels) {
  const ranges = []
  for (const channel of [...new Set(channels)].sort((a, b) => a - b)) {
    const last = ranges.at(-1)
    if (last && channel === last[1] + 1) {
      last[1] = channel
    } else {
      ranges.push([channel, channel])
    }
  }
  if (ranges.length === 0) return null

  return ranges
    .map(([first, end]) => (first === end ? String(first) : `${first}-${end}`))
    .join(', ')
}

/** The channels each element's input rows take, as `channelRanges()` reads them, by element id. */
export function channelRangesByElement(inputRows) {
  const channelsByElement = {}
  for (const row of inputRows) {
    const channels = occupiedChannels(row)
    if (!row.element_id || channels.length === 0) continue
    channelsByElement[row.element_id] ??= []
    channelsByElement[row.element_id].push(...channels)
  }

  return Object.fromEntries(
    Object.entries(channelsByElement).map(([elementId, channels]) => [
      elementId,
      channelRanges(channels)
    ])
  )
}

/** How many console channels a row takes, its channel still blank or not: a stereo row two. */
function channelSpan(row) {
  return row.stereo ? 2 : 1
}

/** How many console channels the rows take, as the patch list's tabs count them. */
export function channelCount(rows) {
  return rows.reduce((count, row) => count + channelSpan(row), 0)
}

/** Every channel taken twice, stereo pairs included, so both rows of a clash can be marked. */
export function duplicateChannels(rows) {
  const seen = new Set()
  const duplicates = new Set()
  for (const channel of rows.flatMap(occupiedChannels)) {
    if (seen.has(channel)) duplicates.add(channel)
    seen.add(channel)
  }

  return duplicates
}

export function rowClashes(row, duplicates) {
  return occupiedChannels(row).some((channel) => duplicates.has(channel))
}

/** The last channel a row can take, as TechRiderPatchRows::MAX_CHANNEL. */
export const MAX_CHANNEL = 999

/**
 * One past the highest channel taken, so adding rows in order never lands on a duplicate. Null
 * past the last channel: the new row then asks for a number instead of being born invalid.
 */
export function nextChannel(rows) {
  const taken = rows.flatMap(occupiedChannels)
  const next = taken.length === 0 ? 1 : Math.max(...taken) + 1

  return next > MAX_CHANNEL ? null : next
}

/** Whether a row fits on the console from `channel`, a stereo one taking the channel after it too. */
export function fitsOnConsole(channel, stereo) {
  return channel !== null && channel >= 1 && channel + (stereo ? 1 : 0) <= MAX_CHANNEL
}

/**
 * The channel `row` takes when added after `rows`. Null where it would not fit, a stereo row on the
 * last channel included: the grid then asks for a number rather than send a row the server refuses.
 */
export function nextChannelFor(row, rows) {
  const channel = nextChannel(rows)

  return fitsOnConsole(channel, row.stereo) ? channel : null
}

/** The channels the rows get when renumbered in the order shown, a stereo row taking two. */
export function renumberedChannels(rows, start = 1) {
  let channel = start

  return rows.map((row) => {
    const assigned = channel
    channel += channelSpan(row)
    return assigned
  })
}

/** How the channel reads in the table and the PDF: « 8-9 » for a stereo pair. */
export function channelLabel(row) {
  if (row.channel === null || row.channel === undefined) return ''

  return row.stereo ? `${row.channel}-${row.channel + 1}` : String(row.channel)
}

/**
 * The selection after a click on a row's checkbox. A plain or Ctrl/Cmd click toggles that row;
 * Maj + clic selects every row between the last one clicked and this one, as a file manager does.
 *
 * @param {string[]} orderedKeys the rows in the order shown
 * @param {Set<string>} selected
 * @param {string|null} anchorKey the last row clicked without Maj
 * @param {string} clickedKey
 * @param {boolean} isRange whether Maj was held
 * @returns {{ selected: Set<string>, anchorKey: string }}
 */
export function selectionAfterClick(orderedKeys, selected, anchorKey, clickedKey, isRange) {
  const anchorIndex = anchorKey === null ? -1 : orderedKeys.indexOf(anchorKey)
  if (isRange && anchorIndex !== -1) {
    const clickedIndex = orderedKeys.indexOf(clickedKey)
    const [from, to] = [anchorIndex, clickedIndex].sort((a, b) => a - b)

    return {
      selected: new Set([...selected, ...orderedKeys.slice(from, to + 1)]),
      anchorKey
    }
  }

  const next = new Set(selected)
  if (next.has(clickedKey)) {
    next.delete(clickedKey)
  } else {
    next.add(clickedKey)
  }

  return { selected: next, anchorKey: clickedKey }
}

/**
 * What the Micro / DI cell offers for what has been typed so far: the catalogue, then the band's
 * own models with how often each is used, both narrowed to what contains the text.
 *
 * @param {string} query
 * @param {{ used: {name: string, usage_count: number}[], catalogue: string[] }} suggestions
 */
export function microphoneSuggestionGroups(query, suggestions) {
  const matches = queryMatcher(query)

  const groups = [
    {
      label: i18n.global.t('band_space_tech_rider.patch_grid.microphone_suggestions'),
      items: suggestions.catalogue.filter(matches).map((name) => ({ name, usageCount: null }))
    },
    {
      label: i18n.global.t('band_space_tech_rider.patch_grid.microphone_used'),
      items: suggestions.used
        .filter(({ name }) => matches(name))
        .map(({ name, usage_count }) => ({ name, usageCount: usage_count }))
    }
  ]

  return groups.filter((group) => group.items.length > 0)
}
