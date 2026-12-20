// « Divers »: the riser, the musician, the furniture, the decor and what stands around them.
import * as THREE from 'three'
import { WARM_LIGHT } from '../../beamColours.js'
import {
  add,
  boxG,
  carryingTop,
  casters,
  chair,
  cylG,
  facingUpstage,
  fixedEnds,
  floorPool,
  foldingTable,
  highStool,
  laptop,
  lathe,
  lightsUp,
  planOutlined,
  rboxG,
  tripod,
  tube
} from '../../geometry.js'
import {
  bannerMaterial,
  fabricMaterial,
  leatherMaterial,
  lensMaterial,
  MAT,
  personMaterial,
  rugMaterial,
  shadeGlowMaterial,
  shadeMaterial
} from '../../materials.js'

/** A riser's braces stand at this share of its height: 12 cm up the 40 cm every riser was before #1540. */
const RISER_BRACE = 0.3
const CM_PER_METRE = 100

function buildPowerSocket(root) {
  add(root, rboxG(0.34, 0.045, 0.07, 0.012), MAT.whitePlastic, 0, 0.0225, 0)
  for (let i = 0; i < 4; i++)
    add(root, cylG(0.018, 0.018, 0.004, 18), MAT.rubber, -0.115 + i * 0.065, 0.046, 0)
  add(root, boxG(0.026, 0.012, 0.03), MAT.ledRed, 0.15, 0.048, 0)
  tube(root, [-0.17, 0.02, 0], [-0.36, 0.01, -0.12], 0.007, MAT.rubber)
}

