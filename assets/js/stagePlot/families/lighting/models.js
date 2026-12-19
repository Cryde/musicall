// « Lumière »: the lights. Each is drawn facing +z and turned round by facingUpstage(), so at the
// stage's front edge it is aimed at the band. Its lens and its beam take the element's colour; what
// lights up shows only with the « Lumières » switch on. The fog machines blow toward the audience.
import * as THREE from 'three'
import {
  add,
  beam,
  boxG,
  cylG,
  facingUpstage,
  feet,
  floorPool,
  hazes,
  lathe,
  lightsUp,
  rboxG,
  smallBox,
  tripod,
  tube
} from '../../geometry.js'
import { laserMaterial, lensMaterial, MAT, unlitLensMaterial } from '../../materials.js'

/** A strobe flashes white, whatever the element's colour. */
const STROBE_WHITE = '#f8fafc'

/** Toward the light's front, its +z. */
const FORWARD = [0, 0, 1]

/** A lens: frosted glass, and over it its lit face, which the « Lumières » switch shows. */
function lens(parent, geometry, colour, x = 0, y = 0, z = 0, rx = 0, ry = 0, rz = 0) {
  add(parent, geometry, unlitLensMaterial(colour), x, y, z, rx, ry, rz)
  return lightsUp(add(parent, geometry, lensMaterial(colour), x, y, z, rx, ry, rz))
}

/** LED dots facing +z at `z`, `pitch` apart in rings of 6, 12, ... round the centre. */
function ledRings(parent, colour, { rings, pitch, radius, z }) {
  const dot = new THREE.CircleGeometry(radius, 12)
  lens(parent, dot, colour, 0, 0, z)
  for (let ring = 1; ring <= rings; ring++) {
    const count = ring * 6
    for (let i = 0; i < count; i++) {
      const angle = (i / count) * Math.PI * 2
      lens(parent, dot, colour, Math.cos(angle) * ring * pitch, Math.sin(angle) * ring * pitch, z)
    }
  }
}

/** LED dots facing +z at `z`, in a grid of `columns` by `rows`, `pitch` apart. */
function ledGrid(parent, colour, { columns, rows, pitch, radius, z }) {
  const dot = new THREE.CircleGeometry(radius, 12)
  for (let column = 0; column < columns; column++) {
    for (let row = 0; row < rows; row++)
      lens(
        parent,
        dot,
        colour,
        (column - (columns - 1) / 2) * pitch,
        (row - (rows - 1) / 2) * pitch,
        z
      )
  }
}

/**
 * A yoke on the floor: a foot plate and two arms `width` apart, holding a body at `height` tilted up
 * by `tilt`. Returns the body's group, its +z the light's front.
 */
function floorYoke(parent, { width, height, tilt, foot = [width + 0.04, 0.2] }) {
  add(parent, rboxG(foot[0], 0.02, foot[1], 0.006), MAT.plastic, 0, 0.01, 0)
  for (const side of [-1, 1])
    add(parent, boxG(0.014, height, 0.05), MAT.plastic, (side * width) / 2, height / 2 + 0.01, 0)
  const body = new THREE.Group()
  body.position.set(0, height, 0)
  body.rotation.x = -tilt
  parent.add(body)
  return body
}

/** Four flaps hinged round a front of half-sizes `halfWidth` by `halfHeight` at `z`, opened out. */
function barnDoors(parent, halfWidth, halfHeight, z) {
  const open = 0.65
  for (const side of [-1, 1]) {
    const across = new THREE.Group()
    across.position.set(0, side * halfHeight, z)
    across.rotation.x = -side * open
    parent.add(across)
    add(across, boxG(halfWidth * 2, 0.004, 0.13), MAT.plastic, 0, 0, 0.065)
    const upright = new THREE.Group()
    upright.position.set(side * halfWidth, 0, z)
    upright.rotation.y = side * open
    parent.add(upright)
    add(upright, boxG(0.004, halfHeight * 1.6, 0.1), MAT.plastic, 0, 0, 0.05)
  }
}

