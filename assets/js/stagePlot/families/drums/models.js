// Drums: four kits and the pieces a band adds to or swaps on a kit. Every kit is laid out
// right-handed for a drummer sitting upstage (-z) and facing the audience: their right hand is at
// -x (floor toms, ride), their left at +x (hi-hat, snare side).
import * as THREE from 'three'
import {
  add,
  bar,
  boxG,
  centreFootprint,
  cylG,
  cymbalGeometry,
  drum,
  facingUpstage,
  fixedEnds,
  rboxG,
  throne,
  tripod,
  tube
} from '../../geometry.js'
import { lazyRecord } from '../../lazyRecord.js'
import { finishMaterial, MAT, std } from '../../materials.js'
import { modelValues } from '../../properties.js'
import { canvasTexture, circle } from '../../textures.js'
import { choicesIn } from '../../variants.js'
import { VARIANTS } from './catalogue.js'

const TAU = Math.PI * 2
const INCH = 0.0254

/** A radius in metres from a diameter in inches (#1537). */
const radiusOf = (inches) => (inches * INCH) / 2

/** A drum's radius and depth in metres from its sizes, named as drumSize() in PHP names them. */
function shellSize(values, part = null) {
  const prefix = part ? `${part}_` : ''

  return { r: radiusOf(values[`${prefix}diameter`]), depth: values[`${prefix}depth`] * INCH }
}

/** A shell in its « Finition », or the burgundy of every piece without one. */
const shellOf = (values) => finishMaterial(values.finish) ?? MAT.shell

const TEX = lazyRecord({
  // A generic patterned rug: border band, field, one medallion. The rug most drummers end up with.
  rug: () =>
    canvasTexture(512, 464, (ctx, w, h) => {
      const diamond = (x, y, rx, ry, fill) => {
        ctx.fillStyle = fill
        ctx.beginPath()
        ctx.moveTo(x, y - ry)
        ctx.lineTo(x + rx, y)
        ctx.lineTo(x, y + ry)
        ctx.lineTo(x - rx, y)
        ctx.closePath()
        ctx.fill()
      }
      ctx.fillStyle = '#1f2b45'
      ctx.fillRect(0, 0, w, h)
      ctx.fillStyle = '#7a1e24'
      ctx.fillRect(40, 40, w - 80, h - 80)
      ctx.strokeStyle = '#d8c7a0'
      ctx.lineWidth = 3
      ctx.strokeRect(10, 10, w - 20, h - 20)
      ctx.strokeRect(36, 36, w - 72, h - 72)
      ctx.lineWidth = 2
      ctx.strokeRect(50, 50, w - 100, h - 100)
      // Small motifs round the border band.
      for (let x = 30; x < w - 20; x += 28)
        for (const y of [23, h - 23]) diamond(x, y, 6, 6, '#c98f3e')
      for (let y = 52; y < h - 40; y += 28)
        for (const x of [23, w - 23]) diamond(x, y, 6, 6, '#c98f3e')
      // The medallion and its corner quarters.
      diamond(w / 2, h / 2, 150, 120, '#1f2b45')
      diamond(w / 2, h / 2, 132, 104, '#d8c7a0')
      diamond(w / 2, h / 2, 122, 95, '#9c2f2a')
      diamond(w / 2, h / 2, 62, 48, '#1f2b45')
      diamond(w / 2, h / 2, 26, 20, '#d8c7a0')
      for (const [x, y] of [
        [50, 50],
        [w - 50, 50],
        [50, h - 50],
        [w - 50, h - 50]
      ])
        diamond(x, y, 70, 56, '#1f2b45')
      for (const [x, y] of [
        [50, 50],
        [w - 50, 50],
        [50, h - 50],
        [w - 50, h - 50]
      ])
        diamond(x, y, 40, 32, '#9c2f2a')
      // Scattered field motifs, the same every time.
      for (const [x, y] of [
        [120, 150],
        [392, 150],
        [120, 314],
        [392, 314],
        [256, 80],
        [256, 384],
        [92, 232],
        [420, 232]
      ]) {
        diamond(x, y, 12, 12, '#d8c7a0')
        diamond(x, y, 5, 5, '#1f2b45')
      }
    }),

  // A mesh head reads as a dark woven grey, not as a white skin.
  mesh: () =>
    canvasTexture(
      64,
      64,
      (ctx, w, h) => {
        ctx.fillStyle = '#62666f'
        ctx.fillRect(0, 0, w, h)
        ctx.fillStyle = 'rgba(255, 255, 255, 0.12)'
        for (let i = 0; i < w; i += 4) {
          ctx.fillRect(i, 0, 1, h)
          ctx.fillRect(0, i, w, 1)
        }
      },
      { repeat: [4, 4] }
    ),

  // The e-kit module's face, the drummer's side: screen, a big dial, buttons.
  module: () =>
    canvasTexture(256, 160, (ctx, w, h) => {
      ctx.fillStyle = '#1d1e22'
      ctx.fillRect(0, 0, w, h)
      ctx.fillStyle = '#2f8fb8'
      ctx.fillRect(18, 20, 120, 52)
      ctx.fillStyle = 'rgba(255, 255, 255, 0.75)'
      ctx.fillRect(28, 32, 70, 8)
      ctx.fillRect(28, 50, 96, 6)
      ctx.fillStyle = '#c9cdd3'
      circle(ctx, 196, 50, 30)
      ctx.fillStyle = '#1d1e22'
      circle(ctx, 196, 50, 24)
      ctx.fillStyle = '#c9cdd3'
      circle(ctx, 196, 50, 20)
      for (let i = 0; i < 6; i++) {
        ctx.fillStyle = i === 0 ? '#e6782f' : '#5b5f68'
        ctx.fillRect(18 + i * 38, 104, 28, 18)
      }
      for (let i = 0; i < 4; i++) {
        ctx.fillStyle = '#c9cdd3'
        circle(ctx, 30 + i * 32, 140, 7)
      }
    }),

  // A multi-pad's screen and knobs, along its far edge.
  padStrip: () =>
    canvasTexture(256, 32, (ctx, w, h) => {
      ctx.fillStyle = '#16171a'
      ctx.fillRect(0, 0, w, h)
      ctx.fillStyle = '#3f9fd0'
      ctx.fillRect(98, 7, 60, 18)
      ctx.fillStyle = '#c9cdd3'
      for (const x of [24, 50, 186, 212, 236]) circle(ctx, x, 16, 6)
      ctx.fillStyle = '#e6782f'
      ctx.fillRect(70, 10, 14, 12)
    }),

  // Clear acrylic: a faint tint, a brighter rim and two glare streaks, all in the alpha.
  acrylic: () =>
    canvasTexture(128, 256, (ctx, w, h) => {
      ctx.fillStyle = 'rgba(205, 226, 238, 0.16)'
      ctx.fillRect(0, 0, w, h)
      ctx.fillStyle = 'rgba(255, 255, 255, 0.26)'
      for (const [offset, width] of [
        [30, 16],
        [62, 6]
      ]) {
        ctx.beginPath()
        ctx.moveTo(offset, h)
        ctx.lineTo(offset + width, h)
        ctx.lineTo(offset + width + 60, 0)
        ctx.lineTo(offset + 60, 0)
        ctx.closePath()
        ctx.fill()
      }
      ctx.strokeStyle = 'rgba(210, 232, 245, 0.5)'
      ctx.lineWidth = 4
      ctx.strokeRect(2, 2, w - 4, h - 4)
    })
})

