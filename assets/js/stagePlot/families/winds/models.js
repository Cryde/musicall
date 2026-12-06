// Winds: the brass section and twelve instruments, each on the stand a musician leaves it on
// between songs. The trumpet and the trombone are the brass section's, each alone on its stand. The
// three saxophones share one builder. The clarinet, the flute and the oboe stand on peg stands; the
// bassoon, the horn and the tuba on floor stands.
import * as THREE from 'three'
import {
  add,
  bellGeometry,
  boxG,
  centreFootprint,
  cylG,
  facingUpstage,
  lathe,
  mic,
  smallBox,
  tube,
  UP,
  uBend
} from '../../geometry.js'
import { lazyRecord } from '../../lazyRecord.js'
import { MAT, std } from '../../materials.js'

const v3 = (x, y, z) => new THREE.Vector3(x, y, z)

// The two woods and a second lacquer. Every other metal comes from MAT: brass, silver, chrome.
const M = lazyRecord({
  // Grenadilla, which clarinets and oboes are made of: near black with a warm sheen.
  grenadilla: () => std('#1e1918', 0.3),
  // Maple stained the red brown most bassoons have.
  bassoon: () => std('#60270f', 0.38),
  // A darker amber lacquer, so the tenor does not read as the alto's twin; double sided like MAT.brass for the bell's inside.
  amber: () => std('#a3782c', 0.3, 0.9, { side: THREE.DoubleSide })
})

/** Turns a mesh built along +y so that its +y points along `direction`. */
function aim(mesh, direction) {
  mesh.quaternion.setFromUnitVectors(UP, direction.clone().normalize())
  return mesh
}

/** A smooth tube through `points`, its radius running from `r0` at the first point to `r1` at the last. Returns its curve. */
function bentTube(parent, points, [r0, r1], material, { segments = 32, radial = 12 } = {}) {
  const curve = new THREE.CatmullRomCurve3(
    points.map((point) => new THREE.Vector3(...point)),
    false,
    'centripetal'
  )
  const geometry = new THREE.TubeGeometry(curve, segments, 1, radial, false)
  // TubeGeometry samples the curve with getPointAt, one ring per segment: each ring is scaled about its centre.
  const position = geometry.attributes.position
  const centre = new THREE.Vector3()
  for (let i = 0; i <= segments; i++) {
    curve.getPointAt(i / segments, centre)
    const r = r0 + ((r1 - r0) * i) / segments
    for (let j = 0; j <= radial; j++) {
      const k = i * (radial + 1) + j
      position.setXYZ(
        k,
        centre.x + (position.getX(k) - centre.x) * r,
        centre.y + (position.getY(k) - centre.y) * r,
        centre.z + (position.getZ(k) - centre.z) * r
      )
    }
  }
  add(parent, geometry, material)
  return curve
}

/** A part built along +y, set on an upright tube centred on (cx, cz), pointing out of it at `angle` from +z toward +x. */
function onTube(parent, [cx, cz], bodyR, y, angle, geometry, material, lift) {
  const out = v3(Math.sin(angle), 0, Math.cos(angle))
  return aim(
    add(parent, geometry, material, cx + out.x * (bodyR + lift), y, cz + out.z * (bodyR + lift)),
    out
  )
}

/** A key rod up the side of an upright tube, `lift` off its surface, from (y0, r0) to (y1, r1). */
function rodAlong(parent, [cx, cz], [y0, r0], [y1, r1], angle, radius, material, lift) {
  const s = Math.sin(angle)
  const c = Math.cos(angle)
  tube(
    parent,
    [cx + s * (r0 + lift), y0, cz + c * (r0 + lift)],
    [cx + s * (r1 + lift), y1, cz + c * (r1 + lift)],
    radius,
    material,
    6
  )
}

/** Short folding legs round a hub with rubber tips: the base of every peg stand. */
function pegLegs(parent, { legs, spread, hubY, phase = Math.PI / 2 }) {
  for (let i = 0; i < legs; i++) {
    const angle = phase + (i * Math.PI * 2) / legs
    const tip = [Math.cos(angle) * spread, 0.009, Math.sin(angle) * spread]
    tube(parent, [0, hubY, 0], tip, 0.0045, MAT.plastic)
    add(parent, cylG(0.009, 0.009, 0.014, 10), MAT.rubber, tip[0], 0.007, tip[2])
  }
}

/** Longer legs from a raised hub to the floor, rubber tipped: the base of the floor stands. */
function floorLegs(parent, hub, { legs, spread, phase, radius = 0.008 }) {
  for (let i = 0; i < legs; i++) {
    const angle = phase + (i * Math.PI * 2) / legs
    const tip = [hub[0] + Math.cos(angle) * spread, 0.012, hub[2] + Math.sin(angle) * spread]
    tube(parent, hub, tip, radius, MAT.plastic)
    add(parent, cylG(0.014, 0.014, 0.024, 10), MAT.rubber, tip[0], 0.012, tip[2])
  }
}

function buildTrumpet(root) {
  const group = new THREE.Group()
  root.add(group)
  trumpetOnStand(group, 0)
  centreFootprint(group)
}

function buildTrombone(root) {
  const group = new THREE.Group()
  root.add(group)
  tromboneOnStand(group, 0)
  centreFootprint(group)
}

// Where the keys sit along the body tube, as fractions of its straight length, and their size at alto scale.
const STACK = {
  cups: [
    [0.04, 0.019],
    [0.14, 0.018],
    [0.25, 0.017],
    [0.35, 0.0155],
    [0.5, 0.014],
    [0.6, 0.013],
    [0.7, 0.012],
    [0.8, 0.011]
  ],
  pearls: [0.3, 0.38, 0.46, 0.62, 0.7, 0.78],
  bellCups: [
    [0.12, 0.019],
    [0.3, 0.018]
  ]
}

// In metres from the underside of the bow; `k` scales the keywork.
// The alto's short neck arcs over gently, its mouthpiece nearly level.
const ALTO = {
  k: 1,
  bowR: 0.041,
  rTop: 0.0135,
  rThroat: 0.036,
  rRim: 0.062,
  topY: 0.565,
  throatY: 0.3,
  lean: 0.022,
  bellLength: 0.075,
  neck: [
    [0, 0, 0],
    [0, 0.035, -0.001],
    [0, 0.064, -0.012],
    [0, 0.081, -0.036],
    [0, 0.083, -0.066],
    [0, 0.077, -0.096],
    [0, 0.068, -0.122]
  ],
  neckR: [0.0126, 0.0088],
  mouthpiece: [0.075, 0.0118, 0.009],
  finish: MAT.brass
}

// The tenor's bent neck: it rises high, turns over tightly, then runs steeply down to the mouthpiece.
const TENOR = {
  k: 1.2,
  bowR: 0.05,
  rTop: 0.0165,
  rThroat: 0.044,
  rRim: 0.073,
  topY: 0.68,
  throatY: 0.365,
  lean: 0.026,
  bellLength: 0.09,
  neck: [
    [0, 0, 0],
    [0, 0.06, 0],
    [0, 0.1, -0.006],
    [0, 0.122, -0.028],
    [0, 0.124, -0.052],
    [0, 0.108, -0.075],
    [0, 0.075, -0.097],
    [0, 0.04, -0.118]
  ],
  neckR: [0.0155, 0.0105],
  mouthpiece: [0.088, 0.0136, 0.0105],
  finish: M.amber
}

/** The baritone's top: the tube rises, curls forward over a loop, passes back under beside itself and leaves toward the player. */
function bariTop() {
  const R = 0.062
  const centre = [0.1, R]
  const points = [
    [0, 0, 0],
    [0, 0.05, 0]
  ]
  const steps = 10
  for (let i = 0; i <= steps; i++) {
    const a = Math.PI - (i / steps) * Math.PI * 1.55
    points.push([0.05 * (i / steps), centre[0] + Math.sin(a) * R, centre[1] + Math.cos(a) * R])
  }
  points.push([0.05, centre[0] - R - 0.004, -0.06], [0.05, centre[0] - R - 0.022, -0.1])
  return points
}

