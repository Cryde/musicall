// Keys: eight keyboards with the stand, bench or chair each one is played from, and a bare stand. A
// keyboard player sits or stands upstage of the instrument and faces the audience, so each model is
// drawn with its player at +z and turned round with facingUpstage(). Two exceptions: the grand
// stands sideways, the pianist at -x, their right side and the open lid toward the audience; the
// accordionist sits facing the audience, so the chair is built as it stands.
import * as THREE from 'three'
import {
  add,
  boxG,
  centreFootprint,
  chair,
  cylG,
  facingUpstage,
  outlineUv,
  planeIn,
  profileX,
  rboxG,
  slab,
  tube
} from '../../geometry.js'
import { lazyRecord } from '../../lazyRecord.js'
import { coveringMaterial, finishMaterial, MAT, std } from '../../materials.js'
import { canvasTexture, circle, knobRing, woodGrain } from '../../textures.js'
import { isOnStand } from '../../variants.js'
import { VARIANTS } from './catalogue.js'

// A white key's width: a keybed's size follows from its number of white keys.
const WHITE_KEY = 0.0235
// C D E F G A B: a black key follows C, D, F, G and A.
const BLACK_AFTER = [true, true, false, true, true, true, false]
const NOTE = { C: 0, D: 1, E: 2, F: 3, G: 4, A: 5, B: 6 }
// The width, in metres, that one walnut or cherry canvas covers on any part.
const WOOD_TILE = 0.6

/** A keybed in the canvas rectangle [x, y, w, h]: low notes on the left, the black keys along the top edge. */
function drawKeybed(ctx, [x, y, w, h], whites, first, { reversed = 0 } = {}) {
  const key = w / whites
  ctx.fillStyle = '#f4f3ee'
  ctx.fillRect(x, y, w, h)
  // A tonewheel organ's preset octave has its colours reversed: dark naturals, light sharps.
  ctx.fillStyle = '#2a2b30'
  ctx.fillRect(x, y, reversed * key, h)
  for (let i = 1; i < whites; i++) {
    ctx.fillStyle = i < reversed ? '#5d5f66' : '#bebdb6'
    ctx.fillRect(x + i * key - 1, y, 2, h)
  }
  for (let i = 0; i < whites - 1; i++) {
    if (!BLACK_AFTER[(first + i) % 7]) continue
    ctx.fillStyle = i < reversed - 1 ? '#e6e3da' : '#141416'
    ctx.fillRect(x + (i + 1) * key - key * 0.3, y, key * 0.6, h * 0.62)
  }
}

// Texture regions, in canvas pixels, shared by the texture and the planes that map them.
const DOUBLE = { keys: [0, 0, 1024, 150], synth: [0, 160, 1024, 170], piano: [0, 340, 1024, 120] }
const SYNTH = { keys: [0, 0, 1024, 210], panel: [0, 220, 1024, 292] }
const SYNTH_KNOBS = { cols: 8, rows: 3 }

// The accordion's bellows: half its height and depth, and its folds.
const BELLOWS = { hy: 0.2, hz: 0.088, folds: 8 }
// Where the bellows' corners fall along the canvas, the perimeter starting at the top front corner.
const BELLOWS_CORNERS = (() => {
  const { hy, hz } = BELLOWS
  const perimeter = 4 * (hy + hz)
  return [0, (2 * hz) / perimeter, (2 * hz + 2 * hy) / perimeter, (4 * hz + 2 * hy) / perimeter, 1]
})()