/** « Projecteur PAR »: a can on its yoke, aimed up at the band. */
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
  lens(can, new THREE.CircleGeometry(0.098, 28), colour, 0, 0.151, 0, -Math.PI / 2)
  beam(can, colour, { length: 3.2, start: 0.09, end: 0.9, at: [0, 0.152, 0] })
}

/** « PAR LED »: a flat PAR on its yoke, its LEDs as dots on a dark face. */
function buildLedPar(root, { colour }) {
  const inner = facingUpstage(root)
  const body = floorYoke(inner, { width: 0.29, height: 0.17, tilt: 0.6 })
  add(body, cylG(0.125, 0.125, 0.08, 28), MAT.plastic, 0, 0, 0, Math.PI / 2)
  add(body, new THREE.TorusGeometry(0.118, 0.01, 8, 28), MAT.plastic, 0, 0, 0.04)
  add(body, new THREE.CircleGeometry(0.11, 28), MAT.panel, 0, 0, 0.0405)
  ledRings(body, colour, { rings: 2, pitch: 0.042, radius: 0.015, z: 0.0415 })
  beam(body, colour, { length: 3.2, start: 0.1, end: 0.9, at: [0, 0, 0.042], toward: FORWARD })
}

/** A flat PAR of the T-bar set, hung under the bar from (x, y) and tilted down toward the band. */
function hungPar(parent, colour, x, y) {
  add(parent, boxG(0.16, 0.012, 0.04), MAT.plastic, x, y - 0.006, 0)
  for (const side of [-1, 1])
    add(parent, boxG(0.012, 0.13, 0.04), MAT.plastic, x + side * 0.095, y - 0.07, 0)
  const body = new THREE.Group()
  body.position.set(x, y - 0.13, 0)
  body.rotation.x = 0.5
  parent.add(body)
  add(body, smallBox(0.17, 0.17, 0.07, 0.02), MAT.plastic)
  add(body, new THREE.PlaneGeometry(0.14, 0.14), MAT.panel, 0, 0, 0.0355)
  ledRings(body, colour, { rings: 1, pitch: 0.042, radius: 0.014, z: 0.0365 })
  beam(body, colour, { length: 5, start: 0.06, end: 0.75, at: [0, 0, 0.037], toward: FORWARD })
}

/** « Pied avec barre de 4 PAR LED »: a tripod, a T-bar, four flat PARs, the footswitch beside it. */
function buildLedParBarSet(root, { colour }) {
  const inner = facingUpstage(root)
  tripod(inner, 0, 0, 0.75, 0.55, MAT.plastic, 0.014)
  add(inner, cylG(0.032, 0.032, 0.12, 14), MAT.plastic, 0, 0.75, 0)
  tube(inner, [0, 0.75, 0], [0, 2.05, 0], 0.018, MAT.plastic, 12)
  add(inner, boxG(1.24, 0.045, 0.045), MAT.plastic, 0, 2.07, 0)
  for (let i = 0; i < 4; i++) hungPar(inner, colour, -0.45 + i * 0.3, 2.047)
  add(inner, rboxG(0.34, 0.035, 0.11, 0.008), MAT.plastic, 0.62, 0.0175, 0.3)
  for (let i = 0; i < 4; i++)
    add(inner, smallBox(0.065, 0.014, 0.075, 0.004), MAT.rubber, 0.507 + i * 0.075, 0.04, 0.3)
}

/** « Barre de LED »: a bar of square LEDs on two feet, its beam a wide flat one along the bar. */
function buildLightBar(root, { colour }) {
  const inner = facingUpstage(root)
  for (const side of [-1, 1]) add(inner, boxG(0.05, 0.1, 0.12), MAT.plastic, side * 0.42, 0.05, 0)
  const bar = new THREE.Group()
  bar.position.set(0, 0.11, 0)
  bar.rotation.x = -0.5
  inner.add(bar)
  add(bar, rboxG(1.0, 0.085, 0.09, 0.01), MAT.plastic)
  const led = boxG(0.05, 0.05, 0.006)
  for (let i = 0; i < 12; i++) lens(bar, led, colour, -0.4125 + i * 0.075, 0, 0.046)
  beam(bar, colour, {
    length: 3,
    start: [0.45, 0.03],
    end: [1.3, 0.55],
    at: [0, 0, 0.05],
    toward: FORWARD,
    segments: 20
  })
}