const M = lazyRecord({
  rug: () => std('#ffffff', 0.95, 0, { map: TEX.rug }),
  mesh: () => std('#ffffff', 0.85, 0, { map: TEX.mesh }),
  module: () => std('#ffffff', 0.5, 0, { map: TEX.module }),
  padStrip: () => std('#ffffff', 0.5, 0, { map: TEX.padStrip }),
  // Rubber cymbal pads are seen from below in the front view, so both faces are drawn, like MAT.brass.
  padRubber: () => std('#1c1d21', 0.85, 0, { side: THREE.DoubleSide }),
  pads: () => std('#6a6e77', 0.75),
  // Unlit on purpose: bake() lets a basic material cast no shadow, and clear acrylic should not cast an opaque one.
  acrylic: () =>
    new THREE.MeshBasicMaterial({
      map: TEX.acrylic,
      transparent: true,
      depthWrite: false,
      side: THREE.DoubleSide
    })
})

// The hoop segments the kits were drawn with, fewer than geometry.js's default.
const KIT_HOOP = [6, 32]

/** Lugs round a kit drum, in the drum's own frame: a pair near the heads, or one tube lug across a shallow shell. */
function lugs(group, r, depth, count, length = 0.04, single = false) {
  for (let i = 0; i < count; i++) {
    const angle = ((i + 0.5) * TAU) / count
    for (const y of single
      ? [0]
      : [depth / 2 - length / 2 - 0.016, -depth / 2 + length / 2 + 0.016]) {
      const lug = add(
        group,
        boxG(0.01, length, 0.013),
        MAT.chrome,
        Math.cos(angle) * (r + 0.005),
        y,
        Math.sin(angle) * (r + 0.005)
      )
      lug.rotation.y = -angle
    }
  }
}

/** A bass drum on its hoops, axis along z, the resonant head toward the audience. Returns the batter head's z. */
function bassDrum(
  parent,
  shell,
  { r, depth, x = 0, z = 0, segments = 28, hoop = KIT_HOOP, lugCount = 0, splay = 0.12 }
) {
  const y = r + 0.012
  const group = drum(parent, {
    r,
    depth,
    x,
    y,
    z,
    rx: Math.PI / 2,
    shell,
    open: true,
    segments,
    hoop
  })
  if (lugCount) lugs(group, r, depth, lugCount, 0.06)
  // The port: local +y is the front head, local +z points down once the drum lies on its side.
  add(
    group,
    new THREE.CircleGeometry(r * 0.24, 20),
    MAT.plastic,
    r * 0.38,
    depth / 2 + 0.0065,
    r * 0.34,
    -Math.PI / 2
  )
  const front = z + depth / 2
  for (const side of [-1, 1]) {
    const at = [x + side * r * 0.77, y - r * 0.64, front - 0.1]
    add(parent, boxG(0.03, 0.04, 0.05), MAT.chrome, ...at)
    tube(parent, at, [at[0] + side * splay, 0.01, front + 0.04], 0.008, MAT.chrome)
  }
  return z - depth / 2 - 0.006
}

/** A beater frame clamped to the hoop: base plate, two posts, the axle. Returns the axle height. */
function pedalFrame(parent, xFrom, xTo, frameZ, axleY = 0.2) {
  add(
    parent,
    boxG(xTo - xFrom + 0.04, 0.008, 0.07),
    MAT.steel,
    (xFrom + xTo) / 2,
    0.004,
    frameZ - 0.005
  )
  for (const x of [xFrom, xTo])
    tube(parent, [x, 0.008, frameZ], [x, axleY, frameZ], 0.007, MAT.steel)
  tube(parent, [xFrom, axleY, frameZ], [xTo, axleY, frameZ], 0.006, MAT.chrome)
  return axleY
}

/** A footboard rising from its heel plate (toward the drummer, -z) to the toe, and the chain up to the axle. */
function footboard(parent, x, heelZ, toeZ, { toeY = 0.085, axle = null, width = 0.085 } = {}) {
  add(parent, boxG(width + 0.012, 0.016, 0.07), MAT.steel, x, 0.008, heelZ - 0.02)
  bar(parent, [x, 0.022, heelZ], [x, toeY, toeZ], width, 0.012, MAT.steel)
  if (axle) tube(parent, [x, toeY + 0.004, toeZ + 0.004], axle, 0.004, MAT.chrome)
}

/** The cam on a pedal's axle, where the chain from the footboard pulls. */
function cam(parent, x, axleY, frameZ) {
  add(parent, cylG(0.022, 0.022, 0.012, 14), MAT.chrome, x, axleY, frameZ, 0, 0, Math.PI / 2)
}

