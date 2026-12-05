// The models of the stage plot, one builder per slug of TechRiderStagePlotIcon. Real sizes in metres,
// the front toward the audience (+z). The manifest the artwork script writes is pinned to this
// registry by registry.test.js, and to the enum by TechRiderStagePlotIconArtworkTest.
import * as THREE from 'three'
import { bake } from './bake.js'
import { RISER_HEIGHT } from './constants.js'
import {
  add,
  beam,
  boxG,
  casters,
  centreFootprint,
  cylG,
  cymbalGeometry,
  drum,
  facingUpstage,
  mic,
  rboxG,
  throne,
  tripod,
  tube,
  UP
} from './geometry.js'
import { beamMaterial, lensMaterial, MAT, personMaterial } from './materials.js'

function buildDrumKit(root) {
  // A right-handed kit, the drummer upstage facing +z: hi-hat and snare on their left (+x), floor tom and ride on their right.
  add(root, boxG(2.0, 0.01, 1.8), MAT.carpet, 0, 0.005, -0.05)

  drum(root, { r: 0.28, depth: 0.42, x: 0, y: 0.3, z: 0.18, rx: Math.PI / 2 })
  tube(root, [0.2, 0.14, 0.3], [0.33, 0.01, 0.4], 0.008, MAT.chrome)
  tube(root, [-0.2, 0.14, 0.3], [-0.33, 0.01, 0.4], 0.008, MAT.chrome)
  add(root, boxG(0.1, 0.035, 0.27), MAT.steel, 0, 0.02, -0.15)

  drum(root, { r: 0.178, depth: 0.14, x: 0.3, y: 0.63, z: -0.16, rx: -0.08 })
  tripod(root, 0.3, -0.16, 0.36, 0.24, MAT.chrome, 0.008)
  tube(root, [0.3, 0.36, -0.16], [0.3, 0.56, -0.16], 0.01, MAT.chrome)

  tripod(root, 0.64, -0.08, 0.3, 0.26, MAT.chrome, 0.009)
  tube(root, [0.64, 0.01, -0.08], [0.64, 0.95, -0.08], 0.011, MAT.chrome)
  add(root, cymbalGeometry(0.178), MAT.brass, 0.64, 0.86, -0.08, Math.PI)
  add(root, cymbalGeometry(0.178), MAT.brass, 0.64, 0.875, -0.08)

  tube(root, [0, 0.58, 0.18], [0, 0.76, 0.12], 0.013, MAT.chrome)
  drum(root, { r: 0.152, depth: 0.2, x: 0.15, y: 0.86, z: 0.1, rx: -0.42, rz: 0.12 })
  drum(root, { r: 0.165, depth: 0.22, x: -0.19, y: 0.87, z: 0.1, rx: -0.42, rz: -0.12 })

  drum(root, { r: 0.203, depth: 0.38, x: -0.5, y: 0.47, z: -0.16 })
  for (const angle of [0.5, 2.6, 4.7]) {
    tube(
      root,
      [-0.5 - Math.cos(angle) * 0.215, 0.56, -0.16 + Math.sin(angle) * 0.215],
      [-0.5 - Math.cos(angle) * 0.27, 0.008, -0.16 + Math.sin(angle) * 0.27],
      0.008,
      MAT.chrome
    )
  }

  tripod(root, 0.62, 0.3, 0.34, 0.28, MAT.chrome, 0.009)
  tube(root, [0.62, 0.01, 0.3], [0.62, 1.02, 0.3], 0.011, MAT.chrome)
  tube(root, [0.62, 1.02, 0.3], [0.44, 1.28, 0.16], 0.009, MAT.chrome)
  add(root, cymbalGeometry(0.229), MAT.brass, 0.44, 1.3, 0.16, -0.28, 0, 0.18)

  tripod(root, -0.72, 0.22, 0.34, 0.28, MAT.chrome, 0.009)
  tube(root, [-0.72, 0.01, 0.22], [-0.72, 0.94, 0.22], 0.011, MAT.chrome)
  tube(root, [-0.72, 0.94, 0.22], [-0.6, 1.12, 0.1], 0.009, MAT.chrome)
  add(root, cymbalGeometry(0.254), MAT.brass, -0.6, 1.14, 0.1, -0.22, 0, -0.16)

  throne(root, 0, -0.6)
}