/** A small moving head on the bar at `x`: a turntable panned by `pan`, a yoke, a head tilted by `tilt`. */
function smallMovingHead(parent, colour, x, pan, tilt) {
  const yoke = new THREE.Group()
  yoke.position.set(x, 0.09, 0)
  yoke.rotation.y = pan
  parent.add(yoke)
  add(yoke, cylG(0.048, 0.052, 0.02, 16), MAT.plastic, 0, 0.01, 0)
  for (const side of [-1, 1]) add(yoke, boxG(0.014, 0.11, 0.05), MAT.plastic, side * 0.054, 0.07, 0)
  const head = new THREE.Group()
  head.position.set(0, 0.1, 0)
  head.rotation.x = tilt
  yoke.add(head)
  add(head, cylG(0.043, 0.043, 0.1, 16), MAT.plastic)
  lens(head, new THREE.CircleGeometry(0.032, 16), colour, 0, 0.0505, 0, -Math.PI / 2)
  beam(head, colour, { length: 4.5, start: 0.028, end: 0.32, at: [0, 0.051, 0], segments: 16 })
}

/** « Barre de 4 lyres »: four small moving heads on a low box bar, each beam at its own angle. */
function buildMovingHeadBar(root, { colour }) {
  const inner = facingUpstage(root)
  add(inner, rboxG(1.0, 0.09, 0.2, 0.012), MAT.plastic, 0, 0.045, 0)
  add(inner, new THREE.PlaneGeometry(0.06, 0.022), MAT.ledRed, 0, 0.045, 0.1005)
  const aims = [
    [-0.45, 0.85],
    [-0.15, 0.45],
    [0.15, 0.45],
    [0.45, 0.85]
  ]
  aims.forEach(([pan, tilt], i) => {
    smallMovingHead(inner, colour, -0.36 + i * 0.24, pan, tilt)
  })
}

/** « Lyre »: a moving head, its base, its yoke and its head tilted toward the band. */
function buildMovingHead(root, { colour }) {
  const inner = facingUpstage(root)
  add(inner, rboxG(0.32, 0.13, 0.26, 0.015), MAT.plastic, 0, 0.065, 0)
  add(inner, new THREE.PlaneGeometry(0.07, 0.025), MAT.ledBlue, 0, 0.075, 0.1305)
  add(inner, cylG(0.11, 0.12, 0.03, 24), MAT.plastic, 0, 0.145, 0)
  for (const side of [-1, 1]) {
    add(inner, rboxG(0.03, 0.25, 0.09, 0.01), MAT.plastic, side * 0.125, 0.285, 0)
    add(inner, cylG(0.03, 0.03, 0.02, 16), MAT.plastic, side * 0.103, 0.34, 0, 0, 0, Math.PI / 2)
  }
  const head = new THREE.Group()
  head.position.set(0, 0.34, 0)
  head.rotation.x = 0.7
  inner.add(head)
  add(head, cylG(0.085, 0.085, 0.26, 24), MAT.plastic)
  add(head, new THREE.TorusGeometry(0.075, 0.008, 8, 24), MAT.plastic, 0, 0.13, 0, Math.PI / 2)
  lens(head, new THREE.CircleGeometry(0.068, 24), colour, 0, 0.131, 0, -Math.PI / 2)
  beam(head, colour, { length: 5, start: 0.06, end: 0.45, at: [0, 0.132, 0] })
}

/** « Blinder »: two big round lamps side by side in a box, on a yoke. */
function buildBlinder(root, { colour }) {
  const inner = facingUpstage(root)
  const body = floorYoke(inner, { width: 0.56, height: 0.2, tilt: 0.35 })
  add(body, rboxG(0.52, 0.26, 0.16, 0.02), MAT.plastic)
  for (const side of [-1, 1]) {
    const x = side * 0.125
    add(body, new THREE.TorusGeometry(0.106, 0.012, 8, 28), MAT.plastic, x, 0, 0.08)
    lens(body, new THREE.CircleGeometry(0.1, 28), colour, x, 0, 0.0805)
    beam(body, colour, { length: 3, start: 0.1, end: 1.1, at: [x, 0, 0.081], toward: FORWARD })
  }
}