const TEX = lazyRecord({
  // The two-tier rig: the synth's 61 keys (C to C) and panel, and the stage piano's panel.
  double: () =>
    canvasTexture(1024, 512, (ctx) => {
      drawKeybed(ctx, DOUBLE.keys, 36, NOTE.C)
      const [sx, sy, sw, sh] = DOUBLE.synth
      ctx.fillStyle = '#24262b'
      ctx.fillRect(sx, sy, sw, sh)
      ctx.fillStyle = '#7fd3c8'
      ctx.fillRect(sx + 50, sy + 26, 170, 54)
      ctx.fillStyle = 'rgba(20, 60, 55, 0.7)'
      ctx.fillRect(sx + 62, sy + 38, 110, 8)
      ctx.fillRect(sx + 62, sy + 56, 140, 6)
      ctx.fillStyle = '#5d6068'
      for (let i = 0; i < 6; i++) ctx.fillRect(sx + 50 + i * 30, sy + 104, 22, 14)
      for (let i = 0; i < 9; i++) {
        ctx.fillStyle = '#0c0d0f'
        ctx.fillRect(sx + 290 + i * 30, sy + 24, 4, 120)
        ctx.fillStyle = '#d9dce1'
        ctx.fillRect(sx + 282 + i * 30, sy + 40 + ((i * 37) % 80), 20, 12)
      }
      for (let i = 0; i < 6; i++)
        for (let j = 0; j < 2; j++) knobRing(ctx, sx + 620 + i * 56, sy + 52 + j * 62, 16)
      ctx.fillStyle = '#e6782f'
      ctx.fillRect(sx + 960, sy + 40, 30, 16)
      ctx.fillStyle = '#5d6068'
      for (let j = 0; j < 4; j++) ctx.fillRect(sx + 960, sy + 70 + j * 22, 30, 14)
      const [px, py, pw, ph] = DOUBLE.piano
      ctx.fillStyle = '#16171a'
      ctx.fillRect(px, py, pw, ph)
      ctx.fillStyle = '#9ed36a'
      ctx.fillRect(px + 200, py + 30, 110, 40)
      for (let i = 0; i < 3; i++) knobRing(ctx, px + 50 + i * 46, py + 50, 15)
      ctx.fillStyle = '#4a4c53'
      for (let i = 0; i < 8; i++) ctx.fillRect(px + 340 + i * 34, py + 40, 24, 16)
      ctx.fillStyle = '#e6782f'
      ctx.fillRect(px + 340, py + 72, 24, 6)
    }),

  // The compact synth: 37 keys (C to C), then its panel of knobs in three modules.
  synth: () =>
    canvasTexture(1024, 512, (ctx) => {
      drawKeybed(ctx, SYNTH.keys, 22, NOTE.C)
      const [x, y, w, h] = SYNTH.panel
      ctx.fillStyle = '#1f2125'
      ctx.fillRect(x, y, w, h)
      // Module outlines: the panel reads as oscillators, filter, envelopes even with no words on it.
      ctx.strokeStyle = 'rgba(230, 232, 236, 0.55)'
      ctx.lineWidth = 2
      for (const [from, to] of [
        [0, 3],
        [3, 5],
        [5, 8]
      ]) {
        ctx.strokeRect(x + 12 + from * 124, y + 12, (to - from) * 124 - 16, h - 24)
      }
      const { cols, rows } = SYNTH_KNOBS
      for (let c = 0; c < cols; c++)
        for (let r = 0; r < rows; r++) knobRing(ctx, x + 66 + c * 124, y + 60 + r * 86, 19)
      ctx.fillStyle = '#ef4444'
      for (let c = 0; c < 3; c++) circle(ctx, x + 120 + c * 124, y + 30, 4)
    }),

  // A 73-key vintage electric piano runs from E to E: 43 white keys.
  keys73: () => canvasTexture(1032, 160, (ctx, w, h) => drawKeybed(ctx, [0, 0, w, h], 43, NOTE.E)),

  // A tonewheel organ's manual: a reversed preset octave, then 61 keys from C, 43 white keys in all.
  organKeys: () =>
    canvasTexture(1032, 160, (ctx, w, h) =>
      drawKeybed(ctx, [0, 0, w, h], 43, NOTE.C, { reversed: 7 })
    ),

  // A full-size piano accordion: 41 keys from F to A, 24 white keys, narrower than a piano's.
  accordionKeys: () =>
    canvasTexture(576, 96, (ctx, w, h) => drawKeybed(ctx, [0, 0, w, h], 24, NOTE.F)),

  // Black bellows with cream tape on every outer fold and metal corners: the canvas wraps once round
  // the bellows (u along the perimeter, v along its length).
  bellows: () =>
    canvasTexture(256, 480, (ctx, w, h) => {
      ctx.fillStyle = '#17171b'
      ctx.fillRect(0, 0, w, h)
      for (let k = 0; k <= BELLOWS.folds * 2; k += 2) {
        const y = h - (k / (BELLOWS.folds * 2)) * h
        ctx.fillStyle = '#e8e2d2'
        ctx.fillRect(0, y - 3, w, 6)
        ctx.fillStyle = '#c9ccd2'
        for (const u of BELLOWS_CORNERS) ctx.fillRect(u * w - 7, y - 6, 14, 12)
      }
    }),

  // Walnut, grain along the boards: the synth's cheeks and the upright's back posts.
  walnut: () =>
    canvasTexture(
      256,
      256,
      (ctx, w, h) => {
        ctx.fillStyle = '#7b4a28'
        ctx.fillRect(0, 0, w, h)
        for (let i = 0; i < 16; i++) {
          ctx.fillStyle = i % 2 ? 'rgba(255, 210, 160, 0.1)' : 'rgba(60, 28, 8, 0.14)'
          ctx.fillRect((i * 71) % w, 0, 6 + ((i * 23) % 20), h)
        }
        woodGrain(ctx, w, h, 'rgba(50, 22, 6, 0.28)', 90)
      },
      { repeat: [1, 1] }
    ),

  // The upright's back: the spruce soundboard and the ribs crossing it, which is what the audience sees.
  soundboard: () =>
    canvasTexture(512, 384, (ctx, w, h) => {
      ctx.fillStyle = '#cba26a'
      ctx.fillRect(0, 0, w, h)
      woodGrain(ctx, w, h, 'rgba(130, 85, 35, 0.2)', 90)
      ctx.strokeStyle = 'rgba(105, 66, 26, 0.22)'
      ctx.lineWidth = 6
      for (let i = 0; i < 14; i++) {
        ctx.beginPath()
        ctx.moveTo(i * 58 - 240, h)
        ctx.lineTo(i * 58 - 240 + h * 0.62, 0)
        ctx.stroke()
      }
      const tone = ctx.createRadialGradient(w / 2, h / 2, w * 0.15, w / 2, h / 2, w * 0.7)
      tone.addColorStop(0, 'rgba(0, 0, 0, 0)')
      tone.addColorStop(1, 'rgba(70, 40, 10, 0.35)')
      ctx.fillStyle = tone
      ctx.fillRect(0, 0, w, h)
    }),

  // The organ and its cabinet: a darker, redder wood, so the two read apart.
  cherry: () =>
    canvasTexture(
      256,
      256,
      (ctx, w, h) => {
        ctx.fillStyle = '#5a2614'
        ctx.fillRect(0, 0, w, h)
        for (let i = 0; i < 16; i++) {
          ctx.fillStyle = i % 2 ? 'rgba(255, 180, 130, 0.08)' : 'rgba(30, 8, 2, 0.18)'
          ctx.fillRect((i * 67) % w, 0, 5 + ((i * 29) % 18), h)
        }
        woodGrain(ctx, w, h, 'rgba(25, 6, 0, 0.3)', 90)
      },
      { repeat: [1, 1] }
    ),

  // Inside the grand, seen from above: the gold plate, the soundboard through its openings, strings,
  // dampers, tuning pins. Spans the rim's inside: bass side on the left, the keyboard end at the bottom.
  grandInside: () =>
    canvasTexture(512, 640, (ctx, w, h) => {
      ctx.fillStyle = '#c69a5a'
      ctx.fillRect(0, 0, w, h)
      woodGrain(ctx, w, h, 'rgba(120, 76, 30, 0.2)', 60)
      ctx.fillStyle = '#caa548'
      ctx.beginPath()
      ctx.rect(0, 0, w, h)
      // Openings in the plate: the even-odd fill cuts them out of the rectangle.
      for (const [x0, y0, x1, y1] of [
        [0.1, 0.18, 0.42, 0.62],
        [0.5, 0.3, 0.86, 0.62],
        [0.16, 0.06, 0.4, 0.15]
      ]) {
        ctx.roundRect(x0 * w, y0 * h, (x1 - x0) * w, (y1 - y0) * h, 26)
      }
      ctx.fill('evenodd')
      // Treble strings run straight back from the pins; the copper bass strings cross over them.
      ctx.strokeStyle = 'rgba(236, 238, 240, 0.75)'
      ctx.lineWidth = 1.2
      for (let x = 0.3 * w; x < w; x += 4) {
        ctx.beginPath()
        ctx.moveTo(x, h * 0.84)
        ctx.lineTo(x - 6, 0)
        ctx.stroke()
      }
      ctx.strokeStyle = 'rgba(190, 110, 50, 0.9)'
      ctx.lineWidth = 2.4
      for (let i = 0; i < 26; i++) {
        ctx.beginPath()
        ctx.moveTo(8 + i * 6, h * 0.84)
        ctx.lineTo(60 + i * 9, 0)
        ctx.stroke()
      }
      // Dampers over the strings, then the tuning pins in their band at the keyboard end.
      ctx.fillStyle = '#1c1c1f'
      for (let x = 0.02 * w; x < 0.97 * w; x += 9) ctx.fillRect(x, h * 0.8, 6, h * 0.035)
      ctx.fillStyle = '#5a4a2a'
      ctx.fillRect(0, h * 0.88, w, h * 0.12)
      ctx.fillStyle = '#e2e4e8'
      for (let x = 6; x < w; x += 7)
        for (const y of [0.9, 0.93, 0.96]) circle(ctx, x + (y === 0.93 ? 3 : 0), h * y, 2)
    })
})