/** A beater at rest, leaning back from the axle, its felt face toward the head at `headZ`. */
function beater(parent, x, axleY, frameZ, headZ, top = 0.36) {
  const tip = [x, top, headZ - 0.1]
  cam(parent, x, axleY, frameZ)
  tube(parent, [x, axleY, frameZ], tip, 0.0045, MAT.chrome)
  add(
    parent,
    cylG(0.026, 0.026, 0.04, 14),
    MAT.plastic,
    tip[0],
    tip[1],
    tip[2] + 0.018,
    Math.PI / 2
  )
}

/** A single kick pedal for a batter head at `headZ`: frame, beater, footboard toward the drummer. */
function kickPedal(parent, x, headZ, beaterTop = 0.36) {
  const frameZ = headZ - 0.035
  const axleY = pedalFrame(parent, x - 0.06, x + 0.06, frameZ)
  beater(parent, x, axleY, frameZ, headZ, beaterTop)
  footboard(parent, x, headZ - 0.31, headZ - 0.07, { axle: [x, axleY - 0.02, frameZ - 0.012] })
}

/** A snare drum in a basket on its stand, its batter head at `top`, tilted toward the drummer (-z). */
function snareOnStand(
  parent,
  shell,
  {
    x,
    z,
    r = 0.178,
    depth = 0.14,
    top = 0.65,
    tilt = -0.08,
    lugCount = 0,
    phase = Math.PI / 6,
    hoop = KIT_HOOP
  }
) {
  const y = top - depth / 2 - 0.006
  const hubY = y - depth / 2 - 0.05
  tripod(parent, x, z, 0.3, 0.24, MAT.chrome, 0.008, phase)
  tube(parent, [x, 0.3, z], [x, hubY, z], 0.011, MAT.chrome)
  // The basket: three arms between the legs, their rubber tips hooked over the bottom hoop.
  for (let i = 0; i < 3; i++) {
    const angle = phase + Math.PI / 3 + (i * TAU) / 3
    const c = Math.cos(angle)
    const s = Math.sin(angle)
    tube(
      parent,
      [x, hubY, z],
      [x + c * (r - 0.03), hubY + 0.03, z + s * (r - 0.03)],
      0.006,
      MAT.chrome
    )
    tube(
      parent,
      [x + c * (r - 0.03), hubY + 0.03, z + s * (r - 0.03)],
      [x + c * (r + 0.008), hubY + 0.065, z + s * (r + 0.008)],
      0.007,
      MAT.plastic
    )
  }
  const snare = drum(parent, { r, depth, x, y, z, rx: tilt, shell, open: true, hoop })
  if (lugCount) {
    lugs(snare, r, depth, lugCount, depth - 0.05, true)
    // The strainer and its butt plate, on either side of the shell.
    add(snare, boxG(0.02, 0.06, 0.035), MAT.chrome, r + 0.012, 0, 0)
    add(snare, boxG(0.014, 0.035, 0.025), MAT.chrome, -r - 0.009, 0, 0)
  }
  return snare
}

/** A floor tom on three legs, its batter head at `top`. */
function floorTom(
  parent,
  shell,
  { x, z, r, depth, top, phase = Math.PI / 2, lugCount = 0, segments, hoop = KIT_HOOP }
) {
  const y = top - depth / 2 - 0.006
  const tom = drum(parent, { r, depth, x, y, z, shell, open: true, segments, hoop })
  if (lugCount) lugs(tom, r, depth, lugCount)
  for (let i = 0; i < 3; i++) {
    const angle = phase + (i * TAU) / 3
    const c = Math.cos(angle)
    const s = Math.sin(angle)
    const bracketY = top - 0.12
    const bracket = add(
      parent,
      boxG(0.022, 0.05, 0.03),
      MAT.chrome,
      x + c * (r + 0.012),
      bracketY,
      z + s * (r + 0.012)
    )
    bracket.rotation.y = -angle
    tube(
      parent,
      [x + c * (r + 0.024), bracketY + 0.02, z + s * (r + 0.024)],
      [x + c * (r + 0.075), 0.014, z + s * (r + 0.075)],
      0.008,
      MAT.chrome
    )
    add(
      parent,
      cylG(0.013, 0.013, 0.014, 8),
      MAT.plastic,
      x + c * (r + 0.075),
      0.007,
      z + s * (r + 0.075)
    )
  }
  return tom
}

/** A rack tom on its holder arm, the arm coming up from `from` (a kick's shell or a rack clamp). */
function rackTom(
  parent,
  shell,
  { r, depth, x, y, z, rx = -0.4, rz = 0, from, segments, hoop = KIT_HOOP, lugCount = 0 }
) {
  const tom = drum(parent, { r, depth, x, y, z, rx, rz, shell, open: true, segments, hoop })
  if (lugCount) lugs(tom, r, depth, lugCount)
  const under = [x, y - depth / 2 - 0.02, z + 0.04]
  tube(parent, from, under, 0.011, MAT.chrome)
  add(parent, boxG(0.035, 0.03, 0.04), MAT.chrome, ...under)
}

/** A hi-hat stand with its pedal toward the drummer (-z); two brass cymbals, or one rubber pad, at `top`. */
function hiHat(parent, x, z, { top = 0.9, r = 0.178, pad = false } = {}) {
  // No leg toward the drummer: that is where the pedal goes.
  tripod(parent, x, z, 0.3, 0.26, MAT.chrome, 0.009, Math.PI / 2)
  tube(parent, [x, 0.01, z], [x, 0.66, z], 0.013, MAT.chrome)
  tube(parent, [x, 0.66, z], [x, top + 0.06, z], 0.005, MAT.chrome)
  add(parent, cylG(0.017, 0.017, 0.03, 12), MAT.chrome, x, 0.66, z)
  footboard(parent, x, z - 0.32, z - 0.065, {
    toeY: 0.075,
    width: 0.075,
    axle: [x, 0.03, z - 0.01]
  })
  if (pad) {
    add(parent, padGeometry(r), M.padRubber, x, top - 0.012, z)
  } else {
    add(parent, cymbalGeometry(r), MAT.brass, x, top - 0.045, z, Math.PI)
    add(parent, cymbalGeometry(r), MAT.brass, x, top - 0.03, z)
  }
  add(parent, cylG(0.014, 0.014, 0.035, 10), MAT.chrome, x, top + 0.02, z)
}

