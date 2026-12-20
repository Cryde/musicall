// « Son »: the microphones, the DI, the monitors, the PA and the desk.
import * as THREE from 'three'
import {
  add,
  boxG,
  carryingTop,
  casters,
  cylG,
  facingUpstage,
  feet,
  mic,
  planOutlined,
  rboxG,
  tripod,
  tube,
  UP
} from '../../geometry.js'
import { lazyRecord } from '../../lazyRecord.js'
import { MAT, std } from '../../materials.js'
import { rackFace, speakerGrille } from '../../textures.js'
import { choicesIn } from '../../variants.js'
import { VARIANTS } from './catalogue.js'

/**
 * A rack case in metres (#1539): 44.45 mm a unit, and the lids and rails around them, as on the 12U
 * drawn before. Its face is painted over all but `faceMargin` of its height.
 */
const RACK = { w: 0.56, d: 0.52, unit: 0.04445, case: 0.1266, faceMargin: 0.07 }

/** A rack's height in units, as the options of its « Taille » name it: `12u`. */
const unitsOf = (size) => Number.parseInt(size, 10)

/** How tall the 12U's face is painted, in pixels: a smaller face is as dense. */
const FACE_PIXELS_12U = 560

/** From 8U up a rack rolls on casters; a smaller one sits on a table or a stand, on its corners. */
const CASTERS_FROM = 8

/** A rack's case: its height `h` and the height `y` it stands at, on its casters or on its corners. */
export function rackCase(units) {
  const onCasters = units >= CASTERS_FROM

  return { h: RACK.case + units * RACK.unit, y: onCasters ? 0.05 : 0.005, onCasters }
}

/** How tall a rack's face is painted, in metres. */
const faceHeight = (units) => rackCase(units).h - RACK.faceMargin

/** The units of a rack of each height, from the top: two rows of XLR first, as on a stagebox. */
const RACK_LAYOUTS = {
  2: ['xlr'],
  4: ['xlr', 'screen', 'display'],
  6: ['xlr', 'screen', 'xlr', 'display'],
  8: ['xlr', 'screen', 'xlr', 'display', 'display', 'blank'],
  12: ['xlr', 'screen', 'xlr', 'display', 'display', 'vents', 'blank', 'power']
}

// Each baffle's grille, in metres: the speakers painted behind it where they sit.
const PA_GRILLE = { w: 0.4, h: 0.66 }
const SUB_GRILLE = { w: 0.52, h: 0.6 }

const M = lazyRecord({
  paGrille: () =>
    std('#ffffff', 0.5, 0.25, {
      map: speakerGrille(PA_GRILLE.w, PA_GRILLE.h, {
        metal: '#17181b',
        cones: [{ x: 0, y: -0.1, r: 0.18 }],
        horns: [{ x: 0, y: 0.21, w: 0.22, h: 0.1 }]
      })
    }),
  subGrille: () =>
    std('#ffffff', 0.5, 0.25, {
      map: speakerGrille(SUB_GRILLE.w, SUB_GRILLE.h, {
        metal: '#17181b',
        cones: [{ x: 0, y: 0, r: 0.23 }]
      })
    }),
  // A face per height, as dense as the 12U's, so its units are not stretched.
  ...Object.fromEntries(
    Object.entries(RACK_LAYOUTS).map(([units, layout]) => [
      `rack${units}`,
      () => {
        const pixels = Math.round((FACE_PIXELS_12U * faceHeight(Number(units))) / faceHeight(12))

        return std('#ffffff', 0.6, 0.2, { map: rackFace(layout, pixels) })
      }
    ])
  )
})

function buildVocalMic(root) {
  const inner = facingUpstage(root)
  tripod(inner, 0, 0, 0.2, 0.3, MAT.plastic, 0.01)
  tube(inner, [0, 0.2, 0], [0, 1.02, 0], 0.012, MAT.plastic)
  add(inner, cylG(0.02, 0.02, 0.05, 12), MAT.plastic, 0, 1.03, 0)
  tube(inner, [0, 0.97, -0.16], [0, 1.38, 0.38], 0.008, MAT.plastic)
  tube(inner, [0, 0.94, -0.21], [0, 0.98, -0.15], 0.024, MAT.steel, 12)
  mic(inner, [0, 1.38, 0.38], new THREE.Vector3(0, -0.35, 1))
}