const M = lazyRecord({
  black: () => std('#141519', 0.26, 0.4),
  grey: () => std('#8c929a', 0.4, 0.45),
  double: () => std('#ffffff', 0.45, 0, { map: TEX.double }),
  synth: () => std('#ffffff', 0.45, 0, { map: TEX.synth }),
  synthBody: () => std('#26282c', 0.45, 0.2),
  keys73: () => std('#ffffff', 0.4, 0, { map: TEX.keys73 }),
  organKeys: () => std('#ffffff', 0.4, 0, { map: TEX.organKeys }),
  accordionKeys: () => std('#ffffff', 0.4, 0, { map: TEX.accordionKeys }),
  // Steep pleats catch the room reflections at a grazing angle and turn grey: dull the reflections.
  bellows: () => std('#ffffff', 0.9, 0, { map: TEX.bellows, envMapIntensity: 0.25 }),
  walnut: () => std('#ffffff', 0.42, 0, { map: TEX.walnut }),
  cherry: () => std('#ffffff', 0.38, 0, { map: TEX.cherry }),
  grandInside: () => std('#ffffff', 0.4, 0.3, { map: TEX.grandInside }),
  soundboard: () => std('#ffffff', 0.6, 0, { map: TEX.soundboard }),
  // Pearloid red, the classic accordion finish.
  pearlRed: () => std('#a8182a', 0.28, 0.12)
})

/** UVs projected from each face's position in metres, so the wood grain keeps one scale on a slat and on a cabinet.
    The grain runs along v: up the vertical faces, along x on the horizontal ones. */
function woodUv(geometry) {
  const { position, normal, uv } = geometry.attributes
  for (let i = 0; i < position.count; i++) {
    const [nx, ny, nz] = [
      Math.abs(normal.getX(i)),
      Math.abs(normal.getY(i)),
      Math.abs(normal.getZ(i))
    ]
    const [x, y, z] = [position.getX(i), position.getY(i), position.getZ(i)]
    const [u, v] = ny >= nx && ny >= nz ? [z, x] : nx >= nz ? [z, y] : [x, y]
    uv.setXY(i, u / WOOD_TILE, v / WOOD_TILE)
  }
  return geometry
}

/** A flat outline in the xy plane laid on the floor plan: shape x stays x, shape y runs toward -z, extruded up from `y`. */
function flat(geometry, y) {
  return geometry.rotateX(-Math.PI / 2).translate(0, y, 0)
}

/** Turns a mesh so its local x, y and z axes point along `right`, `up` and their cross product. */
function orient(mesh, right, up) {
  const out = new THREE.Vector3().crossVectors(right, up)
  mesh.quaternion.setFromRotationMatrix(new THREE.Matrix4().makeBasis(right, up, out))
  return mesh
}

/** A keybed of `whites` white keys, flat on a body's top at height `y`, centred on (x, z). */
function keybed(parent, material, whites, x, y, z, depth = 0.155) {
  return add(
    parent,
    new THREE.PlaneGeometry(whites * WHITE_KEY, depth),
    material,
    x,
    y,
    z,
    -Math.PI / 2
  )
}

/** A padded piano bench, its length along x. */
function pianoBench(
  parent,
  x,
  z,
  { width = 0.76, depth = 0.36, height = 0.5, frame = MAT.blackLacquer } = {}
) {
  add(parent, rboxG(width, 0.07, depth, 0.01), frame, x, height - 0.075, z)
  add(parent, rboxG(width - 0.02, 0.05, depth - 0.02, 0.018), MAT.tolex, x, height - 0.025, z)
  for (const sx of [-1, 1]) {
    for (const sz of [-1, 1]) {
      add(
        parent,
        cylG(0.024, 0.017, height - 0.11, 10),
        frame,
        x + sx * (width / 2 - 0.05),
        (height - 0.11) / 2,
        z + sz * (depth / 2 - 0.05)
      )
    }
  }
}

const A_FRAME = { x: 0.44, apexY: 1.05, apexZ: -0.1, front: 0.26, back: -0.42, lowerY: 0.765 }
const UPPER_ARM = { from: [1.085, 0.1], to: [1.185, -0.3] }

/** z of an A-frame leg at height y, from its foot at z = `foot` to the apex. */
function legZ(foot, y) {
  return foot + ((A_FRAME.apexZ - foot) * (y - 0.02)) / (A_FRAME.apexY - 0.02)
}

/** A two-tier A-frame stand: two A-shaped sides, a lower tier of arms through both legs, an upper tier tilted toward the player. */
function aFrameStand(parent) {
  const { apexY, apexZ, front, back, lowerY } = A_FRAME
  for (const side of [-1, 1]) {
    const x = side * A_FRAME.x
    for (const foot of [front, back]) {
      tube(parent, [x, 0.02, foot], [x, apexY, apexZ], 0.017, MAT.steel, 10)
      add(parent, rboxG(0.05, 0.03, 0.09, 0.008), MAT.rubber, x, 0.015, foot)
    }
    add(parent, rboxG(0.06, 0.07, 0.07, 0.01), MAT.plastic, x, apexY, apexZ)
    // The lower tier: an arm clamped to both legs, a rubber pad on it, an end stop toward the player.
    tube(parent, [x, lowerY, -0.22], [x, lowerY, 0.25], 0.013, MAT.steel, 10)
    for (const foot of [front, back])
      add(parent, boxG(0.05, 0.045, 0.045), MAT.plastic, x, lowerY, legZ(foot, lowerY))
    add(parent, boxG(0.032, 0.008, 0.34), MAT.rubber, x, lowerY + 0.016, 0.04)
    tube(parent, [x, lowerY, 0.25], [x, lowerY + 0.05, 0.255], 0.011, MAT.rubber)
    // The upper tier: a post up from the apex to a pivot, the arm tilted toward the player.
    const [[fromY, fromZ], [toY, toZ]] = [UPPER_ARM.from, UPPER_ARM.to]
    const pivotY = fromY + ((toY - fromY) * (apexZ - fromZ)) / (toZ - fromZ)
    tube(parent, [x, apexY, apexZ], [x, pivotY, apexZ], 0.013, MAT.steel, 10)
    add(parent, cylG(0.026, 0.026, 0.05, 14), MAT.plastic, x, pivotY, apexZ, 0, 0, Math.PI / 2)
    tube(parent, [x, fromY, fromZ], [x, toY, toZ], 0.013, MAT.steel, 10)
    tube(parent, [x, fromY, fromZ], [x, fromY + 0.045, fromZ + 0.012], 0.011, MAT.rubber)
  }
  tube(parent, [-A_FRAME.x, apexY, apexZ], [A_FRAME.x, apexY, apexZ], 0.016, MAT.steel, 10)
  tube(
    parent,
    [-A_FRAME.x, 0.32, legZ(back, 0.32)],
    [A_FRAME.x, 0.32, legZ(back, 0.32)],
    0.014,
    MAT.steel,
    10
  )
}