function buildGuitarAmp(root) {
  casters(root, 0.33, 0.14)
  const cab = { w: 0.76, h: 0.76, d: 0.36, y: 0.05 }
  add(root, rboxG(cab.w, cab.h, cab.d, 0.018), MAT.tolex, 0, cab.y + cab.h / 2, 0)
  add(
    root,
    new THREE.PlaneGeometry(cab.w - 0.07, cab.h - 0.07),
    MAT.grilleCloth,
    0,
    cab.y + cab.h / 2,
    cab.d / 2 + 0.002
  )
  add(root, boxG(0.16, 0.035, 0.008), MAT.gold, -0.2, cab.y + cab.h - 0.09, cab.d / 2 + 0.006)

  const headY = cab.y + cab.h
  const head = { w: 0.74, h: 0.26, d: 0.25, z: -0.04 }
  const front = head.z + head.d / 2
  add(root, rboxG(head.w, head.h, head.d, 0.014), MAT.tolex, 0, headY + head.h / 2, head.z)
  add(
    root,
    new THREE.PlaneGeometry(head.w - 0.06, 0.09),
    MAT.grilleCloth,
    0,
    headY + head.h - 0.065,
    front + 0.002
  )
  add(root, boxG(head.w - 0.06, 0.085, 0.006), MAT.gold, 0, headY + 0.07, front + 0.003)
  for (let i = 0; i < 9; i++) {
    add(
      root,
      cylG(0.012, 0.013, 0.02, 12),
      MAT.plastic,
      -0.29 + i * 0.065,
      headY + 0.07,
      front + 0.014,
      Math.PI / 2
    )
  }
  add(root, new THREE.SphereGeometry(0.008, 10, 8), MAT.ledRed, 0.32, headY + 0.07, front + 0.008)
  add(root, rboxG(0.22, 0.025, 0.04, 0.01), MAT.plastic, 0, headY + head.h + 0.012, head.z)
}