/** A cymbal on a boom stand: tripod, upright to `joint`, the boom up to `tip`. */
function cymbalStand(
  parent,
  {
    x,
    z,
    joint,
    tip,
    r,
    tilt = [-0.25, 0],
    geometry = null,
    spread = 0.28,
    segments = 8,
    flip = false
  }
) {
  tripod(parent, x, z, 0.34, spread, MAT.chrome, 0.009)
  tube(parent, [x, 0.01, z], [x, joint, z], 0.011, MAT.chrome, segments)
  tube(parent, [x, joint, z], tip, 0.009, MAT.chrome, segments)
  add(parent, cylG(0.018, 0.018, 0.04, 10), MAT.chrome, x, joint, z)
  // An inverted china hangs its bell over the rod instead of sitting on it.
  const lift = flip ? 0.045 : 0.02
  add(
    parent,
    geometry ?? cymbalGeometry(r),
    MAT.brass,
    tip[0],
    tip[1] + lift,
    tip[2],
    tilt[0] + (flip ? Math.PI : 0),
    0,
    tilt[1]
  )
}

/** A cymbal of its type at `y` on its stand's top: a china hangs upside down, its bell over the rod. */
function cymbalOnTop(top, r, type, y = 0) {
  if (type === 'china') add(top, chinaGeometry(r), MAT.brass, 0, y + 0.025, 0, Math.PI)
  else add(top, cymbalGeometry(r), MAT.brass, 0, y, 0)
}

/** A china: flat-topped bell and an upturned edge, built right side up like cymbalGeometry(). */
function chinaGeometry(r) {
  return new THREE.LatheGeometry(
    [
      new THREE.Vector2(0.004, 0.034),
      new THREE.Vector2(r * 0.17, 0.034),
      new THREE.Vector2(r * 0.19, 0.012),
      new THREE.Vector2(r * 0.8, 0),
      new THREE.Vector2(r * 0.88, -0.002),
      new THREE.Vector2(r, 0.024)
    ],
    32
  )
}

/** A rubber cymbal pad: flatter than a cymbal, with a raised bell zone. */
function padGeometry(r) {
  return new THREE.LatheGeometry(
    [
      new THREE.Vector2(0.004, 0.022),
      new THREE.Vector2(r * 0.26, 0.022),
      new THREE.Vector2(r * 0.32, 0.01),
      new THREE.Vector2(r * 0.95, 0.002),
      new THREE.Vector2(r, 0)
    ],
    32
  )
}

/** A mesh pad: shallow black shell, grey mesh head, rubber rim; its head toward local +y. */
function meshPad(parent, { r, depth = 0.07, x, y, z, rx = 0, rz = 0 }) {
  const group = new THREE.Group()
  add(group, cylG(r, r * 0.94, depth, 24), MAT.plastic)
  add(group, new THREE.CircleGeometry(r * 0.97, 24), M.mesh, 0, depth / 2 + 0.003, 0, -Math.PI / 2)
  add(
    group,
    new THREE.TorusGeometry(r * 0.99, 0.011, 5, 24),
    MAT.plastic,
    0,
    depth / 2 + 0.002,
    0,
    Math.PI / 2
  )
  group.position.set(x, y, z)
  group.rotation.set(rx, 0, rz)
  parent.add(group)
  return group
}

function rug(parent, width, depth, material) {
  add(parent, boxG(width, 0.01, depth), material, 0, 0.005, 0)
}

/** « Batterie jazz 4 fûts »: 18" kick, 12" rack tom on it, 14" floor tom, 14" snare, hi-hat, 20" ride, 16" crash. */
function buildJazzKit(root) {
  rug(root, 1.8, 1.6, M.rug)
  const wood = finishMaterial('natural_wood')
  const head = bassDrum(root, wood, { r: 0.229, depth: 0.356, z: 0.25 })
  kickPedal(root, 0, head, 0.31)
  rackTom(root, wood, {
    r: 0.152,
    depth: 0.203,
    x: 0.09,
    y: 0.67,
    z: 0.15,
    rx: -0.38,
    rz: 0.1,
    from: [0.03, 0.47, 0.25]
  })
  floorTom(root, wood, { x: -0.42, z: -0.08, r: 0.178, depth: 0.356, top: 0.62, phase: 1.45 })
  snareOnStand(root, wood, { x: 0.2, z: -0.13, top: 0.64 })
  hiHat(root, 0.52, -0.2, { top: 0.88 })
  cymbalStand(root, {
    x: -0.62,
    z: 0.25,
    joint: 0.86,
    tip: [-0.36, 0.97, 0.08],
    r: 0.254,
    tilt: [-0.2, -0.12]
  })
  cymbalStand(root, {
    x: 0.62,
    z: 0.3,
    joint: 0.95,
    tip: [0.42, 1.1, 0.16],
    r: 0.203,
    tilt: [-0.26, 0.14]
  })
  throne(root, 0, -0.52)
}