/** An 88-key stage piano: keys in front between two end blocks, a raised control strip behind them. */
function stagePiano(parent, y, z) {
  const w = 1.32
  const d = 0.34
  const h = 0.115
  const top = y + h
  add(parent, rboxG(w, h, d, 0.014), M.black, 0, y + h / 2, z)
  const keysD = 0.155
  const keysW = 52 * WHITE_KEY
  const keysZ = z + d / 2 - 0.012 - keysD / 2
  keybed(parent, MAT.keys, 52, 0, top + 0.001, keysZ, keysD)
  for (const side of [-1, 1])
    add(
      parent,
      boxG((w - keysW) / 2 - 0.006, 0.016, keysD + 0.012),
      M.black,
      (side * (w + keysW)) / 4,
      top + 0.006,
      keysZ + 0.006
    )
  const panelD = d - keysD - 0.026
  const panelZ = z - d / 2 + 0.008 + panelD / 2
  add(parent, boxG(w - 0.016, 0.018, panelD), M.black, 0, top + 0.007, panelZ)
  const panelTop = top + 0.016
  add(
    parent,
    planeIn(w - 0.06, panelD - 0.022, TEX.double, DOUBLE.piano),
    M.double,
    0,
    panelTop + 0.0005,
    panelZ,
    -Math.PI / 2
  )
  // Knob caps over the three painted rings at the left end, standing proud for the plan.
  const at = (px, py) => [
    ((px - DOUBLE.piano[0]) / DOUBLE.piano[2] - 0.5) * (w - 0.06),
    panelZ + ((py - DOUBLE.piano[1]) / DOUBLE.piano[3] - 0.5) * (panelD - 0.022)
  ]
  for (let i = 0; i < 3; i++) {
    const [kx, kz] = at(50 + i * 46, DOUBLE.piano[1] + 50)
    add(parent, cylG(0.009, 0.01, 0.014, 14), MAT.plastic, kx, panelTop + 0.007, kz)
  }
}

/** A 61-key synth built on its bottom face at the origin: wheels at the left, a panel of sliders and knobs behind the keys. */
function synth61(parent) {
  const w = 1.0
  const d = 0.32
  const h = 0.08
  add(parent, rboxG(w, h, d, 0.012), M.grey, 0, h / 2, 0)
  const keysD = 0.155
  // From the left: a cheek, the wheel well, the keys, a cheek.
  const keysX = -w / 2 + 0.025 + 0.1 + (36 * WHITE_KEY) / 2
  const keysZ = d / 2 - 0.01 - keysD / 2
  add(
    parent,
    planeIn(36 * WHITE_KEY, keysD, TEX.double, DOUBLE.keys),
    M.double,
    keysX,
    h + 0.001,
    keysZ,
    -Math.PI / 2
  )
  for (const x of [-0.445, -0.405])
    add(parent, cylG(0.027, 0.027, 0.015, 20), MAT.plastic, x, h, keysZ + 0.01, 0, 0, Math.PI / 2)
  const panelD = d - keysD - 0.03
  const panelZ = -d / 2 + 0.012 + panelD / 2
  add(parent, boxG(w - 0.016, 0.02, panelD), M.grey, 0, h + 0.008, panelZ)
  const panelTop = h + 0.018
  add(
    parent,
    planeIn(w - 0.04, panelD - 0.016, TEX.double, DOUBLE.synth),
    M.double,
    0,
    panelTop + 0.0005,
    panelZ,
    -Math.PI / 2
  )
  const [, , rw, rh] = DOUBLE.synth
  for (let i = 0; i < 6; i++) {
    for (let j = 0; j < 2; j++) {
      const kx = ((620 + i * 56) / rw - 0.5) * (w - 0.04)
      const kz = panelZ + ((52 + j * 62) / rh - 0.5) * (panelD - 0.016)
      add(parent, cylG(0.0095, 0.011, 0.016, 14), MAT.plastic, kx, panelTop + 0.008, kz)
    }
  }
}

/** « Clavier double (stand 2 niveaux) »: an 88-key stage piano below, a 61-key synth above it tilted toward the player. */
function buildDoubleKeyboard(root) {
  const inner = facingUpstage(root)
  aFrameStand(inner)
  stagePiano(inner, A_FRAME.lowerY + 0.021, 0.04)
  const [[fromY, fromZ], [toY, toZ]] = [UPPER_ARM.from, UPPER_ARM.to]
  const slope = Math.atan2(toY - fromY, fromZ - toZ)
  const upper = new THREE.Group()
  const z = -0.1
  upper.position.set(0, fromY + (fromZ - z) * Math.tan(slope) + 0.019, z)
  upper.rotation.x = slope
  inner.add(upper)
  synth61(upper)
}

// The rim seen from above, in metres: x across (bass side at -0.75), u from the key slip toward the tail.
const GRAND_BENTSIDE = [
  [0.73, 0.75],
  [0.66, 0.9],
  [0.55, 1.05],
  [0.43, 1.2],
  [0.32, 1.35],
  [0.23, 1.5],
  [0.15, 1.65],
  [0.07, 1.8],
  [-0.02, 1.92],
  [-0.14, 2.02],
  [-0.3, 2.08],
  [-0.46, 2.095],
  [-0.6, 2.05],
  [-0.7, 1.96],
  [-0.75, 1.85]
]
const GRAND_LENGTH = 2.1

/** The grand's outline from `front` (metres from the key slip) round the tail, as shape points: y = u - 1.05. */
function grandOutline(front) {
  const toShape = ([x, u]) => new THREE.Vector2(x, u - GRAND_LENGTH / 2)
  const shape = new THREE.Shape()
  shape.moveTo(...toShape([-0.75, front]).toArray())
  shape.lineTo(...toShape([0.75, front]).toArray())
  shape.lineTo(...toShape([0.75, 0.6]).toArray())
  shape.splineThru(GRAND_BENTSIDE.map(toShape))
  const points = shape.getPoints(4)
  if (points.at(-1).distanceTo(points[0]) < 1e-6) points.pop()
  return points
}

/** An outline moved inward by `distance`, mitred at its corners: the inside of a rim. */
function insetOutline(points, distance) {
  const clockwise = THREE.ShapeUtils.isClockWise(points)
  const n = points.length
  const normal = (a, b) => {
    const t = new THREE.Vector2().subVectors(b, a).normalize()
    return clockwise ? new THREE.Vector2(t.y, -t.x) : new THREE.Vector2(-t.y, t.x)
  }
  return points.map((point, i) => {
    const before = normal(points[(i - 1 + n) % n], point)
    const after = normal(point, points[(i + 1) % n])
    const mitre = before.clone().add(after).normalize()
    const length = distance / Math.max(0.5, mitre.dot(before))
    return point.clone().addScaledVector(mitre, length)
  })
}