const BARI = {
  k: 1.6,
  bowR: 0.07,
  rTop: 0.022,
  rThroat: 0.064,
  rRim: 0.088,
  topY: 0.92,
  throatY: 0.6,
  lean: 0.035,
  bellLength: 0.11,
  neck: bariTop(),
  neckR: [0.021, 0.0135],
  mouthpiece: [0.1, 0.0165, 0.0128],
  finish: MAT.brass
}

/**
 * A saxophone in the yz plane, the underside of its bow at its origin: body tube behind, bell tube in front (+z),
 * the bell opening forward and up, the neck curling back. The keys are on +x, the side the catalogue camera sees.
 */
function saxophone(parent, s) {
  const group = new THREE.Group()
  parent.add(group)
  const { k, finish: metal } = s
  const zBody = -s.bowR
  const zBell = s.bowR
  const bowTube = s.rTop + (s.rThroat - s.rTop) * 0.6
  const bowY = bowTube + s.bowR

  // One conical bore: down the body tube, round the bow, up the bell tube leaning forward into the flare.
  const path = [
    [0, s.topY, zBody],
    [0, (s.topY + bowY) / 2, zBody],
    [0, bowY + 0.03, zBody]
  ]
  for (let i = 0; i <= 6; i++) {
    const a = Math.PI + (i * Math.PI) / 6
    path.push([0, bowY + Math.sin(a) * s.bowR, Math.cos(a) * s.bowR])
  }
  path.push(
    [0, bowY + 0.03, zBell],
    [0, (bowY + s.throatY) / 2, zBell + s.lean * 0.05],
    [0, s.throatY - 0.04 * k, zBell + s.lean * 0.35],
    [0, s.throatY, zBell + s.lean]
  )
  const bore = bentTube(group, path, [s.rTop, s.rThroat], metal, { segments: 64, radial: 16 })

  const throat = bore.getPointAt(1)
  const forward = bore.getTangentAt(1)
  const bell = aim(
    add(group, bellGeometry(s.rRim, s.rThroat, s.bellLength), metal),
    forward.clone().negate()
  )
  bell.position.copy(throat).addScaledVector(forward, s.bellLength)
  const bead = add(
    group,
    new THREE.TorusGeometry(s.rRim, s.rRim * 0.04, 6, 40).rotateX(Math.PI / 2),
    metal
  )
  bead.position.copy(bell.position)
  bead.quaternion.copy(bell.quaternion)

  // The neck, its socket ring, then the black mouthpiece and its ligature along the neck's last direction.
  const neck = bentTube(
    group,
    s.neck.map(([x, y, z]) => [x, s.topY + y, zBody + z]),
    s.neckR,
    metal,
    { segments: 40, radial: 12 }
  )
  add(group, cylG(s.rTop * 1.25, s.rTop * 1.25, 0.02 * k, 16), metal, 0, s.topY - 0.006, zBody)
  const tip = neck.getPointAt(1)
  const out = neck.getTangentAt(1)
  const [length, base, end] = s.mouthpiece
  const mouthpiece = aim(add(group, cylG(end, base, length, 14), MAT.blackLacquer), out)
  mouthpiece.position.copy(tip).addScaledVector(out, length / 2 - 0.006)
  const band = (base + (end - base) * 0.7) * 1.14
  const ligature = aim(add(group, cylG(band, band, length * 0.2, 14), MAT.chrome), out)
  ligature.position.copy(tip).addScaledVector(out, length * 0.62)

  // Keywork on the +x side: the main stack's pads, the pearls on their arms, two rods, the bell keys and a guard.
  const L = bore.getLength()
  const rBody = (y) => s.rTop + ((s.rThroat - s.rTop) * (s.topY - y)) / L
  const bellFrom = s.topY - bowY + Math.PI * s.bowR
  const rBell = (y) => s.rTop + ((s.rThroat - s.rTop) * (bellFrom + y - bowY)) / L
  const body = [0, zBody]
  const side = Math.PI / 2
  const along = (f) => bowY + 0.03 + f * (s.topY - bowY - 0.07)
  for (const [f, r] of STACK.cups) {
    const y = along(f)
    onTube(group, body, rBody(y), y, side, cylG(r * k, r * k, 0.006 * k, 16), metal, 0.004 * k)
  }
  for (const f of STACK.pearls) {
    const y = along(f)
    const angle = side - 0.6
    onTube(
      group,
      body,
      rBody(y),
      y,
      angle,
      cylG(0.0018 * k, 0.0018 * k, 0.012 * k, 6),
      metal,
      0.006 * k
    )
    onTube(
      group,
      body,
      rBody(y),
      y,
      angle,
      cylG(0.0062 * k, 0.0062 * k, 0.003 * k, 14),
      MAT.whitePlastic,
      0.0125 * k
    )
  }
  for (const angle of [side - 0.3, side + 0.38]) {
    const y0 = along(0.02)
    const y1 = along(0.86)
    rodAlong(group, body, [y0, rBody(y0)], [y1, rBody(y1)], angle, 0.0018 * k, metal, 0.009 * k)
  }
  for (const [f, r] of STACK.bellCups) {
    const y = bowY + 0.03 + f * (s.throatY - bowY)
    onTube(
      group,
      [0, zBell],
      rBell(y),
      y,
      side,
      cylG(r * k, r * k, 0.006 * k, 16),
      metal,
      0.004 * k
    )
  }
  const guardY = along(STACK.cups[0][0])
  add(
    group,
    new THREE.TorusGeometry(STACK.cups[0][1] * k * 1.45, 0.002 * k, 6, 14, Math.PI),
    metal,
    rBody(guardY),
    guardY,
    zBody,
    0,
    0,
    -Math.PI / 2
  )
  // A brace holds the bell tube to the body; the thumb hook is on the back.
  const braceY = bowY + 0.45 * (s.throatY - bowY)
  tube(group, [0, braceY, zBody], [0, braceY + 0.01, zBell], 0.003 * k, metal, 8)
  const thumbY = along(0.36)
  onTube(
    group,
    body,
    rBody(thumbY),
    thumbY,
    Math.PI,
    cylG(0.004 * k, 0.004 * k, 0.012 * k, 8),
    metal,
    0.005 * k
  )

  return { group, bowTube, zBody, rBody }
}

/** A folding saxophone stand: the bow in a padded cradle, the body tube against a padded rest, rubber-tipped legs. */
function saxStand(parent, sax, { lift, restY, legs, spread, phase }) {
  const { bowTube, zBody, rBody } = sax
  sax.group.updateMatrix()
  const inStand = (x, y, z) => v3(x, y, z).applyMatrix4(sax.group.matrix).toArray()
  // Two rubber rails under the bow, turned up at both ends so the bow cannot roll off.
  const railX = bowTube * 0.72
  const railY = lift + bowTube * (1 - Math.sqrt(1 - 0.72 ** 2)) - 0.005
  const reach = bowTube * 2.1
  const hub = [0, lift + 0.035, zBody - rBody(0.1) - 0.035]
  for (const side of [-1, 1]) {
    tube(parent, [side * railX, railY, -reach], [side * railX, railY, reach], 0.006, MAT.rubber, 10)
    for (const end of [-1, 1])
      tube(
        parent,
        [side * railX, railY, end * reach],
        [side * railX, railY + 0.025, end * (reach + 0.012)],
        0.005,
        MAT.rubber,
        10
      )
    tube(
      parent,
      [side * railX, railY, -reach * 0.8],
      [side * 0.012, hub[1], hub[2]],
      0.005,
      MAT.plastic
    )
  }
  // The post up the back to the padded rest, which follows the instrument's lean.
  const restBack = inStand(0, restY, zBody - rBody(restY) - 0.009)
  const post = [0, restBack[1] - 0.012, restBack[2] - 0.03]
  tube(parent, hub, post, 0.007, MAT.plastic)
  tube(parent, post, [0, restBack[1], restBack[2] - 0.004], 0.006, MAT.plastic)
  tube(
    parent,
    [-0.035, restBack[1], restBack[2]],
    [0.035, restBack[1], restBack[2]],
    0.009,
    MAT.rubber,
    12
  )
  add(parent, cylG(0.016, 0.016, 0.03, 14), MAT.plastic, ...hub)
  floorLegs(parent, hub, { legs, spread, phase, radius: 0.0065 })
}

