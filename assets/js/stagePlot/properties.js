// An element's properties (#1537): a drum's sizes, a cymbal's type, a finish, as the catalogue's
// `properties` declares them for its version. `props` holds only what differs from a default, sorted
// by name as it is written, and no `props` at all without any. Free of three.js.
import { sizeFormat } from '../utils/stagePlotScale.js'
import { PROPERTY_PARTS } from './catalogue.js'
import SCHEMA from './propertySchema.json' with { type: 'json' }
import { modelName } from './variants.js'

const INSPECTOR = 'band_space_tech_rider.inspector.properties'

/** Each choice's name, its none's, and the namespace naming each of its values after itself. */
const CHOICES = {
  finish: {
    labelKey: 'band_space_tech_rider.finish.title',
    noneKey: 'band_space_tech_rider.finish.none',
    words: 'band_space_tech_rider.finish'
  },
  type: { labelKey: 'band_space_tech_rider.inspector.properties.type', words: INSPECTOR }
}

/**
 * Every key propertyLabels() builds from a value or a measure, written out: a value this build does
 * not name shows as stored, and the catalogue's test finds each key here.
 */
const NAMED = new Set([
  'band_space_tech_rider.finish.black',
  'band_space_tech_rider.finish.white',
  'band_space_tech_rider.finish.silver',
  'band_space_tech_rider.finish.red',
  'band_space_tech_rider.finish.blue',
  'band_space_tech_rider.finish.green',
  'band_space_tech_rider.finish.natural_wood',
  'band_space_tech_rider.finish.dark_wood',
  'band_space_tech_rider.inspector.properties.crash',
  'band_space_tech_rider.inspector.properties.ride',
  'band_space_tech_rider.inspector.properties.china',
  'band_space_tech_rider.inspector.properties.splash',
  'band_space_tech_rider.inspector.properties.diameter',
  'band_space_tech_rider.inspector.properties.depth'
])

/** `props` as a map: PHP reads an empty map back as an empty list, and an element may have none. */
export function storedProps(props) {
  return props && typeof props === 'object' && !Array.isArray(props) ? props : {}
}

export function hasProps(props) {
  return Object.keys(storedProps(props)).length > 0
}

/** `props` sorted by name, so two documents holding the same read the same. */
export function sortedProps(props) {
  return Object.fromEntries(
    Object.entries(storedProps(props)).sort(([a], [b]) => a.localeCompare(b))
  )
}

/** Whether `stored` sets a property away from its default: a default sent anyway does not. */
function isChanged(property, stored) {
  return Object.hasOwn(stored, property.name) && stored[property.name] !== property.default
}

/** Every property's value: the element's own, else its default. */
export function propertyValues(properties, props) {
  const stored = storedProps(props)

  return Object.fromEntries(
    (properties ?? []).map(({ name, default: fallback }) => [
      name,
      Object.hasOwn(stored, name) ? stored[name] : fallback
    ])
  )
}

/** What `props` keeps under a version's `properties`: none it does not have, no default, sorted. */
export function propsUnder(properties, props) {
  const stored = storedProps(props)

  return sortedProps(
    Object.fromEntries(
      (properties ?? [])
        .filter((property) => isChanged(property, stored))
        .map(({ name }) => [name, stored[name]])
    )
  )
}

/** `props` with `name` set to `value`, a value back to its default removed. */
export function withProperty(properties, props, name, value) {
  return propsUnder(properties, { ...storedProps(props), [name]: value })
}

/**
 * A model's values in 3D: the element's own, else the defaults of propertySchema.json, a mirror of
 * TechRiderStagePlotIcon::properties(). A version it does not list reads as its entry.
 */
export function modelValues(slug, variant, props) {
  return propertyValues(SCHEMA[modelName(slug, variant)] ?? SCHEMA[slug], props)
}

/** « 5,5" » in French, 5.5" in English: a size in inches. */
export function inchesIn(locale) {
  const number = sizeFormat(locale)

  return (value) => `${number.format(value)}"`
}

/** A number's measure within its row: `diameter` for `tom_1_diameter`. */
function measureOf({ name, part }) {
  return part ? name.slice(part.length + 1) : name
}

/**
 * The rows « Propriétés » shows, in the catalogue's order: each drum's sizes side by side under its
 * part, each choice on its own.
 *
 * @returns {Array<{kind: 'size', part: string|null, properties: object[]} | {kind: 'choice', property: object}>}
 */
export function propertyRows(properties) {
  const rows = []
  for (const property of properties ?? []) {
    const last = rows.at(-1)
    if (property.kind === 'choice') rows.push({ kind: 'choice', property })
    else if (last?.kind === 'size' && last.part === property.part) last.properties.push(property)
    else rows.push({ kind: 'size', part: property.part, properties: [property] })
  }

  return rows
}

/** The rows holding a value away from its default, what a short summary of the element names. */
export function changedRows(properties, props) {
  const stored = storedProps(props)
  const isSet = (property) => isChanged(property, stored)

  return propertyRows(properties).filter((row) =>
    row.kind === 'choice' ? isSet(row.property) : row.properties.some(isSet)
  )
}

/**
 * The words each property is shown with, translated by `t`: a row's drum by its part, the element's
 * own by its entry (`model`, with its `slug` and `label`), a number's measure, a choice and its values.
 */
export function propertyLabels(t, model) {
  const translated = (key, fallback) => (key ? t(key) : fallback)
  const named = (key, fallback) => translated(NAMED.has(key) ? key : null, fallback)

  return {
    part: (part) => translated(PROPERTY_PARTS[part ?? model.slug], part ?? model.label),
    measure: (property) => named(`${INSPECTOR}.${measureOf(property)}`, measureOf(property)),
    choice: (property) => translated(CHOICES[property.name]?.labelKey, property.name),
    value: (property, value) => {
      const choice = CHOICES[property.name]
      if (value === null) return translated(choice?.noneKey, '')

      return named(choice ? `${choice.words}.${value}` : null, String(value))
    }
  }
}

/** A row's name: its drum's for a row of sizes, the choice's own for a choice. */
export function rowLabel(row, labels) {
  return row.kind === 'size' ? labels.part(row.part) : labels.choice(row.property)
}

/** A choice's options in « Propriétés »: « D'origine » first when its default is none. */
export function choiceOptions(property, labels) {
  return [...(property.default === null ? [null] : []), ...property.values].map((value) => ({
    value,
    label: labels.value(property, value)
  }))
}