/** « Piano à queue »: a 2.1 m grand, its lid open on the long prop stick, and its bench. */
function buildGrandPiano(root) {
  const model = new THREE.Group()
  root.add(model)
  // Built as the pianist sees it (pianist at +z, tail toward -z, the curved treble side at +x), then turned a
  // quarter: the pianist ends up at -x with their right side, and the lid's opening, toward the audience.
  const piano = new THREE.Group()
  piano.rotation.y = -Math.PI / 2
  model.add(piano)
  const lacquer = MAT.blackLacquer
  const caseBottom = 0.6
  const rimTop = 0.99
  const plateY = 0.875
  const zOf = (u) => GRAND_LENGTH / 2 - u

  const outline = grandOutline(0.25)
  const inside = insetOutline(outline, 0.035)
  add(piano, flat(slab(outline, plateY - caseBottom), caseBottom), lacquer)
  const rim = new THREE.Shape(outline)
  rim.holes.push(new THREE.Path(inside))
  add(
    piano,
    flat(new THREE.ExtrudeGeometry(rim, { depth: rimTop - plateY, bevelEnabled: false }), plateY),
    lacquer
  )
  add(piano, flat(slab(inside, 0.003, { uv: outlineUv(inside) }), plateY), M.grandInside)

  // The lid from behind the music desk, hinged along the straight bass side, on its long stick.
  const lidAngle = 0.6
  const lid = new THREE.Group()
  lid.position.set(-0.75, rimTop, 0)
  lid.rotation.z = lidAngle
  piano.add(lid)
  add(lid, flat(slab(grandOutline(0.52), 0.022), 0).translate(0.75, 0, 0), lacquer)
  const stickBase = [0.565, rimTop, zOf(1.0)]
  const stickTop = [
    -0.75 + Math.cos(lidAngle) * 1.16,
    rimTop + Math.sin(lidAngle) * 1.16 - 0.012,
    zOf(1.0)
  ]
  tube(piano, stickBase, stickTop, 0.012, lacquer, 8)
  for (const u of [0.7, 1.45])
    add(piano, boxG(0.03, 0.02, 0.07), MAT.gold, -0.75, rimTop + 0.005, zOf(u))

  // The keyboard: key bed, keys, key slip, the cheeks either side, the fallboard folded back, the music desk.
  add(piano, boxG(1.36, 0.08, 0.25), lacquer, 0, 0.665, zOf(0.125))
  keybed(piano, MAT.keys, 52, 0, 0.706, zOf(0.095), 0.15)
  add(piano, boxG(1.36, 0.036, 0.02), lacquer, 0, 0.69, zOf(0.01))
  for (const side of [-1, 1])
    add(piano, rboxG(0.07, 0.17, 0.26, 0.01), lacquer, side * 0.715, 0.705, zOf(0.13))
  add(piano, boxG(1.36, 0.08, 0.05), lacquer, 0, 0.745, zOf(0.225))
  const desk = add(
    piano,
    rboxG(0.8, 0.27, 0.018, 0.006),
    lacquer,
    0,
    rimTop + 0.15,
    zOf(0.4),
    -0.22
  )
  desk.position.z -= 0.03
  add(piano, boxG(0.8, 0.02, 0.06), lacquer, 0, rimTop + 0.01, zOf(0.38))

  // Three legs on brass casters, and the pedal lyre under the keyboard.
  for (const [x, u] of [
    [-0.62, 0.36],
    [0.62, 0.36],
    [-0.42, 1.85]
  ]) {
    const z = zOf(u)
    add(piano, boxG(0.13, 0.07, 0.13), lacquer, x, caseBottom - 0.035, z)
    add(piano, cylG(0.055, 0.04, 0.44, 12), lacquer, x, 0.31, z)
    add(piano, cylG(0.046, 0.046, 0.035, 12), MAT.gold, x, 0.075, z)
    add(piano, cylG(0.032, 0.032, 0.026, 14), MAT.gold, x, 0.032, z, 0, 0, Math.PI / 2)
  }
  const lyreZ = zOf(0.42)
  for (const x of [-0.07, 0.07])
    add(piano, boxG(0.03, caseBottom - 0.09, 0.04), lacquer, x, (caseBottom + 0.09) / 2, lyreZ)
  add(piano, rboxG(0.3, 0.07, 0.13, 0.012), lacquer, 0, 0.06, lyreZ)
  for (const x of [-0.065, 0, 0.065])
    add(piano, boxG(0.03, 0.012, 0.11), MAT.gold, x, 0.055, lyreZ + 0.1)
  tube(piano, [0, 0.08, lyreZ - 0.06], [0, caseBottom, zOf(0.95)], 0.012, lacquer, 8)

  pianoBench(piano, 0, zOf(-0.42))
  centreFootprint(model)
}

/** « Piano droit »: a 1.5 m upright in black lacquer, its back to the audience showing the soundboard and posts, its bench. */
function buildUprightPiano(root) {
  const model = new THREE.Group()
  root.add(model)
  const inner = facingUpstage(model)
  // Seen from behind, a wood case reads as a cupboard; the lacquer says piano before any detail does.
  const wood = MAT.blackLacquer
  const W = 1.5
  // The case: two sides, the body between them, the plinth, the lid.
  for (const side of [-1, 1])
    add(inner, boxG(0.04, 1.22, 0.32), wood, side * (W / 2 - 0.02), 0.61, -0.15)
  add(inner, boxG(W - 0.08, 1.2, 0.27), wood, 0, 0.62, -0.165)
  add(inner, boxG(W, 0.05, 0.32), MAT.panel, 0, 0.025, -0.15)
  add(inner, boxG(W + 0.02, 0.03, 0.36), wood, 0, 1.235, -0.14)
  // Below the keys: the kick board and the pedals.
  add(inner, boxG(W - 0.08, 0.56, 0.02), wood, 0, 0.33, 0.0)
  for (const x of [-0.07, 0, 0.07]) add(inner, boxG(0.03, 0.012, 0.1), MAT.gold, x, 0.075, 0.05)
  // The toes and the arms either side of the keys, a slim pillar between them.
  for (const side of [-1, 1]) {
    const x = side * (W / 2 - 0.05)
    add(inner, boxG(0.07, 0.07, 0.3), wood, x, 0.035, 0.15)
    add(inner, boxG(0.07, 0.17, 0.31), wood, x, 0.705, 0.155)
    add(inner, cylG(0.024, 0.02, 0.55, 10), wood, x, 0.345, 0.265)
  }
  // The keys on their bed, the key slip, the fallboard folded up into the case.
  add(inner, boxG(W - 0.16, 0.07, 0.3), wood, 0, 0.665, 0.15)
  keybed(inner, MAT.keys, 52, 0, 0.7005, 0.2, 0.15)
  add(inner, boxG(W - 0.16, 0.035, 0.015), wood, 0, 0.69, 0.3)
  add(inner, boxG(W - 0.16, 0.1, 0.1), wood, 0, 0.75, 0.07)
  // The upper panel above the keys, with its music ledge.
  add(inner, boxG(W - 0.08, 0.42, 0.04), wood, 0, 1.01, 0.02)
  add(inner, boxG(1.0, 0.025, 0.06), wood, 0, 0.83, 0.07)
  // The back, toward the audience: the ribbed soundboard behind four back posts. No rails across it: framed
  // on four sides, the panels read as cupboard doors.
  add(inner, new THREE.PlaneGeometry(W - 0.08, 1.12), M.soundboard, 0, 0.66, -0.3015, 0, Math.PI)
  for (const x of [-0.53, -0.18, 0.18, 0.53])
    add(inner, woodUv(boxG(0.11, 1.17, 0.05)), M.walnut, x, 0.635, -0.33)
  pianoBench(inner, 0, 0.64, { frame: wood })
  centreFootprint(model)
}