/** « Batterie double grosse caisse »: two 22" kicks, 12" and 13" rack toms, 16" and 18" floor toms, four cymbals and a hi-hat. */
function buildDoubleKickKit(root) {
  // Fewer segments than the other kits: seven drums and six cymbals must stay under the budget.
  const round = { segments: 24, hoop: [4, 24] }
  rug(root, 2.4, 2.1, MAT.carpet)
  const black = finishMaterial('black')
  for (const x of [-0.29, 0.29]) {
    const head = bassDrum(root, black, {
      r: 0.28,
      depth: 0.457,
      x,
      z: 0.3,
      splay: 0.05,
      ...round
    })
    kickPedal(root, x, head)
  }
  // Each rack tom rides the inner edge of its kick, nearer the drummer than the shell's centre, as buildDrumKit() mounts its own.
  for (const tom of [
    { r: 0.152, depth: 0.2, x: 0.19, y: 0.87, rz: 0.14 },
    { r: 0.165, depth: 0.22, x: -0.21, y: 0.88, rz: -0.14 }
  ]) {
    const from = [Math.sign(tom.x) * 0.19, 0.56, 0.16]
    add(root, boxG(0.04, 0.03, 0.07), MAT.chrome, ...from)
    rackTom(root, black, { ...tom, z: 0.1, rx: -0.48, from, ...round })
  }
  // The snare between the two pedals, in front of the throne.
  snareOnStand(root, black, {
    x: 0,
    z: -0.24,
    top: 0.66,
    depth: 0.165,
    phase: Math.PI / 2,
    hoop: round.hoop
  })
  floorTom(root, black, {
    x: -0.58,
    z: -0.22,
    r: 0.203,
    depth: 0.406,
    top: 0.64,
    phase: Math.PI / 3,
    ...round
  })
  // The 16" sits past the 14" and nearer the throne, its head a little lower, both in reach of the right hand.
  floorTom(root, black, {
    x: -0.95,
    z: -0.52,
    r: 0.229,
    depth: 0.406,
    top: 0.6,
    phase: Math.PI * (2 / 3),
    ...round
  })
  hiHat(root, 0.62, -0.18, { top: 0.92 })
  const boom = { segments: 6 }
  cymbalStand(root, {
    x: 0.88,
    z: 0.5,
    joint: 1.0,
    tip: [0.5, 1.24, 0.26],
    r: 0.229,
    tilt: [-0.28, 0.16],
    ...boom
  })
  cymbalStand(root, {
    x: -0.62,
    z: 0.68,
    joint: 1.02,
    tip: [-0.44, 1.27, 0.42],
    r: 0.229,
    tilt: [-0.3, -0.12],
    ...boom
  })
  cymbalStand(root, {
    x: 0.92,
    z: -0.08,
    joint: 0.98,
    tip: [0.86, 1.16, -0.2],
    r: 0.229,
    tilt: [-0.2, 0.1],
    geometry: chinaGeometry(0.229),
    flip: true,
    ...boom
  })
  cymbalStand(root, {
    x: -0.94,
    z: 0.16,
    joint: 0.86,
    tip: [-0.62, 1.04, -0.04],
    r: 0.28,
    tilt: [-0.16, -0.16],
    ...boom
  })
  throne(root, 0, -0.66)
}

/** « Batterie électronique »: a tube rack with mesh pads and cymbal pads, a kick tower, a hi-hat pad, the module. */
function buildElectronicKit(root) {
  rug(root, 1.6, 1.4, MAT.carpet)
  // Chrome rather than steel: a dark rack on a dark carpet vanishes in the dark theme's thumbnail.
  const rack = MAT.chrome
  const postZ = 0.26
  const barY = 0.68
  const wingY = 0.6
  for (const side of [-1, 1]) {
    const x = side * 0.6
    tube(root, [x, 0.02, postZ], [x, 0.96, postZ], 0.019, rack, 12)
    tube(root, [x, 0.022, postZ - 0.24], [x, 0.022, postZ + 0.22], 0.019, rack, 12)
    for (const z of [postZ - 0.24, postZ + 0.22])
      add(root, cylG(0.024, 0.024, 0.03, 10), MAT.plastic, x, 0.022, z, Math.PI / 2)
    tube(root, [x, wingY, postZ], [x + side * 0.04, wingY, -0.2], 0.019, rack, 12)
    for (const y of [barY, wingY]) add(root, boxG(0.06, 0.05, 0.06), MAT.plastic, x, y, postZ)
    add(root, cylG(0.022, 0.022, 0.012, 12), MAT.plastic, x, 0.966, postZ)
  }
  tube(root, [-0.6, barY, postZ], [0.6, barY, postZ], 0.019, rack, 12)

  // Toms 1 and 2 on the front bar, the floor tom pad on the right wing, the snare pad off the left wing.
  for (const [x, rz] of [
    [0.18, 0.1],
    [-0.16, -0.1]
  ]) {
    add(root, boxG(0.05, 0.05, 0.05), MAT.plastic, x, barY, postZ)
    tube(root, [x, barY, postZ], [x, 0.8, 0.16], 0.011, rack)
    meshPad(root, { r: 0.127, depth: 0.06, x, y: 0.85, z: 0.13, rx: -0.38, rz })
  }
  add(root, boxG(0.05, 0.05, 0.05), MAT.plastic, -0.61, wingY, -0.12)
  tube(root, [-0.61, wingY, -0.12], [-0.44, 0.62, -0.14], 0.011, rack)
  meshPad(root, { r: 0.14, depth: 0.065, x: -0.4, y: 0.66, z: -0.14, rx: -0.12, rz: -0.08 })
  add(root, boxG(0.05, 0.05, 0.05), MAT.plastic, 0.61, wingY, -0.04)
  tube(root, [0.61, wingY, -0.04], [0.2, 0.58, -0.12], 0.011, rack)
  meshPad(root, { r: 0.152, depth: 0.075, x: 0.17, y: 0.62, z: -0.13, rx: -0.1, rz: 0.04 })

  // Cymbal pads on arms rising from the posts.
  tube(root, [0.6, 0.96, postZ], [0.46, 1.2, 0.18], 0.011, rack)
  add(root, padGeometry(0.165), M.padRubber, 0.46, 1.21, 0.18, -0.3, 0, 0.18)
  tube(root, [-0.6, 0.96, postZ], [-0.42, 1.08, 0.1], 0.011, rack)
  add(root, padGeometry(0.19), M.padRubber, -0.42, 1.09, 0.1, -0.22, 0, -0.14)

  // The kick tower under the front bar, its pad facing the drummer, and its pedal.
  const towerZ = 0.2
  add(root, rboxG(0.2, 0.36, 0.12, 0.02), MAT.plastic, 0, 0.2, towerZ)
  for (const x of [-0.08, 0.08])
    tube(root, [x, 0.02, towerZ - 0.04], [x, 0.02, towerZ + 0.16], 0.012, rack)
  meshPad(root, { r: 0.09, depth: 0.03, x: 0, y: 0.24, z: towerZ - 0.075, rx: -Math.PI / 2 })
  kickPedal(root, 0, towerZ - 0.11, 0.28)

  hiHat(root, 0.44, -0.18, { top: 0.86, r: 0.152, pad: true })

  // The module, clamped to the left post under the crash arm, turned toward the drummer and tipped up.
  const module = new THREE.Group()
  module.position.set(0.66, 0.84, postZ - 0.06)
  module.rotation.y = Math.atan2(-0.66, -0.48 - (postZ - 0.06))
  root.add(module)
  const tipped = new THREE.Group()
  tipped.rotation.x = -0.3
  module.add(tipped)
  add(tipped, boxG(0.22, 0.14, 0.05), MAT.plastic)
  add(tipped, new THREE.PlaneGeometry(0.21, 0.13), M.module, 0, 0, 0.0255)
  add(module, boxG(0.04, 0.04, 0.06), MAT.plastic, 0, -0.02, -0.05)
  throne(root, 0, -0.48)
}