function buildBassAmp(root) {
  casters(root, 0.24, 0.16)
  const cab = { w: 0.6, h: 1.18, d: 0.42, y: 0.05 }
  add(root, rboxG(cab.w, cab.h, cab.d, 0.018), MAT.tolex, 0, cab.y + cab.h / 2, 0)
  add(
    root,
    new THREE.PlaneGeometry(cab.w - 0.05, cab.h - 0.05),
    MAT.grilleMetal,
    0,
    cab.y + cab.h / 2,
    cab.d / 2 + 0.002
  )
  add(root, boxG(0.14, 0.03, 0.008), MAT.silver, 0, cab.y + 0.06, cab.d / 2 + 0.006)
  for (const side of [-1, 1])
    add(
      root,
      boxG(0.012, 0.03, 0.16),
      MAT.steel,
      side * (cab.w / 2 + 0.006),
      cab.y + cab.h * 0.7,
      0
    )

  const headY = cab.y + cab.h
  const head = { w: 0.56, h: 0.15, d: 0.33, z: -0.03 }
  const front = head.z + head.d / 2
  add(root, rboxG(head.w, head.h, head.d, 0.012), MAT.tolex, 0, headY + head.h / 2, head.z)
  add(
    root,
    boxG(head.w - 0.05, head.h - 0.05, 0.005),
    MAT.silver,
    0,
    headY + head.h / 2,
    front + 0.002
  )
  for (let i = 0; i < 8; i++) {
    add(
      root,
      cylG(0.01, 0.011, 0.018, 12),
      MAT.plastic,
      -0.2 + i * 0.05,
      headY + head.h / 2,
      front + 0.012,
      Math.PI / 2
    )
  }
  add(
    root,
    new THREE.SphereGeometry(0.007, 10, 8),
    MAT.ledBlue,
    0.24,
    headY + head.h / 2,
    front + 0.007
  )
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

function buildPowerSocket(root) {
  add(root, rboxG(0.34, 0.045, 0.07, 0.012), MAT.whitePlastic, 0, 0.0225, 0)
  for (let i = 0; i < 4; i++)
    add(root, cylG(0.018, 0.018, 0.004, 18), MAT.rubber, -0.115 + i * 0.065, 0.046, 0)
  add(root, boxG(0.026, 0.012, 0.03), MAT.ledRed, 0.15, 0.048, 0)
  tube(root, [-0.17, 0.02, 0], [-0.36, 0.01, -0.12], 0.007, MAT.rubber)
}

function buildParCan(root, { colour }) {
  const inner = facingUpstage(root)
  add(inner, rboxG(0.3, 0.02, 0.2, 0.006), MAT.plastic, 0, 0.01, 0)
  for (const side of [-1, 1]) add(inner, boxG(0.012, 0.2, 0.05), MAT.plastic, side * 0.135, 0.11, 0)
  const can = new THREE.Group()
  can.position.set(0, 0.17, 0)
  can.rotation.x = THREE.MathUtils.degToRad(50)
  inner.add(can)
  add(can, cylG(0.105, 0.09, 0.3, 24), MAT.plastic)
  add(can, new THREE.TorusGeometry(0.105, 0.01, 8, 28), MAT.plastic, 0, 0.15, 0, Math.PI / 2)
  add(can, new THREE.CircleGeometry(0.098, 28), lensMaterial(colour), 0, 0.151, 0, -Math.PI / 2)
  beam(
    add(
      can,
      new THREE.ConeGeometry(0.9, 3.2, 32, 1, true),
      beamMaterial(colour),
      0,
      0.151 + 1.6,
      0,
      Math.PI
    )
  )
}

function buildLightBar(root, { colour }) {
  const inner = facingUpstage(root)
  for (const side of [-1, 1]) add(inner, boxG(0.05, 0.1, 0.12), MAT.plastic, side * 0.42, 0.05, 0)
  const bar = new THREE.Group()
  bar.position.set(0, 0.11, 0)
  bar.rotation.x = -0.5
  inner.add(bar)
  add(bar, rboxG(1.0, 0.085, 0.09, 0.01), MAT.plastic)
  for (let i = 0; i < 12; i++)
    add(bar, boxG(0.05, 0.05, 0.006), lensMaterial(colour), -0.4125 + i * 0.075, 0, 0.046)
}

function buildStrobe(root) {
  const inner = facingUpstage(root)
  add(inner, rboxG(0.32, 0.02, 0.2, 0.006), MAT.plastic, 0, 0.01, 0)
  for (const side of [-1, 1]) add(inner, boxG(0.012, 0.16, 0.05), MAT.plastic, side * 0.19, 0.09, 0)
  const body = new THREE.Group()
  body.position.set(0, 0.15, 0)
  body.rotation.x = -0.45
  inner.add(body)
  add(body, rboxG(0.36, 0.17, 0.13, 0.012), MAT.plastic)
  add(body, new THREE.PlaneGeometry(0.31, 0.12), MAT.strobeLens, 0, 0, 0.066)
}

// A metre by default, so a picture shows a riser rather than a dance floor.
function buildRiser(root, { side = 1 }) {
  const h = RISER_HEIGHT
  add(root, boxG(side, 0.025, side), MAT.riserTop, 0, h - 0.0125, 0)
  add(root, boxG(side, 0.06, side), MAT.steel, 0, h - 0.055, 0)
  const inset = 0.08
  const edge = side / 2 - inset
  const legs = side > 1.2 ? [-1, 0, 1] : [-1, 1]
  for (const lx of legs) {
    for (const lz of legs)
      add(root, cylG(0.024, 0.024, h - 0.085, 10), MAT.steel, lx * edge, (h - 0.085) / 2, lz * edge)
  }
  for (const s of [-edge, edge]) {
    tube(root, [-edge, 0.12, s], [edge, 0.12, s], 0.012, MAT.steel)
    tube(root, [s, 0.12, -edge], [s, 0.12, edge], 0.012, MAT.steel)
  }
}

function buildMusicStand(root) {
  const inner = facingUpstage(root)
  tripod(inner, 0, 0, 0.26, 0.25, MAT.plastic, 0.008)
  tube(inner, [0, 0.26, 0], [0, 1.05, 0], 0.01, MAT.plastic)
  const desk = new THREE.Group()
  desk.position.set(0, 1.18, 0)
  desk.rotation.x = -0.38
  inner.add(desk)
  add(desk, rboxG(0.48, 0.33, 0.008, 0.004), MAT.plastic)
  add(desk, boxG(0.48, 0.012, 0.045), MAT.plastic, 0, -0.165, 0.022)
  add(desk, new THREE.PlaneGeometry(0.2, 0.28), MAT.paper, -0.105, 0.01, 0.006)
  add(desk, new THREE.PlaneGeometry(0.2, 0.28), MAT.paper, 0.105, 0.01, 0.006)
}

function buildLaptop(root) {
  const inner = facingUpstage(root)
  tripod(inner, 0, 0, 0.3, 0.3, MAT.plastic, 0.009)
  tube(inner, [0, 0.3, 0], [0, 0.92, 0], 0.012, MAT.plastic)
  add(inner, boxG(0.38, 0.016, 0.3), MAT.plastic, 0, 0.93, 0)
  add(inner, rboxG(0.32, 0.016, 0.22, 0.005), MAT.silver, 0, 0.946, 0.02)
  add(inner, new THREE.PlaneGeometry(0.28, 0.1), MAT.panel, 0, 0.9545, 0.045, -Math.PI / 2)
  const lid = new THREE.Group()
  lid.position.set(0, 0.954, -0.09)
  lid.rotation.x = -0.28
  inner.add(lid)
  add(lid, rboxG(0.32, 0.21, 0.008, 0.004), MAT.silver, 0, 0.105, 0)
  add(lid, new THREE.PlaneGeometry(0.29, 0.18), MAT.laptopScreen, 0, 0.108, 0.0045)
}

function buildKeyboardStand(root) {
  for (const z of [-0.12, 0.12]) {
    tube(root, [-0.36, 0.02, z], [0.36, 0.82, z], 0.014, MAT.plastic)
    tube(root, [0.36, 0.02, z], [-0.36, 0.82, z], 0.014, MAT.plastic)
  }
  for (const x of [-0.36, 0.36]) {
    tube(root, [x, 0.02, -0.26], [x, 0.02, 0.26], 0.016, MAT.plastic)
    tube(root, [x, 0.83, -0.22], [x, 0.83, 0.22], 0.014, MAT.plastic)
  }
  add(root, cylG(0.03, 0.03, 0.27, 12), MAT.steel, 0, 0.42, 0, Math.PI / 2)
}

function buildKeyboard(root) {
  const inner = facingUpstage(root)
  buildKeyboardStand(inner)
  const y = 0.85
  add(inner, rboxG(1.3, 0.11, 0.34, 0.015), MAT.keyboardBody, 0, y + 0.055, 0)
  add(inner, new THREE.PlaneGeometry(1.2, 0.165), MAT.keys, 0, y + 0.111, 0.075, -Math.PI / 2)
  add(inner, new THREE.PlaneGeometry(1.2, 0.1), MAT.panel, 0, y + 0.111, -0.1, -Math.PI / 2)
  for (let i = 0; i < 9; i++)
    add(inner, cylG(0.011, 0.012, 0.016, 12), MAT.whitePlastic, -0.5 + i * 0.07, y + 0.12, -0.1)
  add(inner, new THREE.PlaneGeometry(0.16, 0.05), MAT.ledBlue, 0.38, y + 0.113, -0.1, -Math.PI / 2)
}

function buildPerson(root, { colour }) {
  const body = personMaterial(colour)
  for (const side of [-1, 1]) {
    add(root, rboxG(0.1, 0.06, 0.25, 0.02), MAT.plastic, side * 0.1, 0.03, 0.04)
    add(root, new THREE.CapsuleGeometry(0.062, 0.68, 4, 12), body, side * 0.1, 0.46, 0)
    add(
      root,
      new THREE.CapsuleGeometry(0.045, 0.5, 4, 10),
      body,
      side * 0.25,
      1.1,
      0,
      0,
      0,
      side * 0.08
    )
  }
  const torso = add(root, new THREE.CapsuleGeometry(0.155, 0.4, 6, 16), body, 0, 1.15, 0)
  torso.scale.set(1, 1, 0.62)
  add(root, new THREE.SphereGeometry(0.105, 20, 16), body, 0, 1.6, 0)
  add(root, new THREE.SphereGeometry(0.022, 10, 8), body, 0, 1.6, 0.1)
}

export const BUILDERS = {
  drum_kit: buildDrumKit,
  drum_stool: (root) => throne(root),
  guitar_amp: buildGuitarAmp,
  bass_amp: buildBassAmp,
  keyboard: buildKeyboard,
  keyboard_stand: buildKeyboardStand,
  vocal_mic: buildVocalMic,
  instrument_mic: buildInstrumentMic,
  di_box: buildDiBox,
  wedge_monitor: buildWedge,
  in_ear_pack: buildInEarPack,
  mixing_desk: buildMixingDesk,
  io_rack: buildIoRack,
  power_socket: buildPowerSocket,
  par_can: buildParCan,
  light_bar: buildLightBar,
  strobe: buildStrobe,
  riser: buildRiser,
  music_stand: buildMusicStand,
  laptop: buildLaptop,
  person_marker: buildPerson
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