const DRAWBAR_TIPS = [
  'brown',
  'brown',
  'white',
  'white',
  'black',
  'white',
  'black',
  'black',
  'white'
]

/** A turned leg, from the floor up to `height`. */
function turnedLeg(height) {
  const profile = [
    [0.001, 0],
    [0.024, 0],
    [0.027, 0.02],
    [0.019, 0.05],
    [0.022, 0.12],
    [0.031, 0.3],
    [0.034, height - 0.09],
    [0.024, height - 0.07],
    [0.04, height - 0.05],
    [0.04, height],
    [0.001, height]
  ]
  return new THREE.LatheGeometry(
    profile.map(([r, y]) => new THREE.Vector2(r, y)),
    12
  )
}

/** The rotary speaker cabinet, its front toward +z: louvres round the horn at the top and the drum at the bottom. */
function rotaryCabinet(parent, x, z) {
  const w = 0.56
  const d = 0.5
  const h = 1.0
  add(parent, boxG(w - 0.05, 0.06, d - 0.05), MAT.plastic, x, 0.03, z)
  add(parent, woodUv(boxG(w, h - 0.085, d)), M.cherry, x, 0.06 + (h - 0.085) / 2, z)
  add(parent, woodUv(boxG(w + 0.02, 0.025, d + 0.02)), M.cherry, x, h - 0.0125, z)
  for (const [centre, height] of [
    [0.835, 0.2],
    [0.245, 0.22]
  ]) {
    const slatY = (i) => centre - height / 2 + ((i + 0.5) * height) / 5
    add(
      parent,
      new THREE.PlaneGeometry(w - 0.08, height),
      MAT.plastic,
      x,
      centre,
      z + d / 2 + 0.001
    )
    for (let i = 0; i < 5; i++)
      add(
        parent,
        woodUv(boxG(w - 0.08, 0.02, 0.012)),
        M.cherry,
        x,
        slatY(i),
        z + d / 2 + 0.008,
        -0.55
      )
    for (const side of [-1, 1]) {
      add(
        parent,
        new THREE.PlaneGeometry(d - 0.08, height),
        MAT.plastic,
        x + side * (w / 2 + 0.001),
        centre,
        z,
        0,
        (side * Math.PI) / 2
      )
      for (let i = 0; i < 5; i++)
        add(
          parent,
          woodUv(boxG(0.012, 0.02, d - 0.08)),
          M.cherry,
          x + side * (w / 2 + 0.008),
          slatY(i),
          z,
          0,
          0,
          side * 0.55
        )
    }
  }
}

/** « Orgue et cabine rotative »: a two-manual tonewheel console on four legs, drawbars, pedalboard, bench, and its rotary cabinet. */
function buildOrgan(root) {
  const model = new THREE.Group()
  root.add(model)
  const inner = facingUpstage(model)
  const wood = M.cherry
  const W = 1.22
  const deskW = W - 0.09
  // The cabinet between two cheeks that step down over the manuals, on four turned legs.
  add(inner, woodUv(boxG(deskW, 0.5, 0.28)), wood, 0, 0.75, -0.22)
  const cheek = [
    [-0.375, 0.48],
    [0.04, 0.48],
    [0.04, 0.64],
    [0.27, 0.68],
    [0.27, 0.81],
    [0.1, 0.83],
    [0.1, 0.92],
    [-0.05, 1.0],
    [-0.375, 1.0]
  ]
  for (const side of [-1, 1])
    add(inner, woodUv(profileX(cheek, 0.045)), wood, side * (W / 2 - 0.0225), 0, 0)
  for (const x of [-0.57, 0.57])
    for (const z of [-0.32, 0.0]) add(inner, woodUv(turnedLeg(0.48)), wood, x, 0, z)
  add(inner, woodUv(boxG(W + 0.03, 0.025, 0.33)), wood, 0, 1.0125, -0.215)
  add(inner, woodUv(rboxG(0.9, 0.2, 0.02, 0.006)), wood, 0, 1.13, -0.17, -0.18)
  // The upper manual, then the lower one stepped down toward the player.
  add(inner, woodUv(boxG(deskW, 0.17, 0.165)), wood, 0, 0.805, 0.0025)
  keybed(inner, M.organKeys, 43, 0, 0.8905, 0.005, 0.15)
  add(inner, woodUv(boxG(deskW, 0.11, 0.165)), wood, 0, 0.735, 0.1675)
  keybed(inner, M.organKeys, 43, 0, 0.7905, 0.17, 0.15)
  // The drawbars come out of the cabinet's face above the upper manual, pulled toward the player:
  // two sets of nine for each manual, two for the pedals in the middle.
  add(inner, boxG(deskW, 0.05, 0.004), MAT.plastic, 0, 0.935, -0.076)
  const pulled = [
    8, 8, 6, 0, 0, 0, 0, 0, 0, 8, 6, 8, 4, 0, 0, 0, 0, 0, 5, 3, 6, 8, 4, 0, 0, 0, 0, 0, 0, 0, 8, 8,
    8, 0, 0, 0, 0, 0, 6, 2
  ]
  const tipMaterial = { brown: MAT.mahogany, white: MAT.whitePlastic, black: MAT.plastic }
  let index = 0
  const drawbar = (x, tip) => {
    const length = 0.012 + pulled[index++ % pulled.length] * 0.008
    add(inner, boxG(0.008, 0.007, length), MAT.plastic, x, 0.935, -0.074 + length / 2)
    add(inner, boxG(0.015, 0.016, 0.012), tipMaterial[tip], x, 0.935, -0.074 + length + 0.006)
  }
  for (const centre of [-0.42, -0.22, 0.2, 0.4])
    DRAWBAR_TIPS.forEach((tip, i) => {
      drawbar(centre + (i - 4) * 0.021, tip)
    })
  drawbar(-0.012, 'brown')
  drawbar(0.012, 'white')
  // The pedalboard: 25 pedals, 15 naturals and 10 raised sharps toward the console, the expression pedal on the right.
  add(inner, woodUv(boxG(0.94, 0.04, 0.6)), wood, 0, 0.02, 0.31)
  for (let i = 0; i < 15; i++) {
    const x = -0.43 + i * 0.0614
    add(inner, boxG(0.042, 0.03, 0.5), MAT.maple, x, 0.055, 0.33)
    if (i < 14 && BLACK_AFTER[i % 7])
      add(inner, boxG(0.028, 0.05, 0.15), MAT.plastic, x + 0.0307, 0.075, 0.13)
  }
  add(inner, boxG(0.07, 0.07, 0.07), MAT.plastic, 0.2, 0.085, 0.03)
  add(inner, rboxG(0.1, 0.025, 0.22, 0.008), MAT.plastic, 0.2, 0.15, 0.12, 0.2)
  // The bench, high enough for the feet to play the pedals, its sides clear of the pedalboard.
  add(inner, woodUv(rboxG(1.06, 0.05, 0.35, 0.012)), wood, 0, 0.635, 0.66)
  for (const side of [-1, 1])
    add(inner, woodUv(boxG(0.04, 0.61, 0.3)), wood, side * 0.5, 0.305, 0.66)
  // The cabinet stands beside the console, on the audience's right, its louvres toward the audience.
  rotaryCabinet(model, 1.06, 0.14)
  tube(model, [0.5, 0.012, 0.3], [0.8, 0.012, 0.2], 0.009, MAT.plastic)
  centreFootprint(model)
}