/** A double pedal centred on x = 0 for a batter head at `headZ`: the main pedal with two beaters, the left pedal beside it, the drive shaft between. */
function doublePedal(parent, headZ) {
  const frameZ = headZ - 0.035
  const heelZ = headZ - 0.31
  const toeZ = headZ - 0.07
  const axleY = pedalFrame(parent, -0.1, 0.1, frameZ)
  beater(parent, -0.045, axleY, frameZ, headZ)
  beater(parent, 0.045, axleY, frameZ, headZ)
  footboard(parent, 0, heelZ, toeZ, { axle: [0, axleY - 0.02, frameZ - 0.012] })
  cam(parent, 0, axleY, frameZ)
  // The left pedal is the same pedal with no beater: its axle, level with the main one, turns the drive shaft.
  const slaveX = 0.38
  pedalFrame(parent, slaveX - 0.06, slaveX + 0.06, frameZ)
  footboard(parent, slaveX, heelZ, toeZ, { axle: [slaveX, axleY - 0.02, frameZ - 0.012] })
  cam(parent, slaveX, axleY, frameZ)
  const shaftFrom = [slaveX - 0.075, axleY, frameZ]
  const shaftTo = [0.115, axleY, frameZ]
  tube(parent, shaftFrom, shaftTo, 0.008, MAT.plastic, 10)
  for (const at of [shaftFrom, shaftTo]) add(parent, boxG(0.03, 0.026, 0.026), MAT.steel, ...at)
}

/**
 * Where a kick holds its rack toms (#1528), at their default sizes: one, or one on the drummer's left
 * and another, nearer the drummer than the shell's centre and tilted toward them, as buildDrumKit().
 */
const KICK_TOMS = {
  one_tom: [{ x: 0.08, y: 0.84, rz: 0.1 }],
  two_toms: [
    { x: 0.15, y: 0.82, rz: 0.12 },
    { x: -0.18, y: 0.84, rz: -0.12 }
  ]
}

/**
 * A kick's tom `part` at its size (#1537): moved out by as much as it grew from its default, so two
 * toms keep the gap between them, and up or down by `lift` with the top of the kick it rides.
 */
function sizedTom(tom, part, values, defaults, lift) {
  const size = shellSize(values, part)

  return {
    ...tom,
    ...size,
    x: tom.x + Math.sign(tom.x) * (size.r - shellSize(defaults, part).r),
    y: tom.y + lift
  }
}

/** The holder clamped on the top of a kick's shell at `top`, its post, and an arm out to each tom. */
function kickToms(parent, shell, toms, top) {
  add(parent, boxG(0.05, 0.03, 0.09), MAT.chrome, 0, top + 0.01, -0.02)
  const post = [0, top + 0.13, -0.05]
  tube(parent, [0, top + 0.02, -0.02], post, 0.013, MAT.chrome)
  for (const tom of toms)
    rackTom(parent, shell, { ...tom, z: -0.1, rx: -0.42, from: post, lugCount: 6 })
}

/**
 * « Grosse caisse »: a kick on its spurs at its sizes (#1537), with its pedal, single or double, and
 * no, one or two rack toms (#1528), all in its finish.
 */
function buildKickDrum(root, { variant = null, props = {} }) {
  const { pedal, toms } = choicesIn(VARIANTS.kick_drum, variant)
  const defaults = modelValues('kick_drum', variant, {})
  const values = modelValues('kick_drum', variant, props)
  const shell = shellOf(values)
  const model = new THREE.Group()
  root.add(model)
  const { r, depth } = shellSize(values)
  const head = bassDrum(model, shell, { r, depth, lugCount: 10 })
  if (pedal === 'double_pedal') doublePedal(model, head)
  else kickPedal(model, 0, head)
  const lift = 2 * (r - shellSize(defaults).r)
  if (KICK_TOMS[toms]) {
    const sized = KICK_TOMS[toms].map((tom, i) =>
      sizedTom(tom, `tom_${i + 1}`, values, defaults, lift)
    )
    kickToms(model, shell, sized, 2 * r + 0.012)
  }
  centreFootprint(model)
}

/** « Caisse claire sur pied »: a snare in its basket stand, at its sizes (#1537). */
function buildSnareDrum(root, { props = {} }) {
  const values = modelValues('snare_drum', null, props)
  snareOnStand(root, shellOf(values), {
    x: 0,
    z: 0,
    ...shellSize(values),
    top: 0.66,
    lugCount: 10,
    phase: Math.PI / 2
  })
}

/** « Tom basse »: a floor tom on its three legs, at its sizes (#1537). */
function buildFloorTom(root, { props = {} }) {
  const values = modelValues('floor_tom', null, props)
  floorTom(root, shellOf(values), { x: 0, z: 0, ...shellSize(values), top: 0.63, lugCount: 8 })
}

