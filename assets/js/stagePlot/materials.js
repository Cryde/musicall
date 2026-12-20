// Materials, shared by every model, so a whole plot stays a handful of shaders. Each is made the
// first time a model asks for it, since a textured one draws its canvas then.
import * as THREE from 'three'
import { WARM_LIGHT } from './beamColours.js'
import { finishColour, STAGE_PLOT_FINISHES } from './finishes.js'
import { lazyRecord } from './lazyRecord.js'
import { TEXTURES } from './textures.js'

export const std = (color, roughness = 0.6, metalness = 0, extra = {}) =>
  new THREE.MeshStandardMaterial({ color, roughness, metalness, ...extra })

export const MAT = lazyRecord({
  tolex: () => std('#1c1d20', 0.82),
  plastic: () => std('#2a2c31', 0.55),
  whitePlastic: () => std('#e4e6ea', 0.5),
  rubber: () => std('#121214', 0.95),
  chrome: () => std('#d9dce1', 0.22, 1),
  steel: () => std('#9aa0a8', 0.42, 0.85),
  brass: () => std('#c9a13b', 0.3, 0.9, { side: THREE.DoubleSide }),
  head: () => std('#f1eee6', 0.5),
  shell: () => std('#6b1f2e', 0.32, 0.25),
  carpet: () => std('#2b2c31', 1),
  riserTop: () => std('#25262a', 0.95),
  gold: () => std('#b8954a', 0.35, 0.8),
  silver: () => std('#c3c7cd', 0.35, 0.7),
  keyboardBody: () => std('#a3202a', 0.45, 0.1),
  panel: () => std('#1b1c20', 0.5),
  diBlue: () => std('#2f5d8a', 0.4, 0.6),
  paper: () => std('#f8f7f2', 0.9),
  sunburst: () => std('#ffffff', 0.25, 0, { map: TEXTURES.sunburst }),
  blackLacquer: () => std('#0e0f12', 0.2),
  maple: () => std('#d9b67e', 0.45),
  fretboard: () => std('#ffffff', 0.6, 0, { map: TEXTURES.fretboard }),
  spruce: () => std('#ffffff', 0.38, 0, { map: TEXTURES.spruce }),
  mahogany: () => std('#5b2915', 0.36),
  varnish: () => std('#ffffff', 0.3, 0, { map: TEXTURES.violinTop }),
  velvet: () => std('#27466d', 1),
  staves: () => std('#ffffff', 0.32, 0, { map: TEXTURES.staves }),
  rawhide: () => std('#ffffff', 0.7, 0, { map: TEXTURES.rawhide }),
  tapa: () => std('#ffffff', 0.5, 0, { map: TEXTURES.tapa }),
  record: () => std('#ffffff', 0.3, 0, { map: TEXTURES.record }),
  djMixer: () => std('#ffffff', 0.55, 0, { map: TEXTURES.djMixer }),
  grilleCloth: () => std('#ffffff', 0.95, 0, { map: TEXTURES.grilleCloth }),
  grilleMetal: () => std('#ffffff', 0.55, 0.5, { map: TEXTURES.grilleMetal }),
  keys: () => std('#ffffff', 0.4, 0, { map: TEXTURES.keys }),
  desk: () => std('#ffffff', 0.6, 0, { map: TEXTURES.desk }),
  deskScreen: () => new THREE.MeshBasicMaterial({ map: TEXTURES.deskScreen }),
  laptopScreen: () => new THREE.MeshBasicMaterial({ map: TEXTURES.laptopScreen }),
  ledRed: () => new THREE.MeshBasicMaterial({ color: '#ff453a' }),
  ledBlue: () => new THREE.MeshBasicMaterial({ color: '#4cc2ff' }),
  screenGlass: () => std('#1d2327', 0.18, 0.2),
  whitewash: () => std('#e4dccf', 0.8),
  fringe: () => std('#d2a443', 0.9),
  cream: () => std('#e8dcbc', 0.95),
  rugNavy: () => std('#1f2b45', 0.95),
  // One colour for every puff, so the order they are drawn in changes nothing.
  smoke: () =>
    new THREE.MeshBasicMaterial({
      color: '#dfe3e8',
      alphaMap: TEXTURES.puff,
      transparent: true,
      opacity: 0.32,
      depthWrite: false,
      side: THREE.DoubleSide
    })
})

const tintedMaterials = new Map()

function tinted(kind, hex, create) {
  const key = `${kind}|${hex}`
  if (!tintedMaterials.has(key)) tintedMaterials.set(key, create(hex))
  return tintedMaterials.get(key)
}

/** For a lit face drawn over the part it shares its geometry with: always in front, never flickering. */
const DRAWN_OVER = { polygonOffset: true, polygonOffsetFactor: -1, polygonOffsetUnits: -4 }

/** A lens lit: drawn over its unlit glass, which shares its geometry, so it wins the depth test. */
export const lensMaterial = (hex) =>
  tinted(
    'lens',
    hex ?? WARM_LIGHT,
    (colour) => new THREE.MeshBasicMaterial({ color: colour, ...DRAWN_OVER })
  )