/** « Stroboscope »: a panel on a yoke, flashing a white beam whatever the element's colour. */
function buildStrobe(root) {
  const inner = facingUpstage(root)
  add(inner, rboxG(0.32, 0.02, 0.2, 0.006), MAT.plastic, 0, 0.01, 0)
  for (const side of [-1, 1]) add(inner, boxG(0.012, 0.16, 0.05), MAT.plastic, side * 0.19, 0.09, 0)
  const body = new THREE.Group()
  body.position.set(0, 0.15, 0)
  body.rotation.x = -0.45
  inner.add(body)
  add(body, rboxG(0.36, 0.17, 0.13, 0.012), MAT.plastic)
  lens(body, new THREE.PlaneGeometry(0.31, 0.12), STROBE_WHITE, 0, 0, 0.066)
  beam(body, STROBE_WHITE, {
    length: 3,
    start: [0.15, 0.06],
    end: [1.1, 0.75],
    at: [0, 0, 0.067],
    toward: FORWARD,
    segments: 20
  })
}

/** « Poursuite »: a long body on a tall tripod, a narrow beam aimed down at the stage. */
function buildFollowspot(root, { colour }) {
  const inner = facingUpstage(root)
  tripod(inner, 0, 0, 0.8, 0.5, MAT.plastic, 0.014)
  add(inner, cylG(0.032, 0.032, 0.12, 14), MAT.plastic, 0, 0.8, 0)
  tube(inner, [0, 0.8, 0], [0, 1.46, 0], 0.02, MAT.plastic, 12)
  add(inner, boxG(0.3, 0.025, 0.05), MAT.plastic, 0, 1.47, 0)
  for (const side of [-1, 1]) add(inner, boxG(0.02, 0.17, 0.05), MAT.plastic, side * 0.14, 1.55, 0)
  const body = new THREE.Group()
  body.position.set(0, 1.6, 0)
  // Down far enough for its spot to land on a small stage, about 3 m away.
  body.rotation.x = 0.45
  inner.add(body)
  add(body, cylG(0.11, 0.11, 0.7, 24), MAT.plastic, 0, 0, 0.05, Math.PI / 2)
  add(body, cylG(0.085, 0.1, 0.16, 24), MAT.plastic, 0, 0, 0.48, Math.PI / 2)
  lens(body, new THREE.CircleGeometry(0.078, 24), colour, 0, 0, 0.5605)
  for (const side of [-1, 1])
    tube(body, [side * 0.06, -0.05, -0.3], [side * 0.06, -0.05, -0.44], 0.012, MAT.rubber)
  beam(body, colour, { length: 5, start: 0.07, end: 0.4, at: [0, 0, 0.561], toward: FORWARD })
}

/** « Découpe »: a profile spot, its lamp house, a long lens barrel and a narrow hard beam. */
function buildProfileSpot(root, { colour }) {
  const inner = facingUpstage(root)
  const body = floorYoke(inner, { width: 0.28, height: 0.22, tilt: 0.3 })
  add(body, rboxG(0.22, 0.24, 0.3, 0.02), MAT.plastic, 0, 0, -0.04)
  add(body, cylG(0.095, 0.095, 0.03, 24), MAT.plastic, 0, 0, 0.125, Math.PI / 2)
  add(body, cylG(0.075, 0.088, 0.33, 24), MAT.plastic, 0, 0, 0.285, Math.PI / 2)
  for (const [x, y] of [
    [0, 0.1],
    [0, -0.1],
    [0.1, 0],
    [-0.1, 0]
  ])
    add(
      body,
      boxG(0.012 + Math.abs(x) * 0.3, 0.012 + Math.abs(y) * 0.3, 0.012),
      MAT.steel,
      x,
      y,
      0.125
    )
  lens(body, new THREE.CircleGeometry(0.068, 24), colour, 0, 0, 0.4505)
  beam(body, colour, {
    length: 5,
    start: 0.06,
    end: 0.3,
    at: [0, 0, 0.451],
    toward: FORWARD,
    segments: 32
  })
}

