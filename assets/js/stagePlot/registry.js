// The models of the stage plot, one builder per slug of TechRiderStagePlotIcon, gathered from each
// family's models.js. Real sizes in metres, the front toward the audience (+z). The manifest the
// artwork script writes is pinned to this registry by registry.test.js, and to the enum by
// TechRiderStagePlotIconArtworkTest.
import * as THREE from 'three'
import { bake } from './bake.js'
import { BUILDERS as AMPS } from './families/amps/models.js'
import { BUILDERS as AUDIO } from './families/audio/models.js'
import { BUILDERS as DRUMS } from './families/drums/models.js'
import { BUILDERS as GUITARS } from './families/guitars/models.js'
import { BUILDERS as KEYS } from './families/keys/models.js'
import { BUILDERS as LIGHTING } from './families/lighting/models.js'
import { BUILDERS as MACHINES } from './families/machines/models.js'
import { BUILDERS as OTHER } from './families/other/models.js'
import { BUILDERS as PERCUSSION } from './families/percussion/models.js'
import { BUILDERS as STRINGS } from './families/strings/models.js'
import { BUILDERS as WINDS } from './families/winds/models.js'
import { centreFootprint } from './geometry.js'

export const BUILDERS = {
  ...DRUMS,
  ...PERCUSSION,
  ...GUITARS,
  ...STRINGS,
  ...KEYS,
  ...WINDS,
  ...AMPS,
  ...MACHINES,
  ...AUDIO,
  ...LIGHTING,
  ...OTHER
}

/**
 * The baked model of a slug. `options` reach its builder: `colour` tints the lights and the musician,
 * `side` is a riser's size, and each builder has its own default.
 * Its footprint is centred on the origin, so a picture centred on an element shows the model where
 * the 3D view stands it.
 */
export function buildModel(slug, options = {}) {
  const root = new THREE.Group()
  BUILDERS[slug](root, options)
  centreFootprint(root)
  return bake(root)
}
