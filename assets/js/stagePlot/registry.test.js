import assert from 'node:assert/strict'
import { readFile } from 'node:fs/promises'
import { describe, it } from 'node:test'
import { BUILDERS, COLOURED_SLUGS, MODELS } from './registry.js'

/**
 * The models and their committed pictures are two halves that live apart: `npm run stage-plot-artwork`
 * writes one manifest entry per model, each variant's included. A builder or a variant added without
 * running it, or one removed while its pictures stay, fails here. Run with `npm test`.
 */
const MANIFEST = new URL(
  '../../../public/images/band_space/stage_plot/manifest.json',
  import.meta.url
)

describe('stage plot registry', () => {
  it('has a manifest entry for every model, and a model for every entry', async () => {
    const manifest = JSON.parse(await readFile(MANIFEST, 'utf8'))

    assert.deepEqual(
      Object.keys(manifest.footprints).sort(),
      MODELS.map((model) => model.name).sort()
    )
  })

  it("files a kick drum's variants after its default model", () => {
    assert.deepEqual(
      MODELS.filter((model) => model.slug === 'kick_drum').map((model) => model.name),
      [
        'kick_drum',
        'kick_drum.one_tom',
        'kick_drum.two_toms',
        'kick_drum.double_pedal',
        'kick_drum.double_pedal_one_tom',
        'kick_drum.double_pedal_two_toms'
      ]
    )
  })

  it('names only slugs it builds as taking a colour', () => {
    for (const slug of COLOURED_SLUGS) assert.ok(BUILDERS[slug], slug)
  })
})