/** A Fresnel's stepped lens, facing +z: rings stepping down from the middle to the rim. */
function steppedLens() {
  // From the rim to the middle, so the faces look out of the lens.
  return lathe(
    [
      [0.088, 0],
      [0.088, 0.004],
      [0.058, 0.004],
      [0.058, 0.009],
      [0.03, 0.009],
      [0.03, 0.014],
      [0, 0.014]
    ],
    28
  ).rotateX(Math.PI / 2)
}

/** « Projecteur de théâtre (Fresnel) »: a short body, a stepped lens, barn doors. */
function buildFresnel(root, { colour }) {
  const inner = facingUpstage(root)
  const body = floorYoke(inner, { width: 0.3, height: 0.22, tilt: 0.3 })
  add(body, rboxG(0.24, 0.24, 0.24, 0.03), MAT.plastic, 0, 0, -0.02)
  add(body, cylG(0.115, 0.115, 0.04, 28), MAT.plastic, 0, 0, 0.115, Math.PI / 2)
  lens(body, steppedLens(), colour, 0, 0, 0.12)
  barnDoors(body, 0.115, 0.115, 0.135)
  beam(body, colour, { length: 3.5, start: 0.09, end: 1, at: [0, 0, 0.135], toward: FORWARD })
}

/** « Wash LED à volets »: a rectangular LED panel with barn doors, a wide beam. */
function buildLedWash(root, { colour }) {
  const inner = facingUpstage(root)
  const body = floorYoke(inner, { width: 0.42, height: 0.24, tilt: 0.35 })
  add(body, rboxG(0.38, 0.26, 0.1, 0.015), MAT.plastic, 0, 0, -0.02)
  add(body, new THREE.PlaneGeometry(0.34, 0.22), MAT.panel, 0, 0, 0.0305)
  ledGrid(body, colour, { columns: 6, rows: 4, pitch: 0.05, radius: 0.014, z: 0.0315 })
  barnDoors(body, 0.19, 0.13, 0.031)
  beam(body, colour, {
    length: 3.5,
    start: [0.16, 0.1],
    end: [1.4, 0.95],
    at: [0, 0, 0.032],
    toward: FORWARD,
    segments: 20
  })
}

/** « Pinspot »: a small can on a small yoke, a very narrow beam. */
function buildPinspot(root, { colour }) {
  const inner = facingUpstage(root)
  const body = floorYoke(inner, { width: 0.15, height: 0.13, tilt: 0.8, foot: [0.17, 0.12] })
  add(body, cylG(0.055, 0.06, 0.16, 20), MAT.plastic, 0, 0, 0.01, Math.PI / 2)
  add(body, new THREE.TorusGeometry(0.052, 0.006, 6, 20), MAT.plastic, 0, 0, 0.09)
  lens(body, new THREE.CircleGeometry(0.046, 20), colour, 0, 0, 0.0905)
  beam(body, colour, {
    length: 4,
    start: 0.03,
    end: 0.11,
    at: [0, 0, 0.091],
    toward: FORWARD,
    segments: 16
  })
}

/** « Effet LED (derby) »: a box with two clusters of lenses, thin beams fanning out of them. */
function buildLedEffect(root, { colour }) {
  const inner = facingUpstage(root)
  const body = floorYoke(inner, { width: 0.34, height: 0.16, tilt: 0.25 })
  add(body, rboxG(0.3, 0.2, 0.2, 0.025), MAT.plastic)
  const cell = new THREE.CircleGeometry(0.017, 12)
  for (const side of [-1, 1]) {
    for (let row = 0; row < 3; row++) {
      for (let column = 0; column < 2; column++)
        lens(body, cell, colour, side * 0.07 + (column - 0.5) * 0.04, (row - 1) * 0.045, 0.1005)
    }
  }
  for (let i = 0; i < 8; i++) {
    const yaw = (i / 7 - 0.5) * 1.3
    const pitch = (i % 2 ? 0.35 : -0.05) + (i % 3) * 0.08
    beam(body, colour, {
      length: 3.5,
      start: 0.008,
      end: 0.07,
      at: [(i < 4 ? -1 : 1) * 0.07, 0, 0.101],
      toward: [Math.sin(yaw), Math.sin(pitch), Math.cos(yaw)],
      segments: 8
    })
  }
}