/** « Piano électrique »: a 73-key vintage electric piano, flat black lid, four chrome legs, its sustain pedal linked under it. */
function buildElectricPiano(root, { values }) {
  const tolex = coveringMaterial(values.finish) ?? MAT.tolex
  const model = new THREE.Group()
  root.add(model)
  const inner = facingUpstage(model)
  const W = 1.14
  const D = 0.56
  const bottom = 0.62
  for (const sx of [-1, 1]) {
    for (const sz of [-1, 1]) {
      const top = [sx * 0.49, bottom, sz * 0.2]
      const foot = [sx * 0.525, 0.012, sz * 0.235]
      add(inner, cylG(0.026, 0.026, 0.014, 14), MAT.chrome, top[0], bottom - 0.007, top[2])
      tube(inner, top, foot, 0.0125, MAT.chrome, 12)
      add(inner, cylG(0.018, 0.018, 0.024, 12), MAT.rubber, foot[0], 0.012, foot[2])
    }
  }
  // The tolex case; the keys in front, between raised cheeks; the name rail; the flat lid over the harp, kept
  // low so the thumbnail, seen from the audience, still catches the white keys beyond it.
  const keysTop = bottom + 0.12
  add(inner, rboxG(W, 0.12, D, 0.014), tolex, 0, bottom + 0.06, 0)
  const keysW = 43 * WHITE_KEY
  keybed(inner, M.keys73, 43, 0, keysTop + 0.001, 0.19, 0.155)
  for (const side of [-1, 1])
    add(
      inner,
      rboxG((W - keysW) / 2, 0.05, 0.2, 0.01),
      tolex,
      (side * (W + keysW)) / 4,
      keysTop + 0.015,
      0.18
    )
  add(inner, boxG(keysW, 0.022, 0.025), MAT.silver, 0, keysTop + 0.011, 0.1)
  add(inner, rboxG(W, 0.03, 0.36, 0.01), tolex, 0, keysTop + 0.0, -0.1)
  add(inner, rboxG(W - 0.01, 0.008, 0.355, 0.004), MAT.blackLacquer, 0, keysTop + 0.019, -0.1)
  // Metal corners, the road-case detail of a vintage stage piano.
  for (const sx of [-1, 1]) {
    for (const [y, z] of [
      [bottom + 0.012, -D / 2 + 0.012],
      [bottom + 0.012, D / 2 - 0.012],
      [keysTop + 0.004, -D / 2 + 0.012]
    ]) {
      add(inner, rboxG(0.036, 0.036, 0.036, 0.008), MAT.chrome, sx * (W / 2 - 0.012), y, z)
    }
  }
  // The sustain pedal on the floor and its push rod up into the case.
  const pedalX = 0.14
  add(inner, rboxG(0.1, 0.03, 0.26, 0.008), MAT.silver, pedalX, 0.015, 0.2)
  add(inner, rboxG(0.075, 0.014, 0.19, 0.005), MAT.rubber, pedalX, 0.045, 0.2, 0.12)
  tube(inner, [pedalX, 0.05, 0.12], [pedalX, bottom, 0.12], 0.005, MAT.chrome, 8)
  centreFootprint(model)
}

/**
 * « Synthétiseur »: a compact 37-key analog synth with wooden cheeks, on a single-tier column stand, or
 * alone (#1539).
 */
function buildSynth(root, { variant = null, values }) {
  const model = new THREE.Group()
  root.add(model)
  const inner = facingUpstage(model)
  const base = isOnStand(VARIANTS.synth, variant) ? 0.8025 : 0
  if (base) synthStand(inner)
  synth(inner, base, finishMaterial(values.finish) ?? M.synthBody)
  centreFootprint(model)
}

/** A column stand: a cross foot, a telescopic column, two arms. */
function synthStand(inner) {
  add(inner, rboxG(0.64, 0.035, 0.06, 0.012), MAT.plastic, 0, 0.0175, -0.06)
  add(inner, rboxG(0.06, 0.035, 0.5, 0.012), MAT.plastic, 0, 0.0175, 0.0)
  for (const x of [-0.31, 0.31])
    add(inner, cylG(0.022, 0.022, 0.012, 12), MAT.rubber, x, 0.006, -0.06)
  tube(inner, [0, 0.03, -0.06], [0, 0.48, -0.06], 0.026, MAT.plastic, 14)
  add(inner, cylG(0.032, 0.032, 0.05, 14), MAT.plastic, 0, 0.49, -0.06)
  tube(inner, [0, 0.5, -0.06], [0, 0.76, -0.06], 0.019, MAT.steel, 14)
  add(inner, boxG(0.46, 0.035, 0.05), MAT.plastic, 0, 0.775, -0.06)
  for (const x of [-0.21, 0.21]) add(inner, boxG(0.04, 0.025, 0.38), MAT.plastic, x, 0.79, 0.0)
}

/** The synth, its underside at `base`: a `body` sunk at the front for the keys, a panel rising behind. */
function synth(inner, base, body) {
  const width = 0.617
  const profile = [
    [0.18, 0],
    [0.18, 0.04],
    [0.026, 0.04],
    [0.02, 0.07],
    [-0.18, 0.098],
    [-0.18, 0]
  ]
  add(inner, profileX(profile, width), body, 0, base, 0)
  const cheek = [
    [0.19, 0],
    [0.19, 0.052],
    [0.16, 0.058],
    [0.03, 0.084],
    [-0.17, 0.112],
    [-0.19, 0.106],
    [-0.19, 0]
  ]
  for (const side of [-1, 1])
    add(inner, woodUv(profileX(cheek, 0.028)), M.walnut, side * (width / 2 + 0.014), base, 0)
  const keysW = 22 * WHITE_KEY
  const keysX = width / 2 - keysW / 2
  add(
    inner,
    planeIn(keysW, 0.15, TEX.synth, SYNTH.keys),
    M.synth,
    keysX,
    base + 0.0405,
    0.102,
    -Math.PI / 2
  )
  // Pitch and mod wheels in the well left of the keys.
  for (const x of [-0.285, -0.245])
    add(inner, cylG(0.026, 0.026, 0.015, 20), MAT.rubber, x, base + 0.04, 0.1, 0, 0, Math.PI / 2)
  // The panel, tilted toward the player, and its knob caps over the painted rings.
  const tilt = Math.atan2(0.028, 0.2)
  const panel = new THREE.Group()
  panel.position.set(0, base + 0.084, -0.08)
  panel.rotation.x = tilt
  inner.add(panel)
  const panelDepth = 0.2 / Math.cos(tilt)
  add(
    panel,
    planeIn(width - 0.012, panelDepth - 0.01, TEX.synth, SYNTH.panel),
    M.synth,
    0,
    0.0005,
    0,
    -Math.PI / 2
  )
  const [, , pw, ph] = SYNTH.panel
  for (let c = 0; c < SYNTH_KNOBS.cols; c++) {
    for (let r = 0; r < SYNTH_KNOBS.rows; r++) {
      const kx = ((66 + c * 124) / pw - 0.5) * (width - 0.012)
      const kz = ((60 + r * 86) / ph - 0.5) * (panelDepth - 0.01)
      add(panel, cylG(0.0115, 0.013, 0.018, 14), MAT.silver, kx, 0.009, kz)
    }
  }
}

