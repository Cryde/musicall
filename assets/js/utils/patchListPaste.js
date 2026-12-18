import {
  blankPatchRow,
  duplicateChannels,
  fitsOnConsole,
  nextChannelFor,
  rowClashes
} from './patchGrid.js'
import { foldForSearch } from './searchText.js'

/**
 * A block pasted into the patch list from a spreadsheet (#1100). Excel, Google Sheets and Numbers
 * copy a range as tab separated lines, quoting a cell that holds a tab, a line break or a quote.
 */

/** What a header cell may say for each column, compared once normalised (see headerKey). */
const HEADER_NAMES = {
  channel: ['canal', 'ch', 'channel', 'voie', 'n°', '#', 'entree', 'input', 'mix', 'aux'],
  name: ['nom', 'source', 'name', 'instrument', 'destination'],
  microphone: ['micro', 'mic', 'di', 'micro/di', 'mic/di', 'microphone'],
  stand: ['pied', 'stand'],
  phantom_power: ['48v', '+48v', 'phantom', 'phantom power'],
  routing: ['routage', 'routing', 'insert'],
  monitor_type: ['type']
}

/** A 48V cell that says no. Any other filled cell says yes, as a sheet ticks it with « x » or « oui ». */
const PHANTOM_POWER_NO = /^(?:non|no|n|0|false|faux|off|[-\u2013\u2014])$/i

const CHANNEL_IN_TEXT = /(\d+)(?:\s*[-/]\s*(\d+))?/
const CHANNEL = new RegExp(`^${CHANNEL_IN_TEXT.source}$`)

/**
 * The cells of tab separated text, row by row. A quoted cell keeps its tabs, line breaks and doubled
 * quotes; a quote anywhere else is plain text, as in `Wedge 15"`.
 */
export function clipboardCells(text) {
  const source = text.replace(/\r\n?/g, '\n')
  const rows = []
  let cells = []
  let start = 0

  for (;;) {
    const { value, end } = readCell(source, start)
    cells.push(value)
    if (end >= source.length || source[end] === '\n') {
      rows.push(cells)
      cells = []
    }
    if (end >= source.length) return rows
    start = end + 1
  }
}

/** The cell starting at `start`, and where it ends: on the tab or line break after it. */
function readCell(source, start) {
  if (source[start] === '"') {
    const quoted = readQuotedCell(source, start)
    if (quoted) return quoted
  }

  const delimiter = /[\t\n]/g
  delimiter.lastIndex = start
  const end = delimiter.exec(source)?.index ?? source.length

  return { value: source.slice(start, end), end }
}

/** Null when the quote never closes before a tab, a line break or the end: the cell is then plain text. */
function readQuotedCell(source, start) {
  let value = ''
  let from = start + 1

  for (;;) {
    const quote = source.indexOf('"', from)
    if (quote === -1) return null
    value += source.slice(from, quote)
    if (source[quote + 1] === '"') {
      value += '"'
      from = quote + 2
      continue
    }
    const end = quote + 1
    return end === source.length || source[end] === '\t' || source[end] === '\n'
      ? { value, end }
      : null
  }
}

/** « Micro / DI », « Entrée », « Ch. » read as `micro/di`, `entree`, `ch`. */
function headerKey(cell) {
  return foldForSearch(cell)
    .replace(/\s*\/\s*/g, '/')
    .replace(/\s+/g, ' ')
    .replace(/[.:]+$/, '')
}

/**
 * The column each cell of a header row names, null for one it does not. A column named twice is
 * taken from its first cell. Null overall when the row reads as data: most of its filled cells must
 * name a column, so a line such as « Basse | DI » is not mistaken for a header.
 */
function headerColumns(cells, fields) {
  const taken = new Set()
  const columns = cells.map((cell) => {
    const key = headerKey(cell)
    const field = fields.find((candidate) => HEADER_NAMES[candidate]?.includes(key))
    if (!field || taken.has(field)) return null
    taken.add(field)
    return field
  })
  const filled = cells.filter((cell) => cell.trim() !== '').length

  return taken.size * 2 > filled ? columns : null
}

/** Without a header, the grid's order, starting at « Canal » only when the first cells read as channels. */
function positionalColumns(rows, fields) {
  const firstCells = rows.map((cells) => cells[0].trim()).filter((cell) => cell !== '')
  const startsWithChannel = firstCells.length > 0 && firstCells.every((cell) => CHANNEL.test(cell))

  return startsWithChannel ? fields : fields.filter((field) => field !== 'channel')
}

/**
 * « 7 » is mono, « 1-2 » or « 1/2 » a stereo pair; any other text yields its first number. A channel
 * off the console is null, to be numbered, as one stray cell would get the whole list refused.
 */
function channelFrom(cell) {
  const match = CHANNEL_IN_TEXT.exec(cell)
  if (!match) return { channel: null, stereo: false }

  const channel = Number(match[1])
  const stereo = match[2] !== undefined && Number(match[2]) === channel + 1

  return { channel: fitsOnConsole(channel, stereo) ? channel : null, stereo }
}

function rowFrom(cells, columns, limits) {
  const row = blankPatchRow()
  columns.forEach((field, index) => {
    // A text cell is one line in the grid, so a line break kept by a quoted cell reads as a space.
    const cell = (cells[index] ?? '').replace(/\s+/g, ' ').trim()
    if (!field || cell === '') return
    if (field === 'channel') {
      Object.assign(row, channelFrom(cell))
    } else if (field === 'phantom_power') {
      row.phantom_power = !PHANTOM_POWER_NO.test(cell)
    } else {
      // Cut as the cell's maxlength cuts a paste, rather than refused on save.
      row[field] = cell.slice(0, limits[field])
    }
  })

  return row
}

function isFilled(row) {
  const blank = blankPatchRow()
  return Object.keys(blank).some((field) => row[field] !== blank[field])
}

/**
 * `{ rows, columns }` for a block pasted into the grid (`fields` in the grid's order, `channel`
 * first), each channel as pasted or null. Null for a single value, which pastes into its cell.
 */
export function pastedPatchRows(text, fields, limits) {
  const rows = clipboardCells(text).filter((cells) => cells.some((cell) => cell.trim() !== ''))
  if (rows.length === 0 || (rows.length === 1 && rows[0].length === 1)) return null

  const header = headerColumns(rows[0], fields)
  const body = header ? rows.slice(1) : rows
  const columns = header ?? positionalColumns(rows, fields)
  const width = Math.max(...rows.map((cells) => cells.length))
  const parsed = body.map((cells) => rowFrom(cells, columns, limits)).filter(isFilled)
  if (parsed.length === 0) return null

  return { rows: parsed, columns: columns.slice(0, width).filter(Boolean) }
}

/**
 * The pasted rows with every missing channel filled in, following on after the highest one taken by
 * the grid and by the whole block, as the grid numbers a new row: null where it would not fit.
 */
export function numberPastedRows(rows, existingRows) {
  const taken = [...existingRows, ...rows.filter((row) => row.channel !== null)]

  return rows.map((row) => {
    if (row.channel !== null) return row
    const numbered = { ...row, channel: nextChannelFor(row, taken) }
    taken.push(numbered)

    return numbered
  })
}

/**
 * How many pasted rows take a channel already taken, by the grid or by another pasted row: the grid
 * paints them red once imported, so the bar says so before.
 */
export function clashingPastedRows(pastedRows, existingRows) {
  const duplicates = duplicateChannels([...existingRows, ...pastedRows])

  return pastedRows.filter((row) => rowClashes(row, duplicates)).length
}