/** « Tube LED »: a vertical tube on a round base, lit along its length: no beam, the tube is the light. */
function buildLedTube(root, { colour }) {
  const inner = facingUpstage(root)
  add(inner, cylG(0.11, 0.13, 0.03, 28), MAT.plastic, 0, 0.015, 0)
  add(inner, cylG(0.032, 0.032, 0.04, 16), MAT.plastic, 0, 0.05, 0)
  lens(inner, cylG(0.024, 0.024, 1.2, 16), colour, 0, 0.67, 0)
  add(inner, cylG(0.027, 0.027, 0.03, 16), MAT.plastic, 0, 1.285, 0)
  floorPool(inner, colour, 0.6)
}

/** « Projecteur sur batterie »: a low battery box, its three lenses on top, the beam going up. */
function buildUplight(root, { colour }) {
  const inner = facingUpstage(root)
  add(inner, rboxG(0.2, 0.11, 0.2, 0.015), MAT.plastic, 0, 0.055, 0)
  add(inner, new THREE.PlaneGeometry(0.05, 0.02), MAT.ledBlue, 0, 0.06, 0.1005)
  const top = new THREE.Group()
  top.position.set(0, 0.11, 0)
  top.rotation.x = 0.2
  inner.add(top)
  add(top, cylG(0.085, 0.09, 0.02, 24), MAT.plastic, 0, 0.01, 0)
  const cell = new THREE.CircleGeometry(0.028, 16)
  for (let i = 0; i < 3; i++) {
    const angle = (i / 3) * Math.PI * 2 + Math.PI / 2
    lens(top, cell, colour, Math.cos(angle) * 0.042, 0.0205, Math.sin(angle) * 0.042, -Math.PI / 2)
  }
  beam(top, colour, { length: 3, start: 0.07, end: 0.65, at: [0, 0.021, 0] })
}

/** « Laser »: a small box on a bracket, a fan of thin straight lines instead of a cone. */
function buildLaser(root, { colour }) {
  const inner = facingUpstage(root)
  const body = floorYoke(inner, { width: 0.24, height: 0.1, tilt: 0.3, foot: [0.26, 0.14] })
  add(body, rboxG(0.2, 0.09, 0.18, 0.01), MAT.plastic)
  add(body, new THREE.PlaneGeometry(0.05, 0.03), MAT.panel, 0, 0, 0.0905)
  lens(body, new THREE.CircleGeometry(0.007, 10), colour, 0, 0, 0.091)
  for (let i = 0; i < 9; i++) {
    const yaw = (i / 8 - 0.5) * 1.1
    beam(body, colour, {
      length: 4.5,
      start: 0.002,
      end: 0.007,
      at: [0, 0, 0.092],
      toward: [Math.sin(yaw), 0, Math.cos(yaw)],
      segments: 4,
      material: laserMaterial(colour)
    })
  }
}

/** The same cloud every time, wherever and however often it is built. */
const SMOKE_SEED = 1527

/** A small seeded generator (mulberry32): the same numbers from 0 to 1 for the same seed. */
function seeded(seed) {
  let state = seed >>> 0
  return () => {
    state = (state + 0x6d2b79f5) >>> 0
    let t = state
    t = Math.imul(t ^ (t >>> 15), t | 1)
    t ^= t + Math.imul(t ^ (t >>> 7), t | 61)
    return ((t ^ (t >>> 14)) >>> 0) / 4294967296
  }
}

/**
 * A puff of smoke `radius` wide at (x, y, z), squashed toward the floor: three soft squares across
 * one another, so it reads as a ball from any side. Shown with the « Lumières » switch only.
 */
function puff(parent, x, y, z, radius) {
  const square = new THREE.PlaneGeometry(radius * 2, radius * 2)
  for (const [rx, ry] of [
    [0, 0],
    [0, Math.PI / 2],
    [-Math.PI / 2, 0]
  ]) {
    const mesh = lightsUp(add(parent, square, MAT.smoke, x, y, z, rx, ry))
    mesh.scale.set(1, 0.6, 1)
  }
}