/** A lens switched off: frosted glass with a hint of its colour, the way the catalogue shows it. */
export const unlitLensMaterial = (hex) =>
  tinted('unlitLens', hex ?? WARM_LIGHT, (colour) =>
    std(new THREE.Color('#c9ced6').lerp(new THREE.Color(colour), 0.3), 0.3, 0.1)
  )

/**
 * Light seen in the air or on the floor: its colour faded by `alphaMap`, both faces drawn. Added
 * light needs no back to front order, so it is drawn in one pass rather than one per face.
 */
const fadingLight = (kind, hex, { alphaMap, opacity, additive = false }) =>
  tinted(
    kind,
    hex ?? WARM_LIGHT,
    (colour) =>
      new THREE.MeshBasicMaterial({
        color: colour,
        alphaMap,
        transparent: true,
        opacity,
        depthWrite: false,
        blending: additive ? THREE.AdditiveBlending : THREE.NormalBlending,
        side: THREE.DoubleSide,
        forceSinglePass: additive
      })
  )

const BEAM_OPACITY = 0.32
/** In haze a beam is seen all along its way, so every beam reads stronger while a hazer is placed. */
const HAZY_BEAM_OPACITY = 0.55
let hazy = false
const beamOpacity = () => (hazy ? HAZY_BEAM_OPACITY : BEAM_OPACITY)

export const beamMaterial = (hex) =>
  fadingLight('beam', hex, { alphaMap: TEXTURES.beamFade, opacity: beamOpacity() })

/** Every beam drawn, and every beam built from now on, as haze shows it or as clear air does. */
export function setBeamsHazy(on) {
  hazy = on
  for (const [key, material] of tintedMaterials) {
    if (key.startsWith('beam|')) material.opacity = beamOpacity()
  }
}

/** A laser's line: thin, so it is drawn bright, adding to what is behind it. */
export const laserMaterial = (hex) =>
  fadingLight('laser', hex, { alphaMap: TEXTURES.beamFade, opacity: 0.9, additive: true })

/** Where a beam lands on the floor: light adds to what is under it. Cast along a beam, a pool may be laid face down. */
export const poolMaterial = (hex) =>
  fadingLight('pool', hex, { alphaMap: TEXTURES.poolFade, opacity: 0.55, additive: true })

/** Disposes the tinted materials and forgets them, the haze with them. */
export function releaseTintedMaterials() {
  for (const material of tintedMaterials.values()) material.dispose()
  tintedMaterials.clear()
  hazy = false
}

/** Upholstery in the element's colour, a worn rust velvet without one. */
export const fabricMaterial = (hex) =>
  tinted('fabric', hex ?? '#8a4b32', (colour) => std(colour, 0.92))

/** Leather in the element's colour, a worn brown without one. */
export const leatherMaterial = (hex) =>
  tinted('leather', hex ?? '#3b2215', (colour) => std(colour, 0.5, 0.05))

/** A printed banner or a backdrop in the element's colour, a charcoal one without. Seen from both sides. */
export const bannerMaterial = (hex) =>
  tinted('banner', hex ?? '#2f333b', (colour) => std(colour, 0.85, 0, { side: THREE.DoubleSide }))

/** A rug's field in the element's colour, a faded red without one. */
export const rugMaterial = (hex) => tinted('rug', hex ?? '#7d2a2a', (colour) => std(colour, 1))

/** A lampshade's fabric in the element's colour, an old rose without one. Seen from inside too. */
export const shadeMaterial = (hex) =>
  tinted('shade', hex ?? '#d79a83', (colour) => std(colour, 0.9, 0, { side: THREE.DoubleSide }))

/**
 * A shade with the bulb on behind it: its fabric warmed and glowing, drawn over the shade it shares
 * its geometry with.
 */
export const shadeGlowMaterial = (hex) =>
  tinted(
    'shadeGlow',
    hex ?? '#d79a83',
    (colour) =>
      new THREE.MeshBasicMaterial({
        color: new THREE.Color(colour).lerp(new THREE.Color(WARM_LIGHT), 0.55),
        side: THREE.DoubleSide,
        ...DRAWN_OVER
      })
  )

export const personMaterial = (hex) =>
  tinted('person', hex ?? '#a7b0bb', (colour) =>
    std(new THREE.Color(colour).lerp(new THREE.Color('#ffffff'), 0.18), 0.7)
  )

// Kept with the shared materials, not tinted(): a drum kit's own black and wood are two of them.
const FINISHES = lazyRecord(
  Object.fromEntries(
    Object.entries(STAGE_PLOT_FINISHES).map(([value, { colour, roughness, metalness, grain }]) => [
      value,
      () => std(colour, roughness, metalness, grain ? { map: TEXTURES.woodShell } : {})
    ])
  )
)

/** Gear in its « Finition » (#1537), or null for none or one this build does not know. */
export function finishMaterial(value) {
  return Object.hasOwn(FINISHES, value) ? FINISHES[value] : null
}

/**
 * Tolex in its « Finition » (#1540), an amp's covering or an electric piano's case: matte whatever
 * its colour. Null for none or one this build does not know.
 */
export function coveringMaterial(value) {
  const colour = finishColour(value)

  return colour === null ? null : tinted('covering', colour, (hex) => std(hex, 0.8))
}
