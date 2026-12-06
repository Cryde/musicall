import assert from 'node:assert/strict'
import { readFile } from 'node:fs/promises'
import { describe, it } from 'node:test'
import { BUILDERS, COLOURED_SLUGS } from './registry.js'

/**
 * The models and their committed pictures are two halves that live apart: `npm run stage-plot-artwork`
 * writes one manifest entry per builder. A builder added without running it, or one removed while its
 * pictures stay, fails here. Run with `npm test`.
 */
const MANIFEST = new URL(
  '../../../public/images/band_space/stage_plot/manifest.json',
  import.meta.url
)

describe('stage plot registry', () => {
  it('has a manifest entry for every builder, and a builder for every entry', async () => {
    const manifest = JSON.parse(await readFile(MANIFEST, 'utf8'))

    assert.deepEqual(Object.keys(manifest.footprints).sort(), Object.keys(BUILDERS).sort())
  })

  it('names only slugs it builds as taking a colour', () => {
    for (const slug of COLOURED_SLUGS) assert.ok(BUILDERS[slug], slug)
  })
})
