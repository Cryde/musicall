// « Son »: the microphones, the DI, the monitors and the desk.
import * as THREE from 'three'
import {
  add,
  boxG,
  casters,
  cylG,
  facingUpstage,
  mic,
  rboxG,
  tripod,
  tube,
  UP
} from '../../geometry.js'
import { MAT } from '../../materials.js'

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

function buildIoRack(root) {
  casters(root, 0.22, 0.2)
  const w = 0.56
  const h = 0.66
  const d = 0.52
  const y = 0.05
  add(root, rboxG(w, h, d, 0.02), MAT.tolex, 0, y + h / 2, 0)
  add(root, new THREE.PlaneGeometry(w - 0.06, h - 0.07), MAT.rack, 0, y + h / 2, d / 2 + 0.002)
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
  in_ear_pack: buildInEarPack,
  mixing_desk: buildMixingDesk,
  io_rack: buildIoRack
}