/** Pleated bellows along x from x0 to x1: rings alternately at full size and drawn in by `depth`, flat-shaded. */
function bellowsGeometry(x0, x1, depth) {
  const { hy, hz } = BELLOWS
  const ring = (k) => {
    const inset = k % 2 ? depth : 0
    const a = hy - inset
    const b = hz - inset
    const x = x0 + ((x1 - x0) * k) / (2 * BELLOWS.folds)
    return [
      [x, a, b],
      [x, a, -b],
      [x, -a, -b],
      [x, -a, b],
      [x, a, b]
    ]
  }
  const positions = []
  const uvs = []
  for (let k = 0; k < 2 * BELLOWS.folds; k++) {
    const near = ring(k)
    const far = ring(k + 1)
    const v0 = k / (2 * BELLOWS.folds)
    const v1 = (k + 1) / (2 * BELLOWS.folds)
    for (let j = 0; j < 4; j++) {
      const quad = [
        [near[j], BELLOWS_CORNERS[j], v0],
        [near[j + 1], BELLOWS_CORNERS[j + 1], v0],
        [far[j + 1], BELLOWS_CORNERS[j + 1], v1],
        [far[j], BELLOWS_CORNERS[j], v1]
      ]
      for (const i of [0, 2, 1, 0, 3, 2]) {
        positions.push(...quad[i][0])
        uvs.push(quad[i][1], quad[i][2])
      }
    }
  }
  const geometry = new THREE.BufferGeometry()
  geometry.setAttribute('position', new THREE.Float32BufferAttribute(positions, 3))
  geometry.setAttribute('uv', new THREE.Float32BufferAttribute(uvs, 2))
  geometry.computeVertexNormals()
  return geometry
}

/** « Accordéon »: a piano accordion standing on a chair, bellows half open, the keyboard toward the player's right. */
function buildAccordion(root) {
  const seat = chair(root)
  // Built as worn by a player facing the audience: treble side (right hand) at -x, bass side at +x. Left on the
  // seat turned a little, so the thumbnail sees the grille and the piano keys together.
  const acc = new THREE.Group()
  acc.position.set(0, seat, 0)
  acc.rotation.y = 1.05
  root.add(acc)
  const height = 0.42
  const treble = [-0.19, -0.095]
  const bass = [0.075, 0.185]
  add(
    acc,
    rboxG(treble[1] - treble[0], height, 0.19, 0.012),
    M.pearlRed,
    (treble[0] + treble[1]) / 2,
    height / 2 + 0.008,
    0
  )
  add(
    acc,
    rboxG(bass[1] - bass[0], height, 0.19, 0.012),
    M.pearlRed,
    (bass[0] + bass[1]) / 2,
    height / 2 + 0.008,
    0
  )
  for (const x of [treble[0] + 0.03, treble[1] - 0.02, bass[0] + 0.02, bass[1] - 0.03])
    add(acc, boxG(0.02, 0.008, 0.16), MAT.tolex, x, 0.004, 0)
  const bellows = add(
    acc,
    bellowsGeometry(treble[1], bass[0], 0.009),
    M.bellows,
    0,
    height / 2 + 0.008,
    0
  )
  bellows.name = 'bellows'
  // The treble grille on the front, the keyboard on the outer side: key tops toward -x, low notes at the top.
  add(
    acc,
    new THREE.PlaneGeometry(0.08, 0.25),
    MAT.chrome,
    (treble[0] + treble[1]) / 2,
    0.29,
    0.0955
  )
  const keys = add(
    acc,
    new THREE.PlaneGeometry(0.4, 0.1),
    M.accordionKeys,
    treble[0] - 0.0185,
    height / 2 + 0.008,
    -0.03
  )
  orient(keys, new THREE.Vector3(0, -1, 0), new THREE.Vector3(0, 0, 1))
  add(acc, boxG(0.018, 0.4, 0.11), MAT.whitePlastic, treble[0] - 0.009, height / 2 + 0.008, -0.03)
  // The bass buttons on the outer side, in staggered rows, under the bass strap.
  const boardX = bass[1] + 0.001
  for (let column = 0; column < 6; column++) {
    for (let row = 0; row < 12; row++) {
      const y = 0.07 + row * 0.026 + column * 0.006
      const z = -0.062 + column * 0.023
      add(
        acc,
        cylG(0.0055, 0.0055, 0.01, 6),
        MAT.whitePlastic,
        boardX + 0.004,
        y,
        z,
        0,
        0,
        -Math.PI / 2
      )
    }
  }
  add(acc, boxG(0.012, 0.36, 0.045), MAT.tolex, boardX + 0.02, height / 2 + 0.008, 0.075)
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

/** « Clavier »: a stage keyboard on an X stand, or alone (#1539). */
function buildKeyboard(root, { variant = null, values }) {
  const inner = facingUpstage(root)
  const y = isOnStand(VARIANTS.keyboard, variant) ? 0.85 : 0
  if (y) buildKeyboardStand(inner)
  keyboard(inner, y, finishMaterial(values.finish) ?? MAT.keyboardBody)
}

/** The keyboard, its `body` and its underside at `y`. */
function keyboard(inner, y, body) {
  add(inner, rboxG(1.3, 0.11, 0.34, 0.015), body, 0, y + 0.055, 0)
  add(inner, new THREE.PlaneGeometry(1.2, 0.165), MAT.keys, 0, y + 0.111, 0.075, -Math.PI / 2)
  add(inner, new THREE.PlaneGeometry(1.2, 0.1), MAT.panel, 0, y + 0.111, -0.1, -Math.PI / 2)
  for (let i = 0; i < 9; i++)
    add(inner, cylG(0.011, 0.012, 0.016, 12), MAT.whitePlastic, -0.5 + i * 0.07, y + 0.12, -0.1)
  add(inner, new THREE.PlaneGeometry(0.16, 0.05), MAT.ledBlue, 0.38, y + 0.113, -0.1, -Math.PI / 2)
}

/** None of this family's models takes the element's colour. */
export const COLOURED = []

export const BUILDERS = {
  keyboard: buildKeyboard,
  keyboard_stand: buildKeyboardStand,
  keyboard_double: buildDoubleKeyboard,
  grand_piano: buildGrandPiano,
  upright_piano: buildUprightPiano,
  organ: buildOrgan,
  electric_piano: buildElectricPiano,
  synth: buildSynth,
  accordion: buildAccordion
}
