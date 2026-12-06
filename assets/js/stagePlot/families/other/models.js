// « Divers »: the riser, the musician and what stands around them.
import * as THREE from 'three'
import { RISER_HEIGHT } from '../../constants.js'
import { add, boxG, cylG, facingUpstage, laptop, rboxG, tripod, tube } from '../../geometry.js'
import { MAT, personMaterial } from '../../materials.js'

function buildPowerSocket(root) {
  add(root, rboxG(0.34, 0.045, 0.07, 0.012), MAT.whitePlastic, 0, 0.0225, 0)
  for (let i = 0; i < 4; i++)
    add(root, cylG(0.018, 0.018, 0.004, 18), MAT.rubber, -0.115 + i * 0.065, 0.046, 0)
  add(root, boxG(0.026, 0.012, 0.03), MAT.ledRed, 0.15, 0.048, 0)
  tube(root, [-0.17, 0.02, 0], [-0.36, 0.01, -0.12], 0.007, MAT.rubber)
}

// A metre square by default, so a picture shows a riser rather than a dance floor. The 3D view
// builds one at the width and depth the plot gives it.
function buildRiser(root, { width = 1, depth = 1 }) {
  const h = RISER_HEIGHT
  add(root, boxG(width, 0.025, depth), MAT.riserTop, 0, h - 0.0125, 0)
  add(root, boxG(width, 0.06, depth), MAT.steel, 0, h - 0.055, 0)
  const inset = 0.08
  const edgeX = width / 2 - inset
  const edgeZ = depth / 2 - inset
  const legs = (side) => (side > 1.2 ? [-1, 0, 1] : [-1, 1])
  for (const lx of legs(width)) {
    for (const lz of legs(depth))
      add(
        root,
        cylG(0.024, 0.024, h - 0.085, 10),
        MAT.steel,
        lx * edgeX,
        (h - 0.085) / 2,
        lz * edgeZ
      )
  }
  for (const s of [-1, 1]) {
    tube(root, [-edgeX, 0.12, s * edgeZ], [edgeX, 0.12, s * edgeZ], 0.012, MAT.steel)
    tube(root, [s * edgeX, 0.12, -edgeZ], [s * edgeX, 0.12, edgeZ], 0.012, MAT.steel)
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
  laptop(inner, 0, 0.946, 0.02, -0.28)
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

/** The slugs whose model takes the element's colour, so the 3D view builds one per colour. */
export const COLOURED = ['person_marker']

export const BUILDERS = {
  power_socket: buildPowerSocket,
  riser: buildRiser,
  music_stand: buildMusicStand,
  laptop: buildLaptop,
  person_marker: buildPerson
}