/** « Tom sur pied »: a tom held in a snare basket stand, tilted toward the drummer, at its sizes. */
function buildTomStand(root, { props = {} }) {
  const values = modelValues('tom_stand', null, props)
  const { r, depth } = shellSize(values)
  const tom = snareOnStand(root, shellOf(values), {
    x: 0,
    z: 0,
    r,
    depth,
    top: 0.72,
    tilt: -0.12,
    phase: Math.PI / 2
  })
  lugs(tom, r, depth, 6)
}

/** « Charleston »: the stand, its pedal toward the drummer, two cymbals at their size (#1537). */
function buildHiHat(root, { props = {} }) {
  const model = new THREE.Group()
  root.add(model)
  const { diameter } = modelValues('hi_hat', null, props)
  hiHat(model, 0, 0, { top: 0.92, r: radiusOf(diameter) })
  centreFootprint(model)
}

/**
 * « Cymbale sur pied droit »: a cymbal on a straight stand, tilted toward the drummer, of its type and
 * size (#1537).
 */
function buildCymbalStraight(root, { props = {} }) {
  const { type, diameter } = modelValues('cymbal_straight', null, props)
  tripod(root, 0, 0, 0.36, 0.3, MAT.chrome, 0.01, Math.PI / 2)
  tube(root, [0, 0.01, 0], [0, 0.92, 0], 0.013, MAT.chrome, 10)
  add(root, cylG(0.018, 0.018, 0.035, 12), MAT.chrome, 0, 0.92, 0)
  tube(root, [0, 0.92, 0], [0, 1.34, 0], 0.009, MAT.chrome, 10)
  // The tilter, then the cymbal with its top felt and wing nut. Tilted toward the drummer and a little to the
  // side, the way it usually stands at the drummer's right; straight back, it would read edge on from the audience.
  add(root, cylG(0.016, 0.016, 0.03, 10), MAT.chrome, 0, 1.33, 0)
  const top = new THREE.Group()
  top.position.set(0, 1.345, 0)
  top.rotation.set(-0.14, 0, -0.16)
  root.add(top)
  cymbalOnTop(top, radiusOf(diameter), type)
  add(top, cylG(0.016, 0.016, 0.012, 10), MAT.plastic, 0, 0.037, 0)
  add(top, boxG(0.04, 0.014, 0.008), MAT.chrome, 0, 0.05, 0)
  for (let i = 0; i < 3; i++) {
    const angle = Math.PI / 2 + (i * TAU) / 3
    add(
      root,
      cylG(0.012, 0.012, 0.014, 8),
      MAT.rubber,
      Math.cos(angle) * 0.3,
      0.007,
      Math.sin(angle) * 0.3
    )
  }
}

/**
 * « Cymbale sur pied perche »: a cymbal on a boom reaching back over the drummer's side, of its type
 * and size (#1537).
 */
function buildCymbalBoom(root, { props = {} }) {
  const { type, diameter } = modelValues('cymbal_boom', null, props)
  const model = new THREE.Group()
  root.add(model)
  tripod(model, 0, 0, 0.36, 0.3, MAT.chrome, 0.01, Math.PI / 2)
  tube(model, [0, 0.01, 0], [0, 0.9, 0], 0.013, MAT.chrome, 10)
  add(model, cylG(0.018, 0.018, 0.035, 12), MAT.chrome, 0, 0.9, 0)
  tube(model, [0, 0.9, 0], [0, 0.98, 0], 0.01, MAT.chrome, 10)
  // The boom through its clamp: the long arm toward the drummer, the counterweight behind.
  const clamp = [0, 1.0, 0]
  const tip = [0.04, 1.2, -0.36]
  add(model, cylG(0.02, 0.02, 0.05, 12), MAT.chrome, ...clamp, 0, 0, Math.PI / 2)
  tube(model, clamp, tip, 0.008, MAT.chrome, 10)
  const back = [-0.01, 0.95, 0.1]
  tube(model, clamp, back, 0.008, MAT.chrome, 10)
  add(model, new THREE.SphereGeometry(0.025, 14, 10), MAT.chrome, ...back)
  const top = new THREE.Group()
  top.position.set(...tip)
  top.rotation.set(-0.12, 0, -0.14)
  model.add(top)
  add(top, cylG(0.016, 0.016, 0.03, 10), MAT.chrome)
  cymbalOnTop(top, radiusOf(diameter), type, 0.016)
  add(top, cylG(0.014, 0.014, 0.012, 10), MAT.chrome, 0, 0.052, 0)
  for (let i = 0; i < 3; i++) {
    const angle = Math.PI / 2 + (i * TAU) / 3
    add(
      model,
      cylG(0.012, 0.012, 0.014, 8),
      MAT.rubber,
      Math.cos(angle) * 0.3,
      0.007,
      Math.sin(angle) * 0.3
    )
  }
  centreFootprint(model)
}

/**
 * « Micro overhead » (#1538): a black boom stand about 1.9 m tall, set behind a kit with its boom
 * reaching toward the audience over it, and a small condenser hanging from the tip, pointing down.
 */
function buildOverheadMic(root) {
  const model = new THREE.Group()
  root.add(model)
  tripod(model, 0, 0, 0.3, 0.32, MAT.plastic, 0.01)
  tube(model, [0, 0.3, 0], [0, 1.38, 0], 0.012, MAT.plastic, 10)
  tube(model, [0, 1.38, 0], [0, 1.5, 0], 0.009, MAT.plastic, 10)
  // The boom through its clamp, the counterweight behind; it rises toward the tip.
  add(model, cylG(0.02, 0.02, 0.05, 12), MAT.plastic, 0, 1.5, 0, 0, 0, Math.PI / 2)
  const back = [0, 1.39, -0.22]
  const tip = [0, 1.86, 0.72]
  tube(model, back, tip, 0.008, MAT.plastic, 10)
  add(model, new THREE.SphereGeometry(0.03, 14, 10), MAT.steel, ...back)
  // The clip, then a pencil condenser hanging under it, its capsule's grille at the bottom.
  add(model, cylG(0.014, 0.014, 0.03, 10), MAT.plastic, tip[0], tip[1] - 0.015, tip[2])
  add(model, cylG(0.011, 0.011, 0.1, 14), MAT.silver, tip[0], tip[1] - 0.08, tip[2])
  add(model, cylG(0.0115, 0.0115, 0.025, 14), MAT.steel, tip[0], tip[1] - 0.14, tip[2])
  centreFootprint(model)
}

