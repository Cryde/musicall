// Materials, shared by every model, so a whole plot stays a handful of shaders. Each is made the
// first time a model asks for it, since a textured one draws its canvas then.
import * as THREE from 'three'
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
  rack: () => std('#ffffff', 0.6, 0.2, { map: TEXTURES.rack }),
  deskScreen: () => new THREE.MeshBasicMaterial({ map: TEXTURES.deskScreen }),
  laptopScreen: () => new THREE.MeshBasicMaterial({ map: TEXTURES.laptopScreen }),
  ledRed: () => new THREE.MeshBasicMaterial({ color: '#ff453a' }),
  ledBlue: () => new THREE.MeshBasicMaterial({ color: '#4cc2ff' })
})

export const WARM_LIGHT = '#ffd59a'
const tintedMaterials = new Map()

function tinted(kind, hex, create) {
  const key = `${kind}|${hex}`
  if (!tintedMaterials.has(key)) tintedMaterials.set(key, create(hex))
  return tintedMaterials.get(key)
}

/** A lens lit: drawn over its unlit glass, which shares its geometry, so it wins the depth test. */
export const lensMaterial = (hex) =>
  tinted(
    'lens',
    hex ?? WARM_LIGHT,
    (colour) =>
      new THREE.MeshBasicMaterial({
        color: colour,
        polygonOffset: true,
        polygonOffsetFactor: -1,
        polygonOffsetUnits: -4
      })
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

export const beamMaterial = (hex) =>
  fadingLight('beam', hex, { alphaMap: TEXTURES.beamFade, opacity: 0.32 })

/** A laser's line: thin, so it is drawn bright, adding to what is behind it. */
export const laserMaterial = (hex) =>
  fadingLight('laser', hex, { alphaMap: TEXTURES.beamFade, opacity: 0.9, additive: true })

/** Where a beam lands on the floor: light adds to what is under it. Cast along a beam, a pool may be laid face down. */
export const poolMaterial = (hex) =>
  fadingLight('pool', hex, { alphaMap: TEXTURES.poolFade, opacity: 0.55, additive: true })

/** Disposes the tinted materials and forgets them. */
export function releaseTintedMaterials() {
  for (const material of tintedMaterials.values()) material.dispose()
  tintedMaterials.clear()
}

/** Upholstery in the element's colour, a worn rust velvet without one. */
export const fabricMaterial = (hex) =>
  tinted('fabric', hex ?? '#8a4b32', (colour) => std(colour, 0.92))

/** Leather in the element's colour, a worn brown without one. */
export const leatherMaterial = (hex) =>
  tinted('leather', hex ?? '#3b2215', (colour) => std(colour, 0.5, 0.05))

export const personMaterial = (hex) =>
  tinted('person', hex ?? '#a7b0bb', (colour) =>
    std(new THREE.Color(colour).lerp(new THREE.Color('#ffffff'), 0.18), 0.7)
  )