function buildInstrumentMic(root) {
  const inner = facingUpstage(root)
  tripod(inner, 0, 0, 0.12, 0.22, MAT.plastic, 0.009)
  tube(inner, [0, 0.12, 0], [0, 0.42, 0], 0.011, MAT.plastic)
  tube(inner, [0, 0.4, -0.08], [0, 0.46, 0.16], 0.007, MAT.plastic)
  const body = new THREE.Group()
  add(body, cylG(0.016, 0.016, 0.12, 14), MAT.plastic, 0, 0.06, 0)
  add(body, cylG(0.017, 0.016, 0.045, 14), MAT.steel, 0, 0.142, 0)
  body.position.set(0, 0.46, 0.16)
  body.quaternion.setFromUnitVectors(UP, new THREE.Vector3(0, -0.2, 1).normalize())
  inner.add(body)
}

function buildDiBox(root) {
  add(root, rboxG(0.1, 0.055, 0.135, 0.008), MAT.diBlue, 0, 0.0275, 0)
  add(root, boxG(0.07, 0.003, 0.05), MAT.paper, 0, 0.056, 0)
  for (const x of [-0.025, 0.025])
    add(root, cylG(0.008, 0.008, 0.012, 12), MAT.chrome, x, 0.028, 0.072, Math.PI / 2)
  add(root, cylG(0.011, 0.011, 0.012, 12), MAT.plastic, 0, 0.028, -0.072, Math.PI / 2)
}

function buildWedge(root) {
  const inner = facingUpstage(root)
  // Side profile: shape x is depth (the performer on the +x side here), shape y is height.
  const shape = new THREE.Shape()
  shape.moveTo(0.26, 0)
  shape.lineTo(-0.24, 0)
  shape.lineTo(-0.24, 0.4)
  shape.lineTo(-0.12, 0.4)
  shape.lineTo(0.26, 0.1)
  shape.closePath()
  const body = new THREE.ExtrudeGeometry(shape, {
    depth: 0.56,
    bevelEnabled: true,
    bevelThickness: 0.012,
    bevelSize: 0.012,
    bevelSegments: 2
  })
  body.translate(0, 0, -0.28)
  add(inner, body, MAT.tolex, 0, 0.012, 0, 0, -Math.PI / 2, 0)

  const normal = new THREE.Vector3(0, 0.38, 0.3).normalize()
  const grille = add(inner, new THREE.PlaneGeometry(0.5, 0.4), MAT.grilleMetal, 0, 0.262, 0.07)
  grille.position.addScaledVector(normal, 0.016)
  grille.quaternion.setFromUnitVectors(new THREE.Vector3(0, 0, 1), normal)
}

/** « Enceinte sur pied »: a two-way 15 in speaker on a tripod stand, facing the audience. */
function buildPaSpeaker(root) {
  const hub = 0.62
  const collar = 0.3
  const spread = 0.55
  const phase = Math.PI / 6
  tripod(root, 0, 0, hub, spread, MAT.plastic, 0.014, phase)
  // Each leg's brace, from a lower collar to a point `along` the leg.
  const along = 0.45
  const reach = spread * along
  for (let i = 0; i < 3; i++) {
    const angle = phase + (i * Math.PI * 2) / 3
    tube(
      root,
      [0, collar, 0],
      [Math.cos(angle) * reach, hub - (hub - 0.008) * along, Math.sin(angle) * reach],
      0.008,
      MAT.plastic
    )
  }
  for (const y of [collar, hub]) add(root, cylG(0.032, 0.032, 0.06, 14), MAT.plastic, 0, y, 0)
  tube(root, [0, collar, 0], [0, 0.95, 0], 0.019, MAT.plastic, 12)
  add(root, cylG(0.026, 0.026, 0.04, 12), MAT.plastic, 0, 0.95, 0)
  tube(root, [0, 0.95, 0], [0, 1.45, 0], 0.017, MAT.steel, 12)

  const box = { w: 0.45, h: 0.72, d: 0.4, y: 1.45 }
  add(root, cylG(0.034, 0.034, 0.05, 14), MAT.plastic, 0, box.y + 0.02, 0)
  planOutlined(add(root, rboxG(box.w, box.h, box.d, 0.03), MAT.tolex, 0, box.y + box.h / 2, 0))
  add(
    root,
    new THREE.PlaneGeometry(PA_GRILLE.w, PA_GRILLE.h),
    M.paGrille,
    0,
    box.y + box.h / 2,
    box.d / 2 + 0.002
  )
  planOutlined(
    add(root, rboxG(0.18, 0.025, 0.05, 0.01), MAT.plastic, 0, box.y + box.h + 0.012, -0.04)
  )
}