function buildSax(root, spec, stand) {
  const model = new THREE.Group()
  root.add(model)
  const sax = saxophone(model, spec)
  sax.group.position.y = stand.lift
  sax.group.rotation.x = -stand.lean
  saxStand(model, sax, stand)
  centreFootprint(model)
}

const buildAltoSax = (root) =>
  buildSax(root, ALTO, {
    lift: 0.05,
    lean: 0.07,
    restY: 0.36,
    legs: 3,
    spread: 0.2,
    phase: -Math.PI / 2
  })
const buildTenorSax = (root) =>
  buildSax(root, TENOR, {
    lift: 0.05,
    lean: 0.07,
    restY: 0.43,
    legs: 3,
    spread: 0.23,
    phase: -Math.PI / 2
  })
const buildBariSax = (root) =>
  buildSax(root, BARI, {
    lift: 0.07,
    lean: 0.05,
    restY: 0.62,
    legs: 4,
    spread: 0.3,
    phase: Math.PI / 4
  })

/** A B-flat clarinet standing on its bell on a five-leg peg stand: black grenadilla, silver keys toward the audience. */
function buildClarinet(root) {
  const group = new THREE.Group()
  root.add(group)
  const rim = 0.04
  const at = (y) => rim + y
  // Bell, lower joint, upper joint, barrel and mouthpiece in one profile; the joints step in under their rings.
  add(
    group,
    lathe(
      [
        [0.0285, 0],
        [0.0335, 0.0015],
        [0.0336, 0.007],
        [0.031, 0.016],
        [0.0268, 0.03],
        [0.0222, 0.05],
        [0.0194, 0.07],
        [0.0178, 0.09],
        [0.017, 0.11],
        [0.0148, 0.113],
        [0.0146, 0.32],
        [0.014, 0.323],
        [0.0137, 0.535],
        [0.0156, 0.54],
        [0.0166, 0.565],
        [0.0157, 0.593],
        [0.0138, 0.597],
        [0.0133, 0.625],
        [0.0119, 0.645],
        [0.0088, 0.66],
        [0.0045, 0.666],
        [0, 0.667]
      ],
      24
    ),
    M.grenadilla,
    0,
    rim,
    0
  )
  const ring = (y0, y1, r) =>
    add(group, cylG(r, r, y1 - y0, 20), MAT.silver, 0, at((y0 + y1) / 2), 0)
  ring(0.102, 0.114, 0.0178)
  ring(0.313, 0.323, 0.0157)
  ring(0.527, 0.537, 0.015)
  ring(0.538, 0.543, 0.0162)
  ring(0.59, 0.595, 0.0162)
  ring(0.615, 0.631, 0.0143)
  // The reed under the ligature, on the back, following the mouthpiece's taper.
  add(group, boxG(0.0105, 0.062, 0.0016), MAT.maple, 0, at(0.632), -0.0118, 0.07)

  const upper = [0, 0]
  const lower = [0, 0]
  const key = MAT.silver
  // Ring keys round the six tone holes the fingers cover, three per joint, toward the audience.
  for (const y of [0.405, 0.43, 0.455])
    add(group, new THREE.TorusGeometry(0.0058, 0.0011, 6, 16), key, 0, at(y), 0.0146)
  for (const y of [0.2, 0.225, 0.25])
    add(group, new THREE.TorusGeometry(0.006, 0.0011, 6, 16), key, 0, at(y), 0.0154)
  // Trill keys on the right of the upper joint, the A and G-sharp keys at its top.
  for (const [i, y] of [0.472, 0.488, 0.504, 0.52].entries())
    onTube(
      group,
      upper,
      0.0137,
      at(y),
      0.95 + i * 0.06,
      cylG(0.0042, 0.0042, 0.0025, 12),
      key,
      0.0014
    )
  onTube(group, upper, 0.0137, at(0.512), -0.35, cylG(0.0045, 0.0045, 0.0025, 12), key, 0.0014)
  onTube(group, upper, 0.0137, at(0.524), 0.25, cylG(0.004, 0.004, 0.0025, 12), key, 0.0014)
  rodAlong(group, upper, [at(0.34), 0.0139], [at(0.525), 0.0137], -0.8, 0.0011, key, 0.0042)
  rodAlong(group, upper, [at(0.37), 0.0139], [at(0.515), 0.0137], 0.8, 0.0011, key, 0.0042)
  // Lower joint: the little-finger pads at the bottom and their long levers, two rods, the thumb rest behind.
  for (const [y, angle] of [
    [0.15, -0.6],
    [0.165, 0.55],
    [0.18, -0.65],
    [0.135, 0.62],
    [0.12, -0.45]
  ])
    onTube(group, lower, 0.0146, at(y), angle, cylG(0.008, 0.008, 0.003, 14), key, 0.0016)
  for (const side of [-1, 1]) {
    rodAlong(group, lower, [at(0.13), 0.0146], [at(0.31), 0.0146], side * 0.75, 0.0011, key, 0.0045)
    rodAlong(
      group,
      lower,
      [at(0.14), 0.0146],
      [at(0.215), 0.0146],
      side * 0.32,
      0.0012,
      key,
      0.0035
    )
  }
  onTube(
    group,
    lower,
    0.0146,
    at(0.282),
    Math.PI,
    smallBox(0.012, 0.004, 0.014, 0.0015),
    key,
    0.002
  )
  onTube(
    group,
    upper,
    0.0137,
    at(0.46),
    Math.PI,
    new THREE.TorusGeometry(0.0055, 0.001, 6, 14).rotateX(Math.PI / 2),
    key,
    0.0005
  )
  // Side keys down the right of both joints and the rod that carries them.
  for (const y of [0.37, 0.39])
    onTube(group, upper, 0.0139, at(y), 1.2, cylG(0.0048, 0.0048, 0.0025, 12), key, 0.0014)
  for (const y of [0.255, 0.28])
    onTube(group, lower, 0.0146, at(y), 1.05, cylG(0.0058, 0.0058, 0.0025, 12), key, 0.0014)
  rodAlong(group, lower, [at(0.235), 0.0146], [at(0.305), 0.0146], 1.4, 0.0012, key, 0.0045)
  rodAlong(group, upper, [at(0.355), 0.0139], [at(0.405), 0.0139], 1.45, 0.0012, key, 0.0042)

  // The stand: a cone the bell sits over, a hub, five short legs.
  add(group, cylG(0.009, 0.029, 0.1, 16), MAT.plastic, 0, rim + 0.035, 0)
  add(group, cylG(0.021, 0.024, 0.032, 16), MAT.plastic, 0, 0.016, 0)
  pegLegs(group, { legs: 5, spread: 0.12, hubY: 0.024 })
  centreFootprint(group)
}

