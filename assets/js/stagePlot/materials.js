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
  ledBlue: () => new THREE.MeshBasicMaterial({ color: '#4cc2ff' }),
  strobeLens: () => new THREE.MeshBasicMaterial({ color: '#f8fafc' })
})

export const WARM_LIGHT = '#ffd59a'
const tintedMaterials = new Map()

function tinted(kind, hex, create) {
  const key = `${kind}|${hex}`
  if (!tintedMaterials.has(key)) tintedMaterials.set(key, create(hex))
  return tintedMaterials.get(key)
}

export const lensMaterial = (hex) =>
  tinted('lens', hex ?? WARM_LIGHT, (colour) => new THREE.MeshBasicMaterial({ color: colour }))

export const beamMaterial = (hex) =>
  tinted(
    'beam',
    hex ?? WARM_LIGHT,
    (colour) =>
      new THREE.MeshBasicMaterial({
        color: colour,
        alphaMap: TEXTURES.beamFade,
        transparent: true,
        opacity: 0.32,
        depthWrite: false,
        side: THREE.DoubleSide
      })
  )

/** Disposes the tinted materials and forgets them. */
export function releaseTintedMaterials() {
  for (const material of tintedMaterials.values()) material.dispose()
  tintedMaterials.clear()
}

export const personMaterial = (hex) =>
  tinted('person', hex ?? '#a7b0bb', (colour) =>
    std(new THREE.Color(colour).lerp(new THREE.Color('#ffffff'), 0.18), 0.7)
  )