/** « Caisson de basse »: an 18 in subwoofer on its feet, facing the audience, the pole socket on top. */
function buildSubwoofer(root) {
  const w = 0.56
  const h = 0.66
  const d = 0.7
  const y0 = 0.02
  feet(root, w / 2 - 0.06, d / 2 - 0.06, MAT.rubber, y0)
  planOutlined(add(root, rboxG(w, h, d, 0.02), MAT.tolex, 0, y0 + h / 2, 0))
  add(
    root,
    new THREE.PlaneGeometry(SUB_GRILLE.w, SUB_GRILLE.h),
    M.subGrille,
    0,
    y0 + h / 2,
    d / 2 + 0.002
  )
  add(root, cylG(0.03, 0.03, 0.006, 14), MAT.plastic, 0, y0 + h + 0.003, 0)
  for (const side of [-1, 1])
    add(
      root,
      rboxG(0.012, 0.05, 0.18, 0.006),
      MAT.plastic,
      side * (w / 2 + 0.004),
      y0 + h * 0.75,
      0
    )
}

function buildInEarPack(root) {
  add(root, rboxG(0.066, 0.096, 0.026, 0.007), MAT.plastic, 0, 0.048, 0)
  add(root, boxG(0.04, 0.016, 0.002), MAT.ledBlue, 0, 0.07, 0.0135)
  tube(root, [0.022, 0.096, 0], [0.022, 0.175, 0], 0.003, MAT.rubber)
  add(root, new THREE.TorusGeometry(0.05, 0.003, 6, 24), MAT.rubber, 0, 0.004, 0.07, Math.PI / 2)
}

function buildMixingDesk(root) {
  const inner = facingUpstage(root)
  add(inner, boxG(1.22, 0.035, 0.72), MAT.plastic, 0, 0.735, 0)
  for (const [x, z] of [
    [-0.57, -0.32],
    [0.57, -0.32],
    [-0.57, 0.32],
    [0.57, 0.32]
  ]) {
    add(inner, boxG(0.035, 0.72, 0.035), MAT.steel, x, 0.36, z)
  }
  // Low at the operator, high at the back.
  const shape = new THREE.Shape()
  shape.moveTo(0.29, 0)
  shape.lineTo(-0.29, 0)
  shape.lineTo(-0.29, 0.17)
  shape.lineTo(0.29, 0.055)
  shape.closePath()
  const body = new THREE.ExtrudeGeometry(shape, { depth: 1.04, bevelEnabled: false })
  body.translate(0, 0, -0.52)
  const top = 0.7525
  add(inner, body, MAT.plastic, 0, top, 0, 0, -Math.PI / 2, 0)
  const slope = Math.atan2(0.17 - 0.055, 0.58)
  add(
    inner,
    new THREE.PlaneGeometry(1.0, 0.59),
    MAT.desk,
    0,
    top + (0.17 + 0.055) / 2 + 0.002,
    0,
    -(Math.PI / 2 - slope),
    0,
    0
  )
  add(inner, rboxG(0.42, 0.26, 0.03, 0.01), MAT.plastic, 0, top + 0.29, -0.27)
  add(inner, new THREE.PlaneGeometry(0.38, 0.22), MAT.deskScreen, 0, top + 0.29, -0.254)
}

/** « Rack I/O » in each of its heights (#1539): a stagebox case, on casters from 8U up. */
function buildIoRack(root, { variant = null }) {
  const units = unitsOf(choicesIn(VARIANTS.io_rack, variant).rack_size)
  const { h, y, onCasters } = rackCase(units)
  if (onCasters) casters(root, 0.22, 0.2)
  const { w, d } = RACK
  carryingTop(add(root, rboxG(w, h, d, 0.02), MAT.tolex, 0, y + h / 2, 0))
  add(
    root,
    new THREE.PlaneGeometry(w - 0.06, faceHeight(units)),
    M[`rack${units}`],
    0,
    y + h / 2,
    d / 2 + 0.002
  )
  for (const sx of [-1, 1]) {
    for (const sy of [0, 1]) {
      for (const sz of [-1, 1]) {
        add(
          root,
          boxG(0.05, 0.05, 0.05),
          MAT.chrome,
          sx * (w / 2 - 0.02),
          y + 0.02 + sy * (h - 0.04),
          sz * (d / 2 - 0.02)
        )
      }
    }
  }
}

/** None of this family's models takes the element's colour. */
export const COLOURED = []

export const BUILDERS = {
  vocal_mic: buildVocalMic,
  instrument_mic: buildInstrumentMic,
  di_box: buildDiBox,
  wedge_monitor: buildWedge,
  pa_speaker: buildPaSpeaker,
  subwoofer: buildSubwoofer,
  in_ear_pack: buildInEarPack,
  mixing_desk: buildMixingDesk,
  io_rack: buildIoRack
}