/** A silver concert flute standing on a peg that fits into its foot joint, its keys toward the audience. */
function buildFlute(root) {
  const group = new THREE.Group()
  root.add(group)
  const foot = 0.062
  const at = (y) => foot + y
  const r = 0.0095
  const body = [0, 0]
  // Foot joint and body, the head joint narrowing a little to the crown.
  add(group, cylG(r, r, 0.475, 20), MAT.silver, 0, at(0.2375), 0)
  add(group, cylG(0.0089, r, 0.19, 20), MAT.silver, 0, at(0.57), 0)
  for (const y of [0.11, 0.475])
    add(group, cylG(0.0104, 0.0104, 0.009, 20), MAT.silver, 0, at(y), 0)
  add(group, cylG(0.0099, 0.0099, 0.012, 20), MAT.silver, 0, at(0.671), 0)
  add(group, cylG(0.0035, 0.0075, 0.007, 14), MAT.silver, 0, at(0.6805), 0)
  // The lip plate and its embouchure hole, a hand's width under the crown.
  add(group, smallBox(0.021, 0.034, 0.004, 0.0018), MAT.silver, 0, at(0.6), r + 0.0012)
  const hole = add(
    group,
    cylG(0.0052, 0.0052, 0.0012, 16),
    MAT.plastic,
    0,
    at(0.6),
    r + 0.0033,
    Math.PI / 2
  )
  hole.scale.x = 0.75

  // The keys: a row of cups toward the audience, the five under the fingers open-holed, on one long rod.
  const cups = [0.135, 0.165, 0.195, 0.232, 0.264, 0.298, 0.335, 0.368, 0.4]
  const open = [0.135, 0.165, 0.195, 0.335, 0.368]
  for (const y of cups) {
    add(group, cylG(0.0082, 0.0082, 0.004, 16), MAT.silver, 0, at(y), r + 0.0035, Math.PI / 2)
    add(group, boxG(0.0035, 0.003, 0.002), MAT.silver, 0.0082, at(y), r + 0.004)
    if (open.includes(y))
      add(group, cylG(0.0025, 0.0025, 0.0012, 10), MAT.plastic, 0, at(y), r + 0.0058, Math.PI / 2)
  }
  rodAlong(group, body, [at(0.125), r], [at(0.43), r], 0.78, 0.0017, MAT.silver, 0.0055)
  rodAlong(group, body, [at(0.28), r], [at(0.43), r], -0.95, 0.0015, MAT.silver, 0.005)
  // The foot joint's two keys turned toward the little finger, and the trill keys on the other side.
  for (const y of [0.045, 0.078])
    onTube(group, body, r, at(y), 0.95, cylG(0.0078, 0.0078, 0.004, 16), MAT.silver, 0.0025)
  rodAlong(group, body, [at(0.02), r], [at(0.1), r], 1.5, 0.0016, MAT.silver, 0.005)
  for (const y of [0.415, 0.44])
    onTube(group, body, r, at(y), -0.9, cylG(0.005, 0.005, 0.003, 12), MAT.silver, 0.002)
  onTube(group, body, r, at(0.385), Math.PI, cylG(0.006, 0.006, 0.003, 12), MAT.silver, 0.002)

  // The stand: a collar the foot joint rests on, the peg hidden inside it, three folding legs.
  add(group, cylG(0.011, 0.014, 0.05, 16), MAT.plastic, 0, foot - 0.025, 0)
  pegLegs(group, { legs: 3, spread: 0.1, hubY: 0.03 })
  centreFootprint(group)
}

/** An oboe on a three-leg peg stand: slimmer than the clarinet and narrowing to its reed, keys even on the bell. */
function buildOboe(root) {
  const group = new THREE.Group()
  root.add(group)
  const rim = 0.04
  const at = (y) => rim + y
  const lowerR = (y) => 0.0146 - ((y - 0.115) * 0.0015) / 0.215
  const topR = (y) => 0.0126 - ((y - 0.333) * 0.0037) / 0.242
  // The bell with its rounded lip, the lower joint, the top joint tapering up to the reed.
  add(
    group,
    lathe(
      [
        [0.0195, 0],
        [0.0238, 0.0012],
        [0.0262, 0.0045],
        [0.0268, 0.0095],
        [0.0258, 0.0155],
        [0.0232, 0.026],
        [0.0198, 0.045],
        [0.0173, 0.07],
        [0.0159, 0.095],
        [0.0153, 0.112],
        [0.0146, 0.115],
        [0.0131, 0.33],
        [0.0126, 0.333],
        [0.0089, 0.575],
        [0.0055, 0.578]
      ],
      24
    ),
    M.grenadilla,
    0,
    rim,
    0
  )
  const ring = (y0, y1, r) =>
    add(group, cylG(r, r, y1 - y0, 20), MAT.silver, 0, at((y0 + y1) / 2), 0)
  ring(0.106, 0.116, 0.0158)
  ring(0.324, 0.334, 0.0139)
  ring(0.567, 0.578, 0.0097)
  // The reed: cork, the coloured thread wrap, then the flat cane blade.
  add(group, cylG(0.0042, 0.0046, 0.012, 12), MAT.maple, 0, at(0.584), 0)
  add(group, cylG(0.0029, 0.0039, 0.028, 12), MAT.keyboardBody, 0, at(0.604), 0)
  const blade = add(group, cylG(0.0038, 0.0029, 0.026, 12), MAT.maple, 0, at(0.631), 0)
  blade.scale.z = 0.32

  const axis = [0, 0]
  const key = MAT.silver
  // Covered plates under the fingers, three per joint, and the half-hole plate at the top.
  for (const y of [0.44, 0.47, 0.5])
    onTube(group, axis, topR(y), at(y), 0, cylG(0.0052, 0.0052, 0.003, 14), key, 0.0018)
  onTube(
    group,
    axis,
    topR(0.527),
    at(0.527),
    0.15,
    smallBox(0.0075, 0.009, 0.0025, 0.001),
    key,
    0.0016
  )
  for (const y of [0.205, 0.235, 0.265])
    onTube(group, axis, lowerR(y), at(y), 0, cylG(0.0058, 0.0058, 0.003, 14), key, 0.0018)
  // Rods down both sides of both joints, and the octave keys near the top.
  for (const side of [-1, 1]) {
    rodAlong(
      group,
      axis,
      [at(0.345), topR(0.345)],
      [at(0.55), topR(0.55)],
      side * 0.85,
      0.001,
      key,
      0.0038
    )
    rodAlong(
      group,
      axis,
      [at(0.36), topR(0.36)],
      [at(0.52), topR(0.52)],
      side * 1.5,
      0.001,
      key,
      0.0035
    )
    rodAlong(
      group,
      axis,
      [at(0.125), lowerR(0.125)],
      [at(0.315), lowerR(0.315)],
      side * 0.8,
      0.0011,
      key,
      0.004
    )
    rodAlong(
      group,
      axis,
      [at(0.13), lowerR(0.13)],
      [at(0.3), lowerR(0.3)],
      side * 1.55,
      0.0011,
      key,
      0.0038
    )
  }
  for (const y of [0.535, 0.553])
    onTube(group, axis, topR(y), at(y), -1.3, cylG(0.0035, 0.0035, 0.0022, 10), key, 0.0015)
  for (const [i, y] of [0.48, 0.5, 0.52].entries())
    onTube(
      group,
      axis,
      topR(y),
      at(y),
      1.05 + i * 0.05,
      cylG(0.0034, 0.0034, 0.0022, 10),
      key,
      0.0015
    )
  // The little-finger keys at the foot of the lower joint, and the two low keys on the bell with their rod.
  for (const [y, angle] of [
    [0.145, -0.55],
    [0.165, 0.55],
    [0.18, -0.6]
  ])
    onTube(group, axis, lowerR(y), at(y), angle, cylG(0.0055, 0.0055, 0.003, 14), key, 0.0016)
  for (const y of [0.068, 0.09])
    onTube(
      group,
      axis,
      0.0185 - (y - 0.068) * 0.06,
      at(y),
      0.55,
      cylG(0.0062, 0.0062, 0.003, 14),
      key,
      0.0018
    )
  rodAlong(group, axis, [at(0.07), 0.019], [at(0.15), 0.0146], 0.95, 0.0011, key, 0.004)
  onTube(
    group,
    axis,
    lowerR(0.29),
    at(0.29),
    Math.PI,
    smallBox(0.011, 0.004, 0.013, 0.0015),
    key,
    0.002
  )

  // The stand: a slim cone into the bell, a hub, three short legs.
  add(group, cylG(0.006, 0.018, 0.09, 16), MAT.plastic, 0, rim + 0.03, 0)
  add(group, cylG(0.016, 0.019, 0.03, 16), MAT.plastic, 0, 0.015, 0)
  pegLegs(group, { legs: 3, spread: 0.11, hubY: 0.022 })
  centreFootprint(group)
}