/** A box on rubber feet, `width` by `height` by `depth`, its front toward +z, with a nozzle there. */
function fogBox(parent, { width, height, depth, nozzle }) {
  feet(parent, width / 3, depth / 3, MAT.rubber, 0.02)
  add(parent, rboxG(width, height, depth, 0.012), MAT.plastic, 0, 0.02 + height / 2, 0)
  add(
    parent,
    new THREE.PlaneGeometry(width * 0.5, height * 0.35),
    MAT.panel,
    0,
    0.02 + height * 0.55,
    -depth / 2 - 0.001,
    0,
    Math.PI
  )
  add(
    parent,
    new THREE.PlaneGeometry(0.03, 0.012),
    MAT.ledRed,
    width * 0.3,
    0.02 + height * 0.55,
    -depth / 2 - 0.002,
    0,
    Math.PI
  )
  const y = 0.02 + height * 0.45
  add(parent, cylG(nozzle, nozzle * 1.3, 0.05, 16), MAT.steel, 0, y, depth / 2 + 0.025, Math.PI / 2)
  return { y, z: depth / 2 + 0.05 }
}

/**
 * « Machine à fumée »: a box with its handle on top and its nozzle toward the audience. With the
 * switch on, a cloud rolls out of the nozzle and along the floor, a few metres long: fixed, laid out
 * from a seed, so it is the same in every view.
 */
function buildSmokeMachine(root) {
  const nozzle = fogBox(root, { width: 0.26, height: 0.2, depth: 0.52, nozzle: 0.022 })
  for (const z of [-0.14, 0.14]) add(root, boxG(0.02, 0.07, 0.02), MAT.plastic, 0, 0.25, z)
  tube(root, [0, 0.28, -0.14], [0, 0.28, 0.14], 0.012, MAT.rubber)

  const random = seeded(SMOKE_SEED)
  const puffs = 34
  const length = 3.4
  for (let i = 0; i < puffs; i++) {
    const along = i / (puffs - 1)
    const radius = 0.08 + along * 0.55 + random() * 0.12
    const drift = (random() - 0.5) * along * 1.4
    // Out of the nozzle, then down onto the floor it rolls along.
    const y = Math.max(radius * 0.45, nozzle.y * (1 - along * 4))
    puff(root, drift, y, nozzle.z + radius * 0.5 + along * length, radius)
  }
}

/**
 * « Machine à brouillard (hazer) »: a smaller box, a thin plume at its nozzle. With the switch on it
 * fills the stage with an even haze, which the scene lays while one is placed.
 */
function buildHazer(root) {
  hazes(root)
  const nozzle = fogBox(root, { width: 0.22, height: 0.18, depth: 0.32, nozzle: 0.016 })
  const random = seeded(SMOKE_SEED + 1)
  for (let i = 0; i < 4; i++) {
    const radius = 0.06 + i * 0.05
    puff(root, (random() - 0.5) * 0.05, nozzle.y + i * 0.04, nozzle.z + 0.05 + i * 0.12, radius)
  }
}

export const BUILDERS = {
  par_can: buildParCan,
  led_par: buildLedPar,
  led_par_bar_set: buildLedParBarSet,
  light_bar: buildLightBar,
  moving_head: buildMovingHead,
  moving_head_bar: buildMovingHeadBar,
  blinder: buildBlinder,
  strobe: buildStrobe,
  followspot: buildFollowspot,
  profile_spot: buildProfileSpot,
  fresnel: buildFresnel,
  led_wash: buildLedWash,
  pinspot: buildPinspot,
  led_effect: buildLedEffect,
  laser: buildLaser,
  led_tube: buildLedTube,
  uplight: buildUplight,
  smoke_machine: buildSmokeMachine,
  hazer: buildHazer
}

/** Always white: the strobe, and the fog machines, which light nothing up but smoke and haze. */
const UNCOLOURED = ['strobe', 'smoke_machine', 'hazer']

/** The slugs whose model takes the element's colour, so the 3D view builds one per colour. */
export const COLOURED = Object.keys(BUILDERS).filter((slug) => !UNCOLOURED.includes(slug))