/** The fringe at a drum rug's two short ends, which keeps its length as the plot stretches the rug. */
const DRUM_RUG_FRINGE = 0.04

/**
 * « Tapis de batterie »: 2 by 1.8 m fringes included until the plot sizes it (#1527), a fringe on
 * both short ends. The rug stretches with its pattern, as the Plan's nine slices do; the fringe keeps
 * its length.
 */
function buildDrumRug(root, { width = 2, depth = 1.8 }) {
  const body = width - 2 * DRUM_RUG_FRINGE
  add(root, boxG(body, 0.012, depth), M.rug, 0, 0.006, 0)
  const strand = boxG(DRUM_RUG_FRINGE, 0.004, 0.012)
  for (const side of [-1, 1]) {
    for (let z = -depth / 2 + 0.03; z < depth / 2 - 0.02; z += 0.045)
      add(root, strand, MAT.head, (side * (width - DRUM_RUG_FRINGE)) / 2, 0.002, z)
  }
  fixedEnds(root, { width: DRUM_RUG_FRINGE })
}

/** « Paravent de batterie »: five hinged 0.6 x 1.5 m acrylic panels in an arc, open toward the drummer. */
function buildDrumShield(root) {
  const model = new THREE.Group()
  root.add(model)
  const panels = 5
  const width = 0.6
  const height = 1.5
  const step = THREE.MathUtils.degToRad(30)
  const radius = (width / 2 + 0.008) / Math.sin(step / 2)
  const apothem = radius * Math.cos(step / 2)
  for (let i = 0; i < panels; i++) {
    const angle = (i - (panels - 1) / 2) * step
    const x = Math.sin(angle) * apothem
    const z = Math.cos(angle) * apothem
    add(model, boxG(width, height, 0.006), M.acrylic, x, height / 2 + 0.01, z, 0, angle)
    // Rubber edging top and bottom, so the panel's outline reads against the stage.
    add(model, boxG(width, 0.014, 0.014), MAT.rubber, x, height + 0.012, z, 0, angle)
    add(model, boxG(width, 0.012, 0.016), MAT.rubber, x, 0.006, z, 0, angle)
  }
  for (let i = 0; i < panels - 1; i++) {
    const angle = (i + 0.5 - (panels - 1) / 2) * step
    const x = Math.sin(angle) * radius
    const z = Math.cos(angle) * radius
    for (const y of [0.18, 0.76, 1.34]) {
      add(model, cylG(0.008, 0.008, 0.09, 10), MAT.chrome, x, y, z)
      add(model, boxG(0.07, 0.07, 0.004), MAT.chrome, x, y, z, 0, angle)
    }
  }
  centreFootprint(model)
}

/** « Pad électronique »: a nine-pad multi-pad on a snare-style stand, facing the player. */
function buildDrumPad(root) {
  const inner = facingUpstage(root)
  tripod(inner, 0, 0, 0.3, 0.25, MAT.chrome, 0.008)
  tube(inner, [0, 0.3, 0], [0, 0.6, 0], 0.011, MAT.chrome)
  for (let i = 0; i < 3; i++) {
    const angle = Math.PI / 6 + Math.PI / 3 + (i * TAU) / 3
    tube(
      inner,
      [0, 0.6, 0],
      [Math.cos(angle) * 0.11, 0.635, Math.sin(angle) * 0.11],
      0.006,
      MAT.chrome
    )
  }
  // Drawn with the player at +z: the far edge is raised toward them.
  const unit = new THREE.Group()
  unit.position.set(0, 0.69, 0)
  unit.rotation.x = 0.16
  inner.add(unit)
  add(unit, boxG(0.22, 0.012, 0.2), MAT.steel, 0, -0.04, 0)
  add(unit, rboxG(0.37, 0.06, 0.3, 0.016), MAT.plastic)
  // Screen and knobs along the far edge, then a row of three narrow edge pads, then the six main pads.
  for (const x of [-0.116, 0, 0.116]) {
    add(unit, rboxG(0.104, 0.016, 0.04, 0.005), M.pads, x, 0.032, -0.072)
    for (const z of [-0.004, 0.092])
      add(unit, rboxG(0.104, 0.016, 0.084, 0.006), M.pads, x, 0.032, z)
  }
  add(unit, new THREE.PlaneGeometry(0.33, 0.04), M.padStrip, 0, 0.0305, -0.122, -Math.PI / 2)
}

/** « Double pédale »: the main pedal with two beaters, the left pedal beside it, the drive shaft between. */
function buildDoublePedal(root) {
  const model = new THREE.Group()
  root.add(model)
  doublePedal(model, 0.12)
  centreFootprint(model)
}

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

/** None of this family's models takes the element's colour. */
export const COLOURED = []

export const BUILDERS = {
  drum_kit: buildDrumKit,
  drum_stool: (root) => throne(root),
  drum_kit_jazz: buildJazzKit,
  drum_kit_double: buildDoubleKickKit,
  drum_kit_electronic: buildElectronicKit,
  kick_drum: buildKickDrum,
  snare_drum: buildSnareDrum,
  floor_tom: buildFloorTom,
  tom_stand: buildTomStand,
  hi_hat: buildHiHat,
  cymbal_straight: buildCymbalStraight,
  cymbal_boom: buildCymbalBoom,
  overhead_mic: buildOverheadMic,
  drum_rug: buildDrumRug,
  drum_shield: buildDrumShield,
  drum_pad: buildDrumPad,
  double_pedal: buildDoublePedal
}