/** A maple bassoon standing in the cup of its floor stand, the long joint in the stand's yoke, the crook out to the side. */
function buildBassoon(root) {
  const model = new THREE.Group()
  root.add(model)
  const bsn = new THREE.Group()
  model.add(bsn)
  const b = 0.05
  const boot = 0.5
  const wing = [-0.019, 0]
  const long = [0.02, 0]
  // The boot holds both bores in one oval block, a silver cap over its U-turn.
  add(bsn, cylG(0.028, 0.028, boot, 24), M.bassoon, 0, b + boot / 2, 0).scale.x = 1.4
  add(bsn, cylG(0.0295, 0.0295, 0.036, 24), MAT.silver, 0, b + 0.018, 0).scale.x = 1.4
  add(bsn, cylG(0.0292, 0.0292, 0.012, 24), MAT.silver, 0, b + boot - 0.014, 0).scale.x = 1.4
  // Wing joint and long joint side by side, the bell on top with its white ring.
  const wingTop = b + boot + 0.27
  const longTop = b + boot + 0.6
  add(bsn, cylG(0.0172, 0.0188, 0.27, 18), M.bassoon, wing[0], b + boot + 0.135, 0)
  add(bsn, cylG(0.0226, 0.0216, 0.6, 18), M.bassoon, long[0], b + boot + 0.3, 0)
  for (const [x, y, r] of [
    [wing[0], wingTop - 0.006, 0.0185],
    [long[0], longTop - 0.007, 0.0238],
    [long[0], b + boot + 0.008, 0.023]
  ]) {
    add(bsn, cylG(r, r, 0.013, 18), MAT.silver, x, y, 0)
  }
  add(
    bsn,
    lathe(
      [
        [0.0226, 0],
        [0.0232, 0.1],
        [0.0255, 0.17],
        [0.0295, 0.2],
        [0.0315, 0.205],
        [0.028, 0.208]
      ],
      20
    ),
    M.bassoon,
    long[0],
    longTop,
    0
  )
  add(
    bsn,
    lathe(
      [
        [0.0318, 0],
        [0.0345, 0.003],
        [0.0345, 0.022],
        [0.0332, 0.026],
        [0.026, 0.026],
        [0.0245, 0.018]
      ],
      20
    ),
    MAT.whitePlastic,
    long[0],
    longTop + 0.2,
    0
  )
  add(bsn, cylG(0.024, 0.024, 0.002, 16), MAT.plastic, long[0], longTop + 0.215, 0)

  // The crook: a thin silver S out of the wing joint, then the reed.
  const crook = bentTube(
    bsn,
    [
      [wing[0], wingTop - 0.01, 0],
      [wing[0], wingTop + 0.035, 0],
      [wing[0] - 0.006, wingTop + 0.075, 0.004],
      [wing[0] - 0.035, wingTop + 0.108, 0.012],
      [wing[0] - 0.085, wingTop + 0.122, 0.02],
      [wing[0] - 0.14, wingTop + 0.117, 0.026],
      [wing[0] - 0.185, wingTop + 0.1, 0.03]
    ],
    [0.0048, 0.0028],
    MAT.silver,
    { segments: 32, radial: 10 }
  )
  const reedAt = crook.getPointAt(1)
  const reedOut = crook.getTangentAt(1)
  const wrap = aim(add(bsn, cylG(0.0042, 0.0034, 0.024, 12), MAT.plastic), reedOut)
  wrap.position.copy(reedAt).addScaledVector(reedOut, 0.01)
  const blade = aim(add(bsn, cylG(0.0068, 0.0042, 0.028, 12), MAT.maple), reedOut)
  blade.position.copy(reedAt).addScaledVector(reedOut, 0.034)
  blade.scale.z = 0.3

  // Open finger holes on the wing joint and the boot, silver keys and rods on the long joint and the boot.
  const hole = (centre, bodyR, y, angle) =>
    onTube(bsn, centre, bodyR, y, angle, cylG(0.0034, 0.0034, 0.001, 10), MAT.plastic, 0.0002)
  for (const y of [0.64, 0.675, 0.71]) hole(wing, 0.0181, b + y, -0.35)
  for (const y of [0.29, 0.325, 0.36]) hole([0.012, 0], 0.028, b + y, 0.15)
  for (const [y, angle] of [
    [0.2, 0.3],
    [0.235, -0.45],
    [0.42, 0.55],
    [0.445, -0.2]
  ])
    onTube(bsn, [0, 0], 0.031, b + y, angle, cylG(0.0075, 0.0075, 0.003, 14), MAT.silver, 0.0016)
  for (const [y, angle] of [
    [1.0, 0.2],
    [1.035, 0.55],
    [1.065, -0.1]
  ])
    onTube(bsn, long, 0.022, b + y, angle, cylG(0.0085, 0.0085, 0.003, 14), MAT.silver, 0.0016)
  for (const angle of [-0.15, 0.4])
    rodAlong(bsn, long, [b + 0.56, 0.0225], [b + 1.06, 0.0219], angle, 0.0016, MAT.silver, 0.006)
  rodAlong(bsn, [0, 0], [b + 0.15, 0.031], [b + 0.46, 0.031], 0.55, 0.0016, MAT.silver, 0.005)
  rodAlong(bsn, [0, 0], [b + 0.17, 0.031], [b + 0.44, 0.031], -0.6, 0.0016, MAT.silver, 0.005)
  // The thumb keys on the back of the boot and the long joint.
  for (const [y, x] of [
    [0.43, -0.012],
    [0.455, 0.004],
    [0.48, 0.016],
    [0.6, 0.02]
  ])
    add(bsn, smallBox(0.009, 0.022, 0.005, 0.002), MAT.silver, x, b + y, -0.03)
  // More keywork where the audience sees it: big pads on the boot, a rod and keys up the long joint and the wing.
  for (const y of [0.13, 0.37])
    onTube(bsn, [0, 0], 0.037, b + y, 1.2, cylG(0.008, 0.008, 0.003, 14), MAT.silver, 0.0016)
  rodAlong(bsn, long, [b + 0.62, 0.0218], [b + 1.06, 0.0225], 1.05, 0.0016, MAT.silver, 0.006)
  for (const y of [0.98, 1.05])
    onTube(bsn, long, 0.0224, b + y, 0.95, cylG(0.0065, 0.0065, 0.003, 12), MAT.silver, 0.0016)
  rodAlong(bsn, wing, [b + 0.56, 0.0174], [b + 0.76, 0.0186], -0.95, 0.0014, MAT.silver, 0.005)
  for (const y of [0.6, 0.74])
    onTube(bsn, wing, 0.018, b + y, -0.95, cylG(0.0055, 0.0055, 0.003, 12), MAT.silver, 0.0016)
  bsn.rotation.x = -0.035

  // The stand: three legs, a cup under the boot, a post up the back to a padded yoke round the long joint.
  const hub = [0, 0.11, -0.085]
  floorLegs(model, hub, { legs: 3, spread: 0.24, phase: -Math.PI / 2 })
  add(model, cylG(0.018, 0.018, 0.04, 14), MAT.plastic, ...hub)
  tube(model, [0, 0.11, -0.085], [0, 0.96, -0.11], 0.0095, MAT.plastic, 12)
  add(model, cylG(0.052, 0.048, 0.02, 24), MAT.plastic, 0, b - 0.006, 0).scale.x = 1.3
  tube(model, [0, b - 0.006, -0.03], [0, 0.11, -0.085], 0.007, MAT.plastic)
  const yokeY = 0.93
  const yokeZ = -yokeY * Math.tan(0.035)
  add(
    model,
    new THREE.TorusGeometry(0.03, 0.006, 8, 14, Math.PI),
    MAT.rubber,
    long[0],
    yokeY,
    yokeZ,
    Math.PI / 2
  )
  tube(model, [long[0], yokeY, yokeZ - 0.03], [0, yokeY + 0.02, -0.108], 0.006, MAT.plastic)
  centreFootprint(model)
}

