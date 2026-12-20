// The models of the stage plot, one builder per slug of TechRiderStagePlotIcon, gathered from each
// family's models.js. Real sizes in metres, the front toward the audience (+z). The manifest the
// artwork script writes is pinned to this registry by registry.test.js, and to the enum by
// TechRiderStagePlotIconArtworkTest.
import * as THREE from 'three'
import { bake } from './bake.js'
import { ICON_VARIANTS } from './catalogue.js'
import * as AMPS from './families/amps/models.js'
import * as AUDIO from './families/audio/models.js'
import * as DRUMS from './families/drums/models.js'
import * as GUITARS from './families/guitars/models.js'
import * as KEYS from './families/keys/models.js'
import * as LIGHTING from './families/lighting/models.js'
import * as MACHINES from './families/machines/models.js'
import * as OTHER from './families/other/models.js'
import * as PERCUSSION from './families/percussion/models.js'
import * as STRINGS from './families/strings/models.js'
import * as WINDS from './families/winds/models.js'
import { centreFootprint, poolsUnderBeams } from './geometry.js'
import { releaseLazyRecords } from './lazyRecord.js'
import { releaseTintedMaterials } from './materials.js'
import { modelName, variantsOf } from './variants.js'

// Each family's models.js exports BUILDERS and COLOURED, so a new model only edits its own family.
const FAMILIES = [
  DRUMS,
  PERCUSSION,
  GUITARS,
  STRINGS,
  KEYS,
  WINDS,
  AMPS,
  MACHINES,
  AUDIO,
  LIGHTING,
  OTHER
]

export const BUILDERS = Object.assign({}, ...FAMILIES.map((family) => family.BUILDERS))

/** The slugs whose model takes the element's colour: every other model is the same in any colour. */
export const COLOURED_SLUGS = new Set(FAMILIES.flatMap((family) => family.COLOURED))

/** Every model there are pictures of, by the name they are filed under: each slug's, then its variants' (#1528). */
export const MODELS = Object.keys(BUILDERS).flatMap((slug) =>
  [null, ...variantsOf(ICON_VARIANTS[slug] ?? [])].map((variant) => ({
    name: modelName(slug, variant),
    slug,
    variant
  }))
)

/**
 * The baked model of a slug. `options` reach its builder: `colour` tints the lights and the musician,
 * `width` and `depth` size a resizable model (a riser, a rug, a backdrop's width), `variant` names
 * the version of an entry that comes in several (#1528), `props` holds the element's properties set
 * away from their defaults (#1537), and each builder has its own default.
 * Its footprint is centred on the origin, so a picture centred on an element shows the model where
 * the 3D view stands it.
 */
export function buildModel(slug, options = {}) {
  const root = new THREE.Group()
  BUILDERS[slug](root, options)
  poolsUnderBeams(root)
  centreFootprint(root)
  return bake(root)
}

/**
 * Disposes every material and texture the models share, and forgets them, as the 3D view closes.
 * Three.js hangs a listener holding its renderer on each material and texture it draws, so a cache
 * kept past the view would keep that renderer, its WebGL context and its canvases alive.
 */
export function releaseModelCaches() {
  releaseTintedMaterials()
  releaseLazyRecords()
}