// A metre square by default, so a picture shows a riser rather than a dance floor. The 3D view
// builds one at the width, depth and height the plot gives it.
function buildRiser(root, { width = 1, depth = 1, values }) {
  const h = values.height / CM_PER_METRE
  const brace = h * RISER_BRACE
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
    tube(root, [-edgeX, brace, s * edgeZ], [edgeX, brace, s * edgeZ], 0.012, MAT.steel)
    tube(root, [s * edgeX, brace, -edgeZ], [s * edgeX, brace, edgeZ], 0.012, MAT.steel)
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

/** A rug's fringe on its two short ends, and its border, which keep their size as the plot stretches it. */
const RUG_FRINGE = 0.06
const RUG_BORDER = 0.14

/** A band of the rug's border, `inset` in from its edge, `size` wide, its top `top` above the floor. */
function rugBand(parent, { width, depth }, { inset, size, top }, material) {
  const across = width - 2 * inset
  const deep = depth - 2 * inset
  for (const side of [-1, 1]) {
    add(parent, boxG(across, top, size), material, 0, top / 2, (side * (deep - size)) / 2)
    add(
      parent,
      boxG(size, top, deep - 2 * size),
      material,
      (side * (across - size)) / 2,
      top / 2,
      0
    )
  }
}

/** Positions `pitch` or so apart along a side `length` long, leaving `margin` free at each end. */
function spacedAlong(length, margin, pitch) {
  const count = Math.max(1, Math.round((length - 2 * margin) / pitch))
  const step = (length - 2 * margin) / count
  return Array.from({ length: count + 1 }, (_, i) => -length / 2 + margin + i * step)
}

/**
 * « Tapis »: a vintage living-room rug, its field in the element's colour inside a border of
 * diamonds, a fringe on both short ends. 2 by 1.4 m until the plot sizes it: the border and the
 * fringe keep their size and only the field grows, as the Plan's nine slices do.
 */
function buildRug(root, { colour, width = 2, depth = 1.4 }) {
  const body = { width: width - 2 * RUG_FRINGE, depth }
  const field = 0.01
  add(root, boxG(body.width, field, depth), rugMaterial(colour), 0, field / 2, 0)
  rugBand(root, body, { inset: 0, size: 0.11, top: field + 0.001 }, MAT.rugNavy)
  rugBand(root, body, { inset: 0.008, size: 0.01, top: field + 0.002 }, MAT.cream)
  rugBand(root, body, { inset: 0.118, size: 0.012, top: field + 0.002 }, MAT.cream)

  // Cream diamonds along the middle of the navy band, the same size on any rug.
  const diamond = new THREE.CircleGeometry(0.026, 4).rotateX(-Math.PI / 2)
  const middle = 0.06
  const top = field + 0.0025
  for (const x of spacedAlong(body.width, middle, 0.12)) {
    for (const side of [-1, 1]) add(root, diamond, MAT.cream, x, top, side * (depth / 2 - middle))
  }
  for (const z of spacedAlong(depth, middle + 0.12, 0.12)) {
    for (const side of [-1, 1])
      add(root, diamond, MAT.cream, side * (body.width / 2 - middle), top, z)
  }

  const strand = boxG(RUG_FRINGE, 0.003, 0.008)
  for (const z of spacedAlong(depth, 0.02, 0.03)) {
    for (const side of [-1, 1])
      add(root, strand, MAT.cream, (side * (width - RUG_FRINGE)) / 2, 0.0015, z)
  }
  fixedEnds(root, { width: RUG_FRINGE + RUG_BORDER, depth: RUG_BORDER })
}

/** A backdrop's stands, at its two ends: their T feet keep their width as the plot widens it. */
const BACKDROP_FOOT = 0.06
const BACKDROP_HEIGHT = 2.6

/**
 * « Toile de fond »: a banner in the element's colour hung from a bar between two stands, each on a T
 * foot. 3 m wide until the plot sizes it; its depth and its height stay.
 */
function buildBackdrop(root, { colour, width = 3 }) {
  const stand = width / 2 - BACKDROP_FOOT / 2
  for (const side of [-1, 1]) {
    add(root, rboxG(BACKDROP_FOOT, 0.035, 0.7, 0.01), MAT.steel, side * stand, 0.0175, 0)
    add(
      root,
      cylG(0.016, 0.02, BACKDROP_HEIGHT, 10),
      MAT.steel,
      side * stand,
      BACKDROP_HEIGHT / 2,
      0
    )
  }
  tube(
    root,
    [-stand, BACKDROP_HEIGHT - 0.03, 0],
    [stand, BACKDROP_HEIGHT - 0.03, 0],
    0.014,
    MAT.steel
  )

  const banner = bannerMaterial(colour)
  const drop = { width: width - 2 * BACKDROP_FOOT - 0.04, height: 2.2 }
  const hem = BACKDROP_HEIGHT - 0.03
  // Its sleeve round the bar, then the banner hanging from it.
  add(root, cylG(0.024, 0.024, drop.width, 12), banner, 0, hem, 0, 0, 0, Math.PI / 2)
  add(root, boxG(drop.width, drop.height, 0.004), banner, 0, hem - drop.height / 2, 0)
  fixedEnds(root, { width: BACKDROP_FOOT })
}

/** « Kakémono »: a roll-up banner, 0.85 by 2 m in the element's colour, on its base and its two feet. */
function buildRollUpBanner(root, { colour }) {
  const width = 0.85
  for (const side of [-1, 1])
    add(root, rboxG(0.05, 0.016, 0.34, 0.006), MAT.silver, side * 0.32, 0.008, 0)
  planOutlined(add(root, rboxG(width + 0.02, 0.09, 0.1, 0.035), MAT.silver, 0, 0.061, 0))
  tube(root, [0, 0.1, -0.025], [0, 2.07, -0.025], 0.008, MAT.silver)
  add(root, boxG(width, 1.98, 0.003), bannerMaterial(colour), 0, 0.1 + 0.99, 0)
  add(root, rboxG(width + 0.01, 0.024, 0.022, 0.008), MAT.silver, 0, 2.09, 0)
}

/** A lampshade's rim and top, from which its bell is turned. */
const SHADE = { rim: 0.27, top: 0.13, bottom: 1.2, height: 0.42 }

/**
 * « Lampadaire »: a whitewashed turned wooden pole on a round foot, under a bell shade in the
 * element's colour with a fringe round its rim. With the switch on the shade glows warm and the floor
 * round the lamp is lit.
 */
function buildFloorLamp(root, { colour }) {
  // biome-ignore format: one [radius, height] point a row, from the foot up
  const pole = [
    [0, 0], [0.15, 0], [0.155, 0.02], [0.14, 0.045], [0.06, 0.06], [0.045, 0.09], [0.065, 0.13],
    [0.05, 0.17], [0.03, 0.2], [0.022, 0.25], [0.02, 1.12], [0.03, 1.17], [0.02, 1.22],
    [0.016, 1.32], [0, 1.32]
  ]
  add(root, lathe(pole, 16), MAT.whitewash)

  const { rim, top, bottom, height } = SHADE
  // biome-ignore format: one [radius, height] point a row, from the rim up
  const bell = lathe([
    [rim, bottom], [rim - 0.012, bottom + 0.05], [rim - 0.04, bottom + 0.12],
    [rim - 0.075, bottom + 0.22], [top + 0.03, bottom + 0.34], [top, bottom + height]
  ], 28)
  add(root, bell, shadeMaterial(colour))
  lightsUp(add(root, bell, shadeGlowMaterial(colour)))
  add(root, new THREE.TorusGeometry(rim, 0.008, 4, 28), MAT.cream, 0, bottom, 0, Math.PI / 2)
  add(
    root,
    new THREE.TorusGeometry(top, 0.006, 4, 20),
    MAT.cream,
    0,
    bottom + height,
    0,
    Math.PI / 2
  )
  const strand = boxG(0.008, 0.09, 0.003)
  const strands = 64
  for (let i = 0; i < strands; i++) {
    const angle = (i / strands) * Math.PI * 2
    const at = rim + 0.004
    add(
      root,
      strand,
      MAT.fringe,
      Math.cos(angle) * at,
      bottom - 0.045,
      Math.sin(angle) * at,
      0,
      -angle
    )
  }

  lightsUp(add(root, new THREE.SphereGeometry(0.045, 12, 8), lensMaterial(WARM_LIGHT), 0, 1.38, 0))
  floorPool(root, WARM_LIGHT, 1.2)
}

/** A screen lit: a cool white. */
const SCREEN_LIGHT = '#d6e4ff'

/** Dark glass, and over it the picture, which the « Lumières » switch shows. */
function screen(parent, geometry, x, y, z) {
  add(parent, geometry, MAT.screenGlass, x, y, z)
  return lightsUp(add(parent, geometry, lensMaterial(SCREEN_LIGHT), x, y, z))
}

/**
 * « Télé cathodique »: a wood-cased tube television facing the audience, its screen beside a column
 * of knobs, a rabbit-ear antenna on top. With the switch on, its screen glows.
 */
function buildCrtTv(root) {
  const height = 0.46
  const front = 0.21
  planOutlined(
    add(root, rboxG(0.62, height, 0.24, 0.02), MAT.mahogany, 0, height / 2, front - 0.12)
  )
  add(root, rboxG(0.44, 0.34, 0.2, 0.04), MAT.plastic, 0, 0.21, front - 0.32)
  add(root, rboxG(0.46, 0.38, 0.012, 0.012), MAT.silver, -0.07, height / 2, front)
  screen(root, new THREE.PlaneGeometry(0.4, 0.31), -0.07, height / 2, front + 0.0065)
  for (const y of [0.34, 0.26])
    add(root, cylG(0.02, 0.02, 0.022, 14), MAT.silver, 0.23, y, front + 0.011, Math.PI / 2)
  add(root, new THREE.PlaneGeometry(0.08, 0.12), MAT.panel, 0.23, 0.11, front + 0.001)
  add(
    root,
    new THREE.SphereGeometry(0.035, 12, 6, 0, Math.PI * 2, 0, Math.PI / 2),
    MAT.plastic,
    0,
    height,
    -0.02
  )
  for (const side of [-1, 1])
    tube(root, [0, height + 0.02, -0.02], [side * 0.2, height + 0.34, -0.1], 0.003, MAT.chrome)
}

/**
 * « Écran plat sur pied »: a 55" screen facing the audience on a stand that rolls on four casters.
 * With the switch on, its screen glows.
 */
function buildFlatScreen(root) {
  const width = 1.24
  const height = 0.72
  const centre = 1.45
  casters(root, 0.4, 0.24)
  add(root, boxG(0.86, 0.04, 0.06), MAT.plastic, 0, 0.06, 0)
  for (const side of [-1, 1]) {
    add(root, boxG(0.06, 0.04, 0.58), MAT.plastic, side * 0.4, 0.06, 0)
    add(root, boxG(0.05, centre, 0.04), MAT.plastic, side * 0.2, 0.08 + centre / 2, -0.01)
  }
  add(root, rboxG(width, height, 0.05, 0.008), MAT.blackLacquer, 0, centre, 0.035)
  screen(root, new THREE.PlaneGeometry(width - 0.03, height - 0.03), 0, centre, 0.0605)
}

/** « Ventilateur de scène »: a floor fan in a round frame, tilted up on its yoke toward the musician it faces. */
function buildStageFan(root) {
  const inner = facingUpstage(root)
  const radius = 0.3
  const centre = 0.4
  for (const side of [-1, 1]) {
    add(inner, rboxG(0.05, 0.03, 0.42, 0.01), MAT.plastic, side * (radius + 0.06), 0.015, 0)
    add(inner, boxG(0.03, centre, 0.04), MAT.plastic, side * (radius + 0.06), 0.03 + centre / 2, 0)
    add(
      inner,
      cylG(0.03, 0.03, 0.03, 14),
      MAT.plastic,
      side * (radius + 0.04),
      centre,
      0,
      0,
      0,
      Math.PI / 2
    )
  }
  const head = new THREE.Group()
  head.position.set(0, centre, 0)
  head.rotation.x = -0.2
  inner.add(head)

  // The frame: a ring with a wall, turned round the fan's axis, which is +z.
  // biome-ignore format: one [radius, along] point a row, round the wall's section
  const frame = lathe([
    [radius - 0.012, -0.08], [radius, -0.08], [radius, 0.08], [radius - 0.012, 0.08],
    [radius - 0.012, -0.08]
  ], 36).rotateX(Math.PI / 2)
  planOutlined(add(head, frame, MAT.plastic))
  for (const z of [-0.08, 0.08]) {
    for (const ring of [0.07, 0.14, 0.21, 0.28])
      add(head, new THREE.TorusGeometry(ring, 0.003, 4, 32), MAT.chrome, 0, 0, z)
    for (let i = 0; i < 6; i++)
      add(head, boxG(0.006, radius * 2 - 0.02, 0.004), MAT.chrome, 0, 0, z, 0, 0, (i * Math.PI) / 6)
  }
  add(head, cylG(0.07, 0.07, 0.12, 20), MAT.plastic, 0, 0, -0.03, Math.PI / 2)
  for (let i = 0; i < 3; i++) {
    const angle = (i * Math.PI * 2) / 3
    const blade = add(head, boxG(0.1, 0.17, 0.004), MAT.steel, 0, 0, 0.03, 0.35, 0, angle)
    blade.position.set(Math.sin(angle) * -0.13, Math.cos(angle) * 0.13, 0.03)
  }
}

/** The slugs whose model takes the element's colour, so the 3D view builds one per colour. */
export const COLOURED = [
  'sofa',
  'armchair',
  'person_marker',
  'rug',
  'backdrop',
  'roll_up_banner',
  'floor_lamp'
]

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
  person_marker: buildPerson,
  rug: buildRug,
  backdrop: buildBackdrop,
  roll_up_banner: buildRollUpBanner,
  floor_lamp: buildFloorLamp,
  crt_tv: buildCrtTv,
  flat_screen: buildFlatScreen,
  stage_fan: buildStageFan
}