/** A double horn standing on its bell on a floor stand: the wrap upright above the bell, rotary valves inside it. */
function buildHorn(root) {
  const model = new THREE.Group()
  root.add(model)
  const rim = 0.16
  const bellLength = 0.3
  const throatY = rim + bellLength
  add(model, bellGeometry(0.152, 0.013, bellLength), MAT.brass, 0, rim, 0)
  add(model, new THREE.TorusGeometry(0.152, 0.003, 6, 48), MAT.brass, 0, rim, 0, Math.PI / 2)
  // The wrap: three turns of tubing standing over the bell, a little in front of its axis.
  const cy = 0.655
  const cz = 0.03
  for (const [R, r, dz] of [
    [0.158, 0.0074, -0.013],
    [0.143, 0.0071, 0],
    [0.128, 0.0068, 0.013]
  ]) {
    add(model, new THREE.TorusGeometry(R, r, 8, 56), MAT.brass, 0, cy, cz + dz)
  }
  // The bell's tail rises out of the flare and turns into the outer turn.
  const join = -Math.PI / 3
  bentTube(
    model,
    [
      [0, throatY - 0.02, 0],
      [0.008, throatY + 0.02, 0.005],
      [0.035, throatY + 0.048, 0.011],
      [0.158 * Math.cos(join), cy + 0.158 * Math.sin(join), cz - 0.013]
    ],
    [0.0132, 0.0075],
    MAT.brass,
    { segments: 16, radial: 12 }
  )

  // Four rotary valves inside the wrap, the levers in front. Each slide runs out at its own length and angle,
  // fanning out, so the block does not read as a radiator.
  const valveX = -0.068
  const valves = [0.585, 0.625, 0.665, 0.705]
  const slides = [
    [0.11, Math.PI + 0.22],
    [0.085, Math.PI + 0.06],
    [0.12, Math.PI - 0.1],
    [0.09, Math.PI - 0.26]
  ]
  valves.forEach((y, i) => {
    add(model, cylG(0.0165, 0.0165, 0.05, 18), MAT.brass, valveX, y, cz + 0.004, Math.PI / 2)
    add(model, cylG(0.0185, 0.0185, 0.005, 18), MAT.brass, valveX, y, cz + 0.031, Math.PI / 2)
    const [length, angle] = slides[i]
    const slide = new THREE.Group()
    slide.position.set(valveX, y, cz + 0.02)
    slide.rotation.z = angle - Math.PI
    model.add(slide)
    for (const dy of [-0.0095, 0.0095])
      tube(slide, [-0.012, dy, 0], [-length, dy, 0], 0.0052, MAT.brass, 10)
    uBend(slide, -length, 0, 0, 0.019, 0.0052, MAT.brass, Math.PI)
  })
  valves.slice(0, 3).forEach((y, i) => {
    tube(
      model,
      [valveX + 0.012, y, cz + 0.03],
      [valveX + 0.045, y + 0.004, cz + 0.045],
      0.0022,
      MAT.brass
    )
    add(
      model,
      smallBox(0.012, 0.016, 0.004, 0.0015),
      MAT.brass,
      valveX + 0.05 + i * 0.002,
      y + 0.005,
      cz + 0.047
    )
  })
  // The leadpipe from the first valve down and out to the mouthpiece.
  const lead = bentTube(
    model,
    [
      [valveX, valves[0] - 0.012, cz + 0.012],
      [valveX - 0.02, valves[0] - 0.05, cz + 0.03],
      [valveX - 0.07, valves[0] - 0.075, cz + 0.045],
      [valveX - 0.13, valves[0] - 0.085, cz + 0.05],
      [valveX - 0.175, valves[0] - 0.087, cz + 0.05]
    ],
    [0.0068, 0.0046],
    MAT.brass,
    { segments: 20, radial: 10 }
  )
  const mouthAt = lead.getPointAt(1)
  const mouthOut = lead.getTangentAt(1)
  aim(add(model, cylG(0.006, 0.0045, 0.04, 12), MAT.chrome), mouthOut)
    .position.copy(mouthAt)
    .addScaledVector(mouthOut, 0.018)
  aim(add(model, cylG(0.0115, 0.0065, 0.022, 16), MAT.chrome), mouthOut)
    .position.copy(mouthAt)
    .addScaledVector(mouthOut, 0.046)

  // The stand: three legs, a post up into the bell, a padded cone the bell rests on.
  const hub = [0, 0.1, 0]
  floorLegs(model, hub, { legs: 3, spread: 0.23, phase: Math.PI / 2 })
  add(model, cylG(0.016, 0.016, 0.04, 14), MAT.plastic, ...hub)
  add(model, cylG(0.018, 0.045, 0.16, 20), MAT.rubber, 0, 0.21, 0)
  centreFootprint(model)
}

/**
 * A front-action tuba standing bell up in its floor cradle, its tubing turned to the audience: the bell branch on the
 * right, the bottom bow, the back branch and the main slide on the left, the four pistons in front with their slides.
 */
