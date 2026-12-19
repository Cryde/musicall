// « Divers »: the riser, the musician, the furniture and what stands around them.
import * as THREE from 'three'
import { RISER_HEIGHT } from '../../constants.js'
import {
  add,
  boxG,
  carryingTop,
  chair,
  cylG,
  facingUpstage,
  foldingTable,
  highStool,
  laptop,
  lathe,
  planOutlined,
  rboxG,
  tripod,
  tube
} from '../../geometry.js'
import { fabricMaterial, leatherMaterial, MAT, personMaterial } from '../../materials.js'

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

/** « Table »: a folding stage table, its top carrying what is put on it. */
function buildTable(root) {
  planOutlined(carryingTop(foldingTable(root, 1.2, 0.6, 0.75)))
}

/** « Chaise »: the chair the accordion, the darbouka and the cello sit on, facing the audience. */
function buildChair(root) {
  chair(root, 0, 0, { outlined: true })
}

/** « Tabouret haut »: the stool the double bass has beside it. */
function buildBarStool(root) {
  highStool(root, 0, 0)
}

/** A turned wooden foot, `height` tall, its base at (x, y, z). */
function turnedFoot(parent, x, y, z, height) {
  const profile = [
    [0, 0],
    [0.022, 0],
    [0.03, height / 3],
    [0.024, (height * 2) / 3],
    [0.03, height],
    [0, height]
  ]
  add(parent, lathe(profile, 12), MAT.mahogany, x, y, z)
}

/**
 * « Canapé vintage »: an old three-seat sofa with rolled arms, its back buttoned, on turned wooden
 * feet. The fabric takes the element's colour.
 */
function buildSofa(root, { colour }) {
  const fabric = fabricMaterial(colour)
  const width = 2
  const depth = 0.84
  const feet = 0.09
  for (const x of [-0.94, 0, 0.94]) {
    for (const z of [-0.36, 0.36]) turnedFoot(root, x, 0, z, feet)
  }
  planOutlined(add(root, rboxG(width - 0.04, 0.2, depth - 0.04, 0.04), fabric, 0, feet + 0.1, 0))
  // Three seat cushions between the arms.
  for (const x of [-0.52, 0, 0.52])
    planOutlined(add(root, rboxG(0.52, 0.13, 0.6, 0.045), fabric, x, feet + 0.26, 0.07))

  // The arms: a block under a roll running front to back.
  for (const side of [-1, 1]) {
    const x = side * 0.89
    add(root, rboxG(0.22, 0.36, depth, 0.05), fabric, x, feet + 0.38, 0)
    planOutlined(add(root, cylG(0.11, 0.11, depth, 20), fabric, x, feet + 0.56, 0, Math.PI / 2))
  }

  // The back leans away from the seat, its face buttoned in a diamond pattern.
  const back = new THREE.Group()
  back.position.set(0, feet + 0.2, -0.3)
  back.rotation.x = -0.14
  root.add(back)
  planOutlined(add(back, rboxG(1.56, 0.56, 0.2, 0.06), fabric, 0, 0.28, 0))
  const button = cylG(0.016, 0.016, 0.014, 10).rotateX(Math.PI / 2)
  for (const [row, y] of [0.3, 0.44].entries()) {
    const count = 7 - row
    for (let i = 0; i < count; i++)
      add(back, button.clone(), fabric, (i - (count - 1) / 2) * 0.2, y, 0.1)
  }
}

/**
 * « Fauteuil vintage »: a leather armchair with rolled arms, a loose back cushion and brass
 * nailheads, on turned feet with casters. The leather takes the element's colour.
 */
function buildArmchair(root, { colour }) {
  const leather = leatherMaterial(colour)
  const depth = 0.86
  const feet = 0.14
  for (const x of [-0.38, 0.38]) {
    for (const z of [-0.36, 0.36]) {
      add(root, cylG(0.016, 0.016, 0.012, 12), MAT.brass, x, 0.016, z, 0, 0, Math.PI / 2)
      add(root, cylG(0.024, 0.02, 0.012, 12), MAT.brass, x, 0.03, z)
      turnedFoot(root, x, 0.036, z, feet - 0.036)
    }
  }
  planOutlined(add(root, rboxG(0.6, 0.22, depth - 0.02, 0.03), leather, 0, feet + 0.11, 0))
  planOutlined(add(root, rboxG(0.6, 0.13, 0.62, 0.05), leather, 0, feet + 0.285, 0.08))

  // Brass nailheads: along the foot of the front, up each arm's face, round its scroll, along its side.
  const stud = cylG(0.007, 0.007, 0.005, 6)
  const front = depth / 2 + 0.003
  const studsBetween = (from, to, step) =>
    Array.from({ length: Math.round((to - from) / step) + 1 }, (_, i) => from + i * step)
  for (const x of studsBetween(-0.28, 0.28, 0.035))
    add(root, stud, MAT.brass, x, feet + 0.025, front - 0.01, Math.PI / 2)

  for (const side of [-1, 1]) {
    const inner = side * 0.3
    const outer = side * 0.46
    add(root, rboxG(0.16, 0.42, depth, 0.03), leather, side * 0.38, feet + 0.21, 0)
    const roll = { x: side * 0.395, y: feet + 0.45, radius: 0.095 }
    planOutlined(
      add(
        root,
        cylG(roll.radius, roll.radius, depth + 0.02, 20),
        leather,
        roll.x,
        roll.y,
        0.01,
        Math.PI / 2
      )
    )
    for (const y of studsBetween(feet + 0.025, feet + 0.39, 0.035)) {
      add(root, stud, MAT.brass, inner + side * 0.012, y, front, Math.PI / 2)
      add(root, stud, MAT.brass, outer - side * 0.012, y, front, Math.PI / 2)
    }
    for (let i = 0; i < 12; i++) {
      const angle = THREE.MathUtils.degToRad(-50 + (i * 280) / 11)
      const x = roll.x + side * Math.cos(angle) * 0.078
      add(root, stud, MAT.brass, x, roll.y + Math.sin(angle) * 0.078, front + 0.02, Math.PI / 2)
    }
    for (const z of studsBetween(-0.4, 0.4, 0.04))
      add(root, stud, MAT.brass, outer + side * 0.003, feet + 0.025, z, 0, 0, Math.PI / 2)
  }

  // The back frame leans away, its loose cushion in front of it.
  const back = new THREE.Group()
  back.position.set(0, feet + 0.22, -0.33)
  back.rotation.x = -0.12
  root.add(back)
  planOutlined(add(back, rboxG(0.76, 0.58, 0.14, 0.05), leather, 0, 0.29, -0.03))
  planOutlined(add(back, rboxG(0.58, 0.46, 0.16, 0.07), leather, 0, 0.3, 0.1))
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

/** « Ordinateur portable seul »: the laptop without its stand, open toward its player, to put on a table, a rack or an amp. */
function buildLaptopAlone(root) {
  laptop(facingUpstage(root), 0, 0.008, 0, -0.28)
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
export const COLOURED = ['sofa', 'armchair', 'person_marker']

export const BUILDERS = {
  power_socket: buildPowerSocket,
  riser: buildRiser,
  table: buildTable,
  chair: buildChair,
  bar_stool: buildBarStool,
  sofa: buildSofa,
  armchair: buildArmchair,
  music_stand: buildMusicStand,
  laptop: buildLaptop,
  laptop_alone: buildLaptopAlone,
  person_marker: buildPerson
}
