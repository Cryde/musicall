import { i18n } from '../i18n/index.js'

/**
 * The backline's columns, in order, as both the editor and the PDF name them (#1467). Mirrors the PHP
 * enum TechRiderBacklineColumn, pinned by TechRiderBacklineColumnsTest. The editor shows
 * backlineColumnLabel(), from the catalogue.
 */
export const BACKLINE_COLUMNS = Object.freeze([
  { field: 'quantity', label: 'Qté' },
  { field: 'name', label: 'Désignation' },
  { field: 'provided_by', label: 'Fourni par' },
  { field: 'note', label: 'Note' }
])

/** Who brings a line, the organiser first since it is the default. Mirrors TechRiderBacklineProvider. */
export const BACKLINE_PROVIDERS = Object.freeze([
  { value: 'venue', label: "L'organisateur" },
  { value: 'band', label: 'Le groupe' }
])

export const DEFAULT_BACKLINE_PROVIDER = BACKLINE_PROVIDERS[0].value

/** « Le groupe », what « Fourni par le groupe » sets every line of an element to (#1539). */
export const BAND_BACKLINE_PROVIDER = BACKLINE_PROVIDERS[1].value

const COLUMN_LABEL_KEYS = Object.freeze({
  quantity: 'band_space_tech_rider.backline_column.quantity',
  name: 'band_space_tech_rider.backline_column.name',
  provided_by: 'band_space_tech_rider.backline_column.provided_by',
  note: 'band_space_tech_rider.backline_column.note'
})

const PROVIDER_LABEL_KEYS = Object.freeze({
  venue: 'band_space_tech_rider.backline_provider.venue',
  band: 'band_space_tech_rider.backline_provider.band'
})

/** A column's name, or null for a field that is not a column. */
export function backlineColumnLabel(field) {
  const key = COLUMN_LABEL_KEYS[field]
  return key ? i18n.global.t(key) : null
}

export function backlineProviderLabel(value) {
  const key = PROVIDER_LABEL_KEYS[value]
  return key ? i18n.global.t(key) : null
}