function buildTuba(root) {
  const model = new THREE.Group()
  root.add(model)
  const bellX = 0.075
  const rimY = 0.97
  const throatY = 0.6
  const throatR = 0.064
  add(model, bellGeometry(0.205, throatR, rimY - throatY), MAT.brass, bellX, rimY, 0, Math.PI)
  add(model, new THREE.TorusGeometry(0.205, 0.005, 6, 60), MAT.brass, bellX, rimY, 0, Math.PI / 2)

  // One bore from the last valve to the bell: round the main slide, down the back branch, round the bottom bow, up.
  const bowR = 0.1
  const bowX = bellX - bowR
  const backX = bellX - 2 * bowR
  const bowY = 0.22
  const slide = { x: backX - 0.04, y: 0.64, r: 0.04 }
  const valveZ = 0.085
  // First to fourth valve, right to left: the leadpipe enters the first, the bore leaves the fourth.
  const valves = [0.035, -0.01, -0.055, -0.1]
  const path = [
    [valves[3], 0.49, valveZ],
    [valves[3] - 0.03, 0.488, valveZ - 0.004],
    [backX - 0.06, 0.485, 0.045],
    [slide.x - slide.r, 0.505, 0.008],
    [slide.x - slide.r, 0.56, 0]
  ]
  for (let i = 0; i <= 6; i++) {
    const a = Math.PI - (i * Math.PI) / 6
    path.push([slide.x + Math.cos(a) * slide.r, slide.y + Math.sin(a) * slide.r, 0])
  }
  path.push([backX, 0.56, 0], [backX, 0.4, 0], [backX, bowY + 0.04, 0])
  for (let i = 0; i <= 6; i++) {
    const a = Math.PI + (i * Math.PI) / 6
    path.push([bowX + Math.cos(a) * bowR, bowY + Math.sin(a) * bowR, 0])
  }
  path.push([bellX, bowY + 0.04, 0], [bellX, 0.42, 0], [bellX, throatY, 0])
  bentTube(model, path, [0.012, throatR], MAT.brass, { segments: 96, radial: 16 })

  // The pistons, their pearl buttons on top, their slides hanging below at four different lengths.
  const slideLengths = [0.09, 0.05, 0.13, 0.165]
  valves.forEach((x, i) => {
    add(model, cylG(0.017, 0.017, 0.15, 16), MAT.brass, x, 0.49, valveZ)
    for (const y of [0.413, 0.567])
      add(model, cylG(0.0195, 0.0195, 0.01, 16), MAT.brass, x, y, valveZ)
    add(model, cylG(0.003, 0.003, 0.04, 8), MAT.chrome, x, 0.59, valveZ)
    add(model, cylG(0.011, 0.011, 0.006, 16), MAT.whitePlastic, x, 0.612, valveZ)
    const bottom = 0.408 - slideLengths[i]
    for (const dx of [-0.01, 0.01])
      tube(model, [x + dx, 0.41, valveZ], [x + dx, bottom, valveZ], 0.0062, MAT.brass, 10)
    uBend(model, x, bottom, valveZ, 0.02, 0.0062, MAT.brass, -Math.PI / 2)
  })
  // Braces from the valve block back to both branches.
  tube(
    model,
    [valves[0] + 0.012, 0.44, valveZ - 0.01],
    [bellX - 0.02, 0.44, 0.04],
    0.003,
    MAT.brass
  )
  tube(
    model,
    [valves[3] - 0.012, 0.44, valveZ - 0.01],
    [backX + 0.012, 0.44, 0.02],
    0.003,
    MAT.brass
  )

  // The leadpipe rises from the first valve in front of the bell branch, then turns back to the mouthpiece.
  const lead = bentTube(
    model,
    [
      [valves[0], 0.53, valveZ],
      [valves[0] + 0.028, 0.545, valveZ + 0.004],
      [0.072, 0.6, 0.092],
      [0.05, 0.665, 0.085],
      [0, 0.715, 0.04],
      [-0.02, 0.74, -0.04],
      [-0.024, 0.75, -0.11]
    ],
    [0.0085, 0.0068],
    MAT.brass,
    { segments: 30, radial: 10 }
  )
  const mouthAt = lead.getPointAt(1)
  const mouthOut = lead.getTangentAt(1)
  aim(add(model, cylG(0.009, 0.007, 0.05, 12), MAT.chrome), mouthOut)
    .position.copy(mouthAt)
    .addScaledVector(mouthOut, 0.022)
  aim(add(model, cylG(0.021, 0.01, 0.03, 18), MAT.chrome), mouthOut)
    .position.copy(mouthAt)
    .addScaledVector(mouthOut, 0.058)

  // The stand: two rubber rails the bottom bow sits on, three low legs, a post up the back to a pad behind the bell branch.
  const bowTube = 0.045
  const railZ = 0.035
  const railY = bowY - bowR - Math.sqrt(bowTube ** 2 - railZ ** 2) - 0.009
  const hub = [bowX, 0.06, -0.075]
  for (const side of [-1, 1]) {
    tube(
      model,
      [bowX - 0.085, railY, side * railZ],
      [bowX + 0.085, railY, side * railZ],
      0.009,
      MAT.rubber,
      12
    )
    for (const end of [-1, 1])
      tube(
        model,
        [bowX + end * 0.085, railY, side * railZ],
        [bowX + end * 0.1, railY + 0.03, side * railZ],
        0.008,
        MAT.rubber,
        12
      )
    tube(model, [bowX, railY, side * railZ], hub, 0.006, MAT.plastic)
  }
  add(model, cylG(0.018, 0.018, 0.04, 14), MAT.plastic, ...hub)
  floorLegs(model, hub, { legs: 3, spread: 0.26, phase: Math.PI / 2 })
  tube(model, hub, [bellX, 0.42, -0.085], 0.009, MAT.plastic, 12)
  tube(model, [bellX - 0.045, 0.42, -0.07], [bellX + 0.045, 0.42, -0.07], 0.011, MAT.rubber, 12)
  centreFootprint(model)
}

/** A straight mic stand on a round base with a vocal mic, and a tray of harmonicas clamped to it on the player's side. */
function buildHarmonica(root) {
  // The player stands upstage of it: drawn facing +z, then turned round.
  const inner = facingUpstage(root)
  add(inner, cylG(0.135, 0.145, 0.018, 36), MAT.plastic, 0, 0.009, 0)
  add(inner, cylG(0.035, 0.11, 0.022, 36), MAT.plastic, 0, 0.029, 0)
  tube(inner, [0, 0.03, 0], [0, 0.94, 0], 0.012, MAT.plastic, 14)
  add(inner, cylG(0.017, 0.017, 0.045, 14), MAT.plastic, 0, 0.95, 0)
  tube(inner, [0, 0.95, 0], [0, 1.45, 0], 0.0085, MAT.chrome, 12)
  add(inner, cylG(0.011, 0.011, 0.032, 12), MAT.plastic, 0, 1.462, 0.01, 1.32)
  mic(inner, [0, 1.455, 0.012], new THREE.Vector3(0, 0.25, 1))

  // The tray on a clamp at waist height, eight harmonicas in it standing proud of its low rims: chrome covers on
  // black, red and wooden combs.
  add(inner, cylG(0.018, 0.018, 0.045, 16), MAT.chrome, 0, 1.02, 0)
  add(inner, boxG(0.022, 0.012, 0.08), MAT.chrome, 0, 1.012, 0.05)
  const tray = new THREE.Group()
  tray.position.set(0, 1.012, 0.16)
  tray.rotation.x = 0.05
  inner.add(tray)
  const [w, d] = [0.29, 0.15]
  add(tray, boxG(w, 0.006, d), MAT.plastic, 0, 0, 0)
  for (const side of [-1, 1]) {
    add(tray, boxG(w, 0.012, 0.005), MAT.plastic, 0, 0.009, side * (d / 2 - 0.0025))
    add(tray, boxG(0.005, 0.012, d), MAT.plastic, side * (w / 2 - 0.0025), 0.009, 0)
  }
  const combs = [
    MAT.plastic,
    MAT.keyboardBody,
    MAT.maple,
    MAT.plastic,
    MAT.keyboardBody,
    MAT.maple,
    MAT.plastic,
    MAT.keyboardBody
  ]
  combs.forEach((comb, i) => {
    const x = (i % 2 ? 1 : -1) * 0.068
    const z = (Math.floor(i / 2) - 1.5) * 0.033
    add(tray, boxG(0.096, 0.01, 0.026), comb, x, 0.013, z)
    for (const y of [0.0055, 0.0205])
      add(tray, smallBox(0.102, 0.005, 0.029, 0.0018), MAT.chrome, x, y, z)
  })
  centreFootprint(inner)
}

function buildBrass(root) {
  const group = new THREE.Group()
  root.add(group)
  trumpetOnStand(group, -0.19)
  tromboneOnStand(group, 0.07)
  centreFootprint(group)
}

