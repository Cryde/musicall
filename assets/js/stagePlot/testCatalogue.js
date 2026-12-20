// The catalogue as the endpoint serves what the stage plot tests read, by slug (#1538): each model's
// footprint as `npm run stage-plot-artwork` measured it, its versions, its properties, the drum rug's
// sizes and the kit tiles' names. Node only, for the tests.
import { readFile } from 'node:fs/promises'
import SCHEMA from './propertySchema.json' with { type: 'json' }

const MANIFEST = new URL(
  '../../../public/images/band_space/stage_plot/manifest.json',
  import.meta.url
)
const { footprints } = JSON.parse(await readFile(MANIFEST, 'utf8'))

const KIT_NAMES = {
  drum_kit: { fr: 'Batterie', en: 'Drum kit' },
  drum_kit_jazz: { fr: 'Batterie jazz 4 fûts', en: '4-piece jazz kit' },
  drum_kit_double: { fr: 'Batterie double grosse caisse', en: 'Double kick drum kit' }
}

const entryOf = (name) => ({
  footprint_width: footprints[name].width,
  footprint_depth: footprints[name].depth,
  properties: SCHEMA[name] ?? null
})

function catalogue() {
  const bySlug = {}
  const names = Object.keys(footprints)
  for (const name of names.filter((model) => !model.includes('.'))) {
    bySlug[name] = { slug: name, label: name, ...entryOf(name), variants: [] }
  }
  for (const name of names.filter((model) => model.includes('.'))) {
    const [slug, value] = name.split('.')
    bySlug[slug].variants.push({ value, ...entryOf(name) })
  }
  bySlug.drum_rug.size_ranges = { width: { min: 1, max: 6 }, depth: { min: 1, max: 6 } }
  for (const [slug, labels] of Object.entries(KIT_NAMES)) {
    Object.assign(bySlug[slug], { label: labels.fr, document_labels: labels })
  }

  return bySlug
}

export const ICONS = catalogue()