/** A trumpet standing on its bell on a peg stand, side on to the audience, its valves along x. */
function trumpetOnStand(parent, x) {
  const rim = 0.035
  const r = 0.0058
  // Heights along the instrument from the bell rim, a real trumpet's drawn 7 % shorter.
  const at = (u) => rim + u * 0.93
  add(parent, bellGeometry(0.061, r, at(0.2) - rim), MAT.brass, x, rim, 0)
  add(parent, new THREE.TorusGeometry(0.061, 0.0018, 6, 36), MAT.brass, x, rim, 0, Math.PI / 2)
  // Bell tail, rear bow, valve section, tuning slide, leadpipe: one loop of tubing.
  tube(parent, [x, at(0.2), 0], [x, at(0.4), 0], r, MAT.brass, 10)
  uBend(parent, x + 0.016, at(0.4), 0, 0.032, r, MAT.brass, Math.PI / 2)
  tube(parent, [x + 0.032, at(0.4), 0], [x + 0.032, at(0.11), 0], r, MAT.brass, 10)
  uBend(parent, x + 0.049, at(0.11), 0, 0.034, r, MAT.brass, -Math.PI / 2)
  tube(parent, [x + 0.066, at(0.11), 0], [x + 0.066, at(0.43), 0], r * 0.9, MAT.brass, 10)
  add(parent, cylG(0.0068, 0.0068, 0.03, 12), MAT.brass, x + 0.066, at(0.425), 0)
  add(parent, cylG(0.006, 0.0045, 0.05, 12), MAT.chrome, x + 0.066, at(0.465), 0)
  add(parent, cylG(0.013, 0.006, 0.025, 16), MAT.chrome, x + 0.066, at(0.502), 0)
  add(
    parent,
    new THREE.TorusGeometry(0.0125, 0.0025, 6, 18),
    MAT.chrome,
    x + 0.066,
    at(0.515),
    0,
    Math.PI / 2
  )
  tube(parent, [x, at(0.39), 0], [x + 0.066, at(0.39), 0], 0.0022, MAT.brass)

  for (const u of [0.255, 0.28, 0.305]) {
    add(parent, cylG(0.0085, 0.0085, 0.107, 16), MAT.brass, x + 0.031, at(u), 0, 0, 0, Math.PI / 2)
    for (const end of [-0.024, 0.087])
      add(parent, cylG(0.0098, 0.0098, 0.007, 16), MAT.brass, x + end, at(u), 0, 0, 0, Math.PI / 2)
    add(parent, cylG(0.002, 0.002, 0.02, 8), MAT.brass, x + 0.1, at(u), 0, 0, 0, Math.PI / 2)
    add(parent, cylG(0.0085, 0.0085, 0.005, 16), MAT.brass, x + 0.112, at(u), 0, 0, 0, Math.PI / 2)
    add(
      parent,
      cylG(0.0065, 0.0065, 0.0015, 16),
      MAT.whitePlastic,
      x + 0.1148,
      at(u),
      0,
      0,
      0,
      Math.PI / 2
    )
  }
  // First and third valve slides, set back from the main loop.
  for (const [from, to] of [
    [0.255, 0.205],
    [0.305, 0.37]
  ]) {
    for (const dx of [0.012, 0.046]) {
      tube(parent, [x + dx, at(from), 0], [x + dx, at(from), -0.016], r * 0.8, MAT.brass)
      tube(parent, [x + dx, at(from), -0.016], [x + dx, at(to), -0.016], r * 0.8, MAT.brass, 10)
    }
    uBend(
      parent,
      x + 0.029,
      at(to),
      -0.016,
      0.034,
      r * 0.8,
      MAT.brass,
      to > from ? Math.PI / 2 : -Math.PI / 2
    )
  }

  // The stand: a cone the bell sits over, on five short legs, one aimed at the trombone to keep the pair under 0.6 m wide.
  add(parent, cylG(0.006, 0.034, 0.08, 16), MAT.plastic, x, rim + 0.04, 0)
  add(parent, cylG(0.016, 0.016, 0.03, 16), MAT.plastic, x, 0.03, 0)
  for (let i = 0; i < 5; i++) {
    const angle = (i * Math.PI * 2) / 5
    const tip = [x + Math.cos(angle) * 0.11, 0.009, Math.sin(angle) * 0.11]
    tube(parent, [x, 0.03, 0], tip, 0.0045, MAT.plastic)
    add(parent, cylG(0.009, 0.009, 0.014, 10), MAT.rubber, tip[0], 0.007, tip[2])
  }
}

/** A trombone standing on its bell, its slide down into a cup on the stand's base. */
function tromboneOnStand(parent, x) {
  const rim = 0.135
  const r = 0.0072
  const left = x + 0.125
  const right = x + 0.215
  const middle = (left + right) / 2
  add(parent, bellGeometry(0.108, 0.0115, 0.32), MAT.brass, x, rim, 0)
  add(parent, new THREE.TorusGeometry(0.108, 0.0022, 6, 48), MAT.brass, x, rim, 0, Math.PI / 2)
  tube(parent, [x, rim + 0.32, 0], [x, 0.985, 0], 0.0105, MAT.brass, 12)
  uBend(parent, x + 0.0625, 0.985, 0, 0.125, 0.0085, MAT.brass, Math.PI / 2)
  tube(parent, [left, 0.985, 0], [left, 0.8, 0], 0.0085, MAT.brass, 12)
  add(parent, cylG(0.012, 0.012, 0.03, 14), MAT.brass, left, 0.8, 0)
  tube(parent, [x, 0.82, 0], [left, 0.82, 0], 0.003, MAT.brass)
  // Hand slide: inner tubes out of the lock, outer tubes down to the crook.
  for (const sx of [left, right]) {
    tube(parent, [sx, 0.8, 0], [sx, 0.72, 0], r * 0.82, MAT.brass, 12)
    tube(parent, [sx, 0.72, 0], [sx, 0.085, 0], r, MAT.brass, 12)
    add(parent, cylG(r * 1.35, r * 1.35, 0.012, 12), MAT.brass, sx, 0.72, 0)
  }
  uBend(parent, middle, 0.085, 0, right - left, r, MAT.brass, -Math.PI / 2)
  add(
    parent,
    cylG(0.011, 0.011, 0.014, 12),
    MAT.rubber,
    middle,
    0.085 - (right - left) / 2 - r,
    0,
    Math.PI / 2
  )
  tube(parent, [left, 0.66, 0], [right, 0.66, 0], 0.004, MAT.brass)
  tube(parent, [left, 0.77, 0], [right, 0.77, 0], 0.003, MAT.brass)
  add(parent, cylG(0.0065, 0.0055, 0.05, 12), MAT.chrome, right, 0.825, 0)
  add(parent, cylG(0.0135, 0.006, 0.03, 16), MAT.chrome, right, 0.864, 0)
  add(
    parent,
    new THREE.TorusGeometry(0.013, 0.0026, 6, 18),
    MAT.chrome,
    right,
    0.879,
    0,
    Math.PI / 2
  )

  // The stand: three legs, a cone inside the bell, a cup under the slide's crook.
  add(parent, cylG(0.012, 0.034, 0.22, 16), MAT.plastic, x, 0.2, 0)
  add(parent, cylG(0.018, 0.018, 0.05, 16), MAT.plastic, x, 0.065, 0)
  for (let i = 0; i < 3; i++) {
    const angle = Math.PI / 2 + (i * Math.PI * 2) / 3
    const tip = [x + Math.cos(angle) * 0.19, 0.01, Math.sin(angle) * 0.19]
    tube(parent, [x, 0.06, 0], tip, 0.0065, MAT.plastic)
    add(parent, cylG(0.012, 0.012, 0.018, 10), MAT.rubber, tip[0], 0.009, tip[2])
  }
  tube(parent, [x, 0.05, 0], [middle, 0.03, 0], 0.006, MAT.plastic)
  add(
    parent,
    new THREE.CylinderGeometry(0.03, 0.026, 0.04, 20, 1, true),
    MAT.plastic,
    middle,
    0.045,
    0
  )
}

/** None of this family's models takes the element's colour. */
export const COLOURED = []

export const BUILDERS = {
  brass: buildBrass,
  trumpet: buildTrumpet,
  trombone: buildTrombone,
  saxophone_alto: buildAltoSax,
  saxophone_tenor: buildTenorSax,
  saxophone_baritone: buildBariSax,
  clarinet: buildClarinet,
  flute: buildFlute,
  oboe: buildOboe,
  bassoon: buildBassoon,
  french_horn: buildHorn,
  tuba: buildTuba,
  harmonica: buildHarmonica
}
