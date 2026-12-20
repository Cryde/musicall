// Guitars and basses: nine on their stands, the double bass on its endpin beside its stool, the
// pedal steel on its legs. Every guitar is built along +y from the bottom of its body, front +z,
// bass side toward -x, then leaned on its stand.
import * as THREE from 'three'
import { STAGE_PLOT_FINISHES } from '../../finishes.js'
import {
  add,
  aFrame,
  archedPlate,
  archHeight,
  boxG,
  centreFootprint,
  cylG,
  facingUpstage,
  guitarNeck,
  highStool,
  oneTexel,
  outlineUv,
  rboxG,
  retint,
  slab,
  smallBox,
  tiltedHead,
  tube,
  tuners,
  v2
} from '../../geometry.js'
import { lazyRecord } from '../../lazyRecord.js'
import { finishMaterial, MAT, std } from '../../materials.js'
import { electricGuitarOutline, mirrored, smoothOutline, violinOutline } from '../../outlines.js'
import {
  binding,
  bodyTexture,
  CREAM,
  canvasTexture,
  circle,
  fretboardTexture,
  GUITAR_MARKERS,
  outlinePath,
  paintFinish,
  rimShade,
  woodGrain
} from '../../textures.js'

// The outside of a body texture: its top-left corner, which no outline reaches.
const OUTSIDE_TEXEL = [0.01, 0.99]

// A texel of the semi-hollow's lower bout, clear of its binding and its f-holes: a finished body's sides.
const SEMI_HOLLOW_SIDE_TEXEL = [0.5, 0.15]

// The body outlines are in metres, from the bottom centre.

// A carved single cut: full bass-side upper bout, one rounded horn on the treble side.
const SINGLE_CUT = smoothOutline(
  [
    [0, 0],
    [0.085, 0.008],
    [0.145, 0.045],
    [0.168, 0.105],
    [0.163, 0.165],
    [0.142, 0.217],
    [0.121, 0.258],
    [0.12, 0.295],
    [0.127, 0.33],
    [0.124, 0.364],
    [0.11, 0.392],
    [0.09, 0.404],
    [0.07, 0.396],
    [0.054, 0.372],
    [0.038, 0.348],
    [0.018, 0.34],
    [0.0, 0.39],
    [-0.025, 0.425],
    [-0.06, 0.442],
    [-0.095, 0.436],
    [-0.12, 0.414],
    [-0.133, 0.38],
    [-0.134, 0.34],
    [-0.126, 0.3],
    [-0.13, 0.26],
    [-0.147, 0.215],
    [-0.165, 0.165],
    [-0.168, 0.105],
    [-0.145, 0.045],
    [-0.085, 0.008]
  ],
  96
)

// A wide semi-hollow with two rounded, symmetric horns.
const SEMI_HOLLOW = smoothOutline(
  mirrored([
    [0, 0],
    [0.1, 0.01],
    [0.168, 0.045],
    [0.198, 0.1],
    [0.197, 0.162],
    [0.18, 0.215],
    [0.16, 0.26],
    [0.153, 0.3],
    [0.16, 0.345],
    [0.166, 0.39],
    [0.162, 0.43],
    [0.145, 0.468],
    [0.12, 0.488],
    [0.093, 0.484],
    [0.072, 0.462],
    [0.058, 0.425],
    [0.046, 0.392],
    [0.03, 0.376],
    [0, 0.372]
  ]),
  100
)

// A flat slab single cut: a straight bass-side shoulder, a short treble horn.
const SLAB = smoothOutline(
  [
    [0, 0],
    [0.09, 0.007],
    [0.147, 0.04],
    [0.163, 0.1],
    [0.158, 0.17],
    [0.149, 0.228],
    [0.147, 0.276],
    [0.139, 0.31],
    [0.122, 0.328],
    [0.103, 0.325],
    [0.088, 0.304],
    [0.068, 0.288],
    [0.04, 0.283],
    [0.018, 0.288],
    [-0.004, 0.36],
    [-0.028, 0.405],
    [-0.062, 0.402],
    [-0.1, 0.383],
    [-0.13, 0.348],
    [-0.15, 0.295],
    [-0.155, 0.225],
    [-0.16, 0.16],
    [-0.163, 0.1],
    [-0.147, 0.04],
    [-0.09, 0.007]
  ],
  100
)

const CLASSICAL = smoothOutline(
  mirrored([
    [0, 0],
    [0.085, 0.007],
    [0.145, 0.035],
    [0.177, 0.08],
    [0.183, 0.135],
    [0.171, 0.19],
    [0.145, 0.237],
    [0.122, 0.27],
    [0.121, 0.302],
    [0.133, 0.345],
    [0.139, 0.39],
    [0.13, 0.433],
    [0.104, 0.464],
    [0.058, 0.481],
    [0, 0.485]
  ]),
  110
)
const CLASSICAL_HOLE = { y: 0.322, r: 0.042 }

// A modern offset: the bass horn reaches higher, the treble waist sits lower than the bass waist.
const BASS_FIVE = smoothOutline(
  [
    [0, 0],
    [0.085, 0.005],
    [0.145, 0.035],
    [0.172, 0.09],
    [0.172, 0.15],
    [0.155, 0.2],
    [0.135, 0.236],
    [0.128, 0.272],
    [0.138, 0.31],
    [0.147, 0.35],
    [0.14, 0.385],
    [0.118, 0.403],
    [0.096, 0.398],
    [0.08, 0.375],
    [0.062, 0.348],
    [0.035, 0.338],
    [0, 0.338],
    [-0.036, 0.345],
    [-0.058, 0.375],
    [-0.072, 0.42],
    [-0.088, 0.462],
    [-0.108, 0.478],
    [-0.13, 0.466],
    [-0.142, 0.43],
    [-0.142, 0.385],
    [-0.133, 0.335],
    [-0.135, 0.285],
    [-0.152, 0.235],
    [-0.168, 0.175],
    [-0.172, 0.11],
    [-0.155, 0.045],
    [-0.09, 0.006]
  ],
  120
)

// A jumbo body with a rounded cutaway on the treble side.
const ACOUSTIC_BASS = smoothOutline(
  [
    [0, 0],
    [0.1, 0.008],
    [0.172, 0.042],
    [0.21, 0.1],
    [0.216, 0.16],
    [0.2, 0.225],
    [0.17, 0.282],
    [0.152, 0.322],
    [0.156, 0.362],
    [0.16, 0.4],
    [0.15, 0.436],
    [0.128, 0.456],
    [0.104, 0.45],
    [0.088, 0.43],
    [0.066, 0.428],
    [0.042, 0.45],
    [0.022, 0.49],
    [-0.01, 0.517],
    [-0.05, 0.522],
    [-0.095, 0.51],
    [-0.135, 0.482],
    [-0.158, 0.443],
    [-0.164, 0.395],
    [-0.157, 0.348],
    [-0.157, 0.31],
    [-0.173, 0.28],
    [-0.2, 0.225],
    [-0.216, 0.16],
    [-0.21, 0.1],
    [-0.172, 0.042],
    [-0.1, 0.008]
  ],
  120
)
const ACOUSTIC_BASS_HOLE = { y: 0.356, r: 0.047 }

/** A painted f-hole, its lower eye at (x, y0) and its upper eye at (x - lean, y1); side -1 mirrors it. */
function fHole(ctx, at, side, x, y0, y1, lean, scale) {
  const p = (dx, y) => at(side * dx, y)
  ctx.strokeStyle = '#120305'
  ctx.fillStyle = '#120305'
  ctx.lineCap = 'round'
  ctx.lineWidth = 0.0055 * scale
  ctx.beginPath()
  ctx.moveTo(...p(x, y0))
  ctx.bezierCurveTo(
    ...p(x + 0.012, y0 + (y1 - y0) * 0.35),
    ...p(x - lean - 0.012, y0 + (y1 - y0) * 0.62),
    ...p(x - lean, y1)
  )
  ctx.stroke()
  circle(ctx, ...p(x, y0), 0.0065 * scale)
  circle(ctx, ...p(x - lean, y1), 0.0052 * scale)
  const nick = p(x - lean * 0.5, (y0 + y1) / 2)
  ctx.lineWidth = 0.0025 * scale
  ctx.beginPath()
  ctx.moveTo(nick[0] - 0.006 * scale, nick[1])
  ctx.lineTo(nick[0] + 0.006 * scale, nick[1])
  ctx.stroke()
}

/** The semi-hollow's two f-holes, on either side of its bridge. */
function semiHollowHoles(ctx, at, scale) {
  for (const side of [-1, 1]) fHole(ctx, at, side, 0.136, 0.235, 0.405, 0.024, scale)
}

/** A classical rosette: dark rings framing a band of mosaic tiles. */
function rosette(ctx, cx, cy, scale, inner, outer) {
  const ring = (r, width, colour) => {
    ctx.strokeStyle = colour
    ctx.lineWidth = width * scale
    ctx.beginPath()
    ctx.arc(cx, cy, r * scale, 0, Math.PI * 2)
    ctx.stroke()
  }
  ring((inner + outer) / 2, outer - inner, '#2a170c')
  const mid = (inner + outer) / 2
  const band = (outer - inner) * 0.28
  const tiles = 64
  for (let i = 0; i < tiles; i++) {
    const a0 = (i / tiles) * Math.PI * 2
    const a1 = ((i + 1) / tiles) * Math.PI * 2
    ctx.fillStyle = ['#2f6b45', '#eadcb6', '#9a4a22', '#eadcb6'][i % 4]
    ctx.beginPath()
    ctx.arc(cx, cy, (mid + band) * scale, a0, a1)
    ctx.arc(cx, cy, (mid - band) * scale, a1, a0, true)
    ctx.closePath()
    ctx.fill()
  }
  for (const r of [inner + 0.0018, mid - band - 0.0012, mid + band + 0.0012, outer - 0.0018])
    ring(r, 0.0011, '#eadcb6')
}

const TEX = lazyRecord({
  goldTop: () =>
    bodyTexture(SINGLE_CUT, {
      outside: CREAM,
      paint: (ctx, w, h, { outline, at }) => {
        const sheen = ctx.createRadialGradient(...at(-0.02, 0.24), 0, ...at(-0.02, 0.24), w * 0.7)
        sheen.addColorStop(0, '#dcbb62')
        sheen.addColorStop(0.7, '#c49d48')
        sheen.addColorStop(1, '#a7823a')
        ctx.fillStyle = sheen
        ctx.fillRect(0, 0, w, h)
        // Metal flake, the same every time it is drawn.
        for (let i = 0; i < 1600; i++) {
          ctx.fillStyle = i % 2 ? 'rgba(255, 244, 200, 0.2)' : 'rgba(90, 60, 12, 0.14)'
          ctx.fillRect((i * 73.13) % w, (i * 151.7 + (i % 7) * 13) % h, 1.4, 1.4)
        }
        binding(ctx, outline, CREAM, 5)
      }
    }),

  cherry: () =>
    bodyTexture(SEMI_HOLLOW, {
      outside: CREAM,
      side: '#5e0c16',
      paint: (ctx, w, h, { outline, at, scale }) => {
        const glow = ctx.createRadialGradient(...at(0, 0.2), 0, ...at(0, 0.2), w * 0.72)
        glow.addColorStop(0, '#cf3043')
        glow.addColorStop(0.55, '#a8192b')
        glow.addColorStop(1, '#5e0c16')
        ctx.fillStyle = glow
        ctx.fillRect(0, 0, w, h)
        rimShade(ctx, outline, 'rgba(45, 0, 8, 0.1)', 6, 6)
        woodGrain(ctx, w, h, 'rgba(70, 0, 12, 0.08)', 40)
        semiHollowHoles(ctx, at, scale)
        binding(ctx, outline, CREAM, 4)
      }
    }),

  mapleBoard: () =>
    fretboardTexture(GUITAR_MARKERS, {
      wood: '#e4c58d',
      grain: 'rgba(150, 100, 40, 0.2)',
      dot: '#171110',
      fretShadow: '#6e5636'
    }),

  cedar: () =>
    bodyTexture(CLASSICAL, {
      outside: '#e8d4a9',
      paint: (ctx, w, h, { outline, at, scale, points }) => {
        ctx.fillStyle = '#c98a4f'
        ctx.fillRect(0, 0, w, h)
        woodGrain(ctx, w, h, 'rgba(110, 48, 14, 0.2)', 84)
        const tone = ctx.createRadialGradient(...at(0, 0.24), w * 0.15, ...at(0, 0.24), w * 0.75)
        tone.addColorStop(0, 'rgba(255, 220, 170, 0.12)')
        tone.addColorStop(1, 'rgba(120, 55, 15, 0.3)')
        ctx.fillStyle = tone
        ctx.fillRect(0, 0, w, h)
        rosette(
          ctx,
          ...at(0, CLASSICAL_HOLE.y),
          scale,
          CLASSICAL_HOLE.r + 0.002,
          CLASSICAL_HOLE.r + 0.021
        )
        binding(ctx, outline, '#e8d4a9', 4)
        ctx.lineWidth = 1.4
        ctx.strokeStyle = '#3a1a0a'
        ctx.stroke(outlinePath(points, w, h, 1 - 9 / w))
      }
    }),

  ash: () =>
    bodyTexture(BASS_FIVE, {
      outside: '#b98a52',
      paint: (ctx, w, h, { outline }) => {
        ctx.fillStyle = '#d8b07a'
        ctx.fillRect(0, 0, w, h)
        // Open ash grain: long wavy streaks, darker in the late wood.
        for (let i = 0; i < 46; i++) {
          const x = (((i * 41) % 46) / 46) * w
          ctx.strokeStyle = i % 3 ? 'rgba(130, 82, 36, 0.28)' : 'rgba(100, 60, 22, 0.42)'
          ctx.lineWidth = 1 + (i % 4)
          ctx.beginPath()
          ctx.moveTo(x, 0)
          ctx.bezierCurveTo(
            x + 14 * Math.sin(i),
            h * 0.33,
            x - 14 * Math.cos(i * 1.7),
            h * 0.66,
            x + 6 * Math.sin(i * 2.3),
            h
          )
          ctx.stroke()
        }
        rimShade(ctx, outline, 'rgba(120, 70, 25, 0.06)', 4, 5)
      }
    }),

  // Tobacco: mostly dark brown, the amber only in the middle of the lower bout.
  tobacco: () =>
    bodyTexture(ACOUSTIC_BASS, {
      outside: CREAM,
      paint: (ctx, w, h, { outline, at }) => {
        const burst = ctx.createRadialGradient(...at(0, 0.2), 0, ...at(0, 0.2), w * 0.64)
        burst.addColorStop(0, '#e0a24a')
        burst.addColorStop(0.32, '#bb762e')
        burst.addColorStop(0.58, '#6c3513')
        burst.addColorStop(0.82, '#2c1407')
        burst.addColorStop(1, '#1a0b04')
        ctx.fillStyle = burst
        ctx.fillRect(0, 0, w, h)
        rimShade(ctx, outline, 'rgba(24, 10, 3, 0.14)', 7, 6)
        woodGrain(ctx, w, h, 'rgba(60, 28, 6, 0.1)', 70)
        binding(ctx, outline, CREAM, 4)
      }
    }),

  // Black, white frets, coloured position markers: drawn across the strip from the nut.
  steelBoard: () =>
    canvasTexture(1024, 128, (ctx, w, h) => {
      const span = 0.56
      const scale = 0.622
      const at = (fret) => ((scale * (1 - 2 ** (-fret / 12))) / span) * w
      ctx.fillStyle = '#16171b'
      ctx.fillRect(0, 0, w, h)
      ctx.fillStyle = '#e9ecf0'
      for (let fret = 0; fret <= 24; fret++) ctx.fillRect(at(fret) - 1.5, 8, 3, h - 16)
      const markers = ['#e5484d', '#3fb950', '#e5c07b', '#58a6ff']
      GUITAR_MARKERS.forEach((fret, i) => {
        ctx.fillStyle = fret % 12 === 0 ? '#ffffff' : markers[i % 4]
        circle(ctx, (at(fret - 1) + at(fret)) / 2, h / 2, 9)
      })
    })
})

const M = lazyRecord({
  goldTop: () => std('#ffffff', 0.3, 0.35, { map: TEX.goldTop }),
  cream: () => std(CREAM, 0.45),
  cherry: () => std('#ffffff', 0.24, 0.05, { map: TEX.cherry }),
  blue: () => std('#3f73b8', 0.26, 0.3),
  mapleBoard: () => std('#ffffff', 0.5, 0, { map: TEX.mapleBoard }),
  cedar: () => std('#ffffff', 0.4, 0, { map: TEX.cedar }),
  rosewood: () => std('#3d1e12', 0.42),
  ash: () => std('#ffffff', 0.32, 0, { map: TEX.ash }),
  tobacco: () => std('#ffffff', 0.26, 0, { map: TEX.tobacco }),
  steelBoard: () => std('#ffffff', 0.4, 0.1, { map: TEX.steelBoard })
})

/** What a carved top keeps over its « Finition » (#1540): its cream binding, a semi-hollow's f-holes. */
const DRESSED_TOPS = {
  single_cut: { outline: SINGLE_CUT, dress: (ctx, { outline }) => binding(ctx, outline, CREAM, 5) },
  semi_hollow: {
    outline: SEMI_HOLLOW,
    dress: (ctx, { outline, at, scale }) => {
      rimShade(ctx, outline, 'rgba(0, 0, 0, 0.05)', 6, 6)
      semiHollowHoles(ctx, at, scale)
      binding(ctx, outline, CREAM, 4)
    }
  }
}

/** Every carved top in every finish, `single_cut.black`: drawn the first time a guitar wears it. */
const FINISHED_TOP_NAMES = Object.keys(DRESSED_TOPS).flatMap((top) =>
  Object.keys(STAGE_PLOT_FINISHES).map((finish) => ({ name: `${top}.${finish}`, top, finish }))
)

const FINISHED_TOP_TEX = lazyRecord(
  Object.fromEntries(
    FINISHED_TOP_NAMES.map(({ name, top, finish }) => [
      name,
      () =>
        bodyTexture(DRESSED_TOPS[top].outline, {
          outside: CREAM,
          paint: (ctx, w, h, drawn) => {
            paintFinish(ctx, w, h, STAGE_PLOT_FINISHES[finish])
            DRESSED_TOPS[top].dress(ctx, drawn)
          }
        })
    ])
  )
)

const FINISHED_TOPS = lazyRecord(
  Object.fromEntries(
    FINISHED_TOP_NAMES.map(({ name, finish }) => {
      const { roughness, metalness } = STAGE_PLOT_FINISHES[finish]
      return [name, () => std('#ffffff', roughness, metalness, { map: FINISHED_TOP_TEX[name] })]
    })
  )
)

/** A carved top in its « Finition », its binding and f-holes drawn over it, or null for none. */
function finishedTop(top, finish) {
  const name = `${top}.${finish}`
  return Object.hasOwn(FINISHED_TOPS, name) ? FINISHED_TOPS[name] : null
}

// Every guitar leans the same way on the same stand: its top pad at one height, its back legs close in.
const GUITAR_STAND = { lean: THREE.MathUtils.degToRad(15), padHeight: 0.43, reach: 0.18 }

/** Leans a guitar, built along +y from the bottom of its body `outline`, on an A-frame fitted to its back. */
function onStand(root, guitar, outline) {
  aFrame(root, guitar, { ...GUITAR_STAND, bodyTop: Math.max(...outline.map((point) => point.y)) })
}

/** A carved top: archedPlate, which closes its own crown. */
function carvedTop(parent, points, height, material, z) {
  add(parent, archedPlate(points, height), material, 0, 0, z)
}

/** A knob on a face at height z, its axis out of the face. */
function knob(parent, x, y, z, material, r = 0.0105, h = 0.016) {
  add(parent, cylG(r * 0.86, r, h, 16), material, x, y, z + h / 2, Math.PI / 2)
}

/** A three-way toggle: its ring, the bushing and a cream tip leaning toward the neck pickup. */
function toggle(parent, x, y, z) {
  add(parent, cylG(0.014, 0.014, 0.002, 20), M.cream, x, y, z + 0.001, Math.PI / 2)
  add(parent, cylG(0.0045, 0.0045, 0.008, 10), MAT.chrome, x, y, z + 0.005, Math.PI / 2)
  tube(parent, [x, y, z + 0.008], [x, y + 0.006, z + 0.024], 0.0016, MAT.chrome)
  add(parent, cylG(0.003, 0.0035, 0.008, 10), M.cream, x, y + 0.007, z + 0.026, Math.PI / 2 - 0.36)
}

/** A humbucker in its mounting ring, its top at z: two open bobbins, or a metal cover, and six screw poles. */
function humbucker(parent, x, y, z, { cover = null, ring }) {
  add(parent, smallBox(0.09, 0.047, 0.006, 0.004), ring, x, y, z + 0.002)
  if (cover) {
    add(parent, smallBox(0.07, 0.036, 0.011, 0.004), cover, x, y, z + 0.0055)
  } else {
    for (const dy of [-0.009, 0.009])
      add(parent, smallBox(0.07, 0.0175, 0.01, 0.003), MAT.plastic, x, y + dy, z + 0.006)
    for (let i = 0; i < 6; i++)
      add(
        parent,
        cylG(0.0024, 0.0024, 0.002, 6),
        MAT.chrome,
        x - 0.026 + i * 0.0104,
        y - 0.009,
        z + 0.0112,
        Math.PI / 2
      )
  }
  for (let i = 0; i < 6; i++)
    add(
      parent,
      cylG(0.0022, 0.0022, 0.002, 6),
      MAT.chrome,
      x - 0.026 + i * 0.0104,
      y + 0.009,
      z + 0.0115,
      Math.PI / 2
    )
}

/** A bridge on two posts with six saddles, the strings leaving it at z + 0.0175. */
function archtopBridge(parent, y, z, spread) {
  for (const side of [-1, 1])
    add(
      parent,
      cylG(0.0035, 0.0035, 0.012, 10),
      MAT.chrome,
      side * 0.041,
      y,
      z + 0.006,
      Math.PI / 2
    )
  add(parent, smallBox(0.088, 0.011, 0.008, 0.003), MAT.chrome, 0, y, z + 0.0115)
  for (let i = 0; i < 6; i++)
    add(parent, boxG(0.0075, 0.008, 0.004), MAT.chrome, (i / 5 - 0.5) * spread, y, z + 0.0155)
}

/** Strings from where they are anchored to the saddles, across the gap guitarNeck() does not draw. */
function stringEnds(parent, count, from, fromSpread, to, toSpread, gauge) {
  for (let i = 0; i < count; i++) {
    const f = i / (count - 1) - 0.5
    tube(
      parent,
      [f * fromSpread, from[0], from[1]],
      [f * toSpread, to[0], to[1]],
      gauge,
      MAT.chrome,
      8
    )
  }
}

/** Three tuners a side on a plain tapered head with a black face; its top is a flat arc, nothing like a trademark crest. */
function headThreeAside(guitar, nutY, boardTop, atNut, wood) {
  // Posts listed bass, treble row by row from the nut; the low E takes the top bass-side post.
  const { head, toHead } = tiltedHead(guitar, nutY, boardTop, 0.24)
  const strings = [2, 3, 1, 4, 0, 5].map((s) => toHead(atNut[s]))
  const plate = smoothOutline(
    mirrored([
      [0, 0],
      [0.026, 0],
      [0.033, 0.035],
      [0.04, 0.11],
      [0.045, 0.158],
      [0.04, 0.18],
      [0.02, 0.188],
      [0, 0.19]
    ]),
    52
  )
  add(head, slab(plate, 0.015, { bevel: 0.002 }), wood, 0, 0, -0.015)
  add(head, new THREE.ShapeGeometry(new THREE.Shape(plate)), MAT.plastic, 0, 0, 0.0004)
  const posts = []
  for (let i = 0; i < 3; i++)
    posts.push([-0.027, 0.055 + i * 0.04, -1], [0.027, 0.055 + i * 0.04, 1])
  tuners(head, posts, {
    faceZ: 0,
    backZ: -0.015,
    keyOut: 0.014,
    keySize: [0.014, 0.018],
    postRadius: 0.0035,
    strings,
    gauge: 0.0006
  })
}

/** The back of a neck curving down into an acoustic body, drawn side on and extruded across, as the acoustic guitar's. */
function acousticHeel(guitar, boardTop, from, to, width, wood) {
  const heel = new THREE.Shape()
  heel.moveTo(boardTop - 0.028, from)
  heel.lineTo(boardTop - 0.028, to)
  heel.quadraticCurveTo(0, to - 0.005, -0.03, from)
  add(
    guitar,
    new THREE.ExtrudeGeometry(heel, { depth: width, bevelEnabled: false }).rotateY(-Math.PI / 2),
    wood,
    width / 2
  )
}

/** A carved single cut in gold, two black humbuckers in cream rings, three tuners a side: about 1 m on its stand. */
function buildSingleCut(root, { values }) {
  const guitar = new THREE.Group()
  const depth = 0.05
  const front = depth / 2
  const arch = 0.012
  const top = finishedTop('single_cut', values.finish) ?? M.goldTop
  add(guitar, slab(SINGLE_CUT, depth - 0.004, { bevel: 0.003 }), MAT.mahogany, 0, 0, -front)
  // A cream edge round the top: the top cap's walls take the texture's outside.
  add(
    guitar,
    slab(SINGLE_CUT, 0.004, { uv: outlineUv(SINGLE_CUT, OUTSIDE_TEXEL) }),
    top,
    0,
    0,
    front - 0.004
  )
  const rim = front + 0.0002
  carvedTop(guitar, SINGLE_CUT, arch, top, rim)
  const surface = (x, y) => rim + archHeight(SINGLE_CUT, arch, x, y)
  const ridge = rim + arch

  const bridgeY = 0.125
  for (const y of [0.168, 0.268]) humbucker(guitar, 0, y, ridge, { ring: M.cream })
  archtopBridge(guitar, bridgeY, ridge, 0.052)
  // The stop tailpiece behind the bridge, the strings anchored in it.
  for (const side of [-1, 1])
    add(
      guitar,
      cylG(0.0052, 0.0052, 0.01, 12),
      MAT.chrome,
      side * 0.041,
      0.085,
      ridge + 0.005,
      Math.PI / 2
    )
  add(guitar, smallBox(0.092, 0.013, 0.011, 0.005), MAT.chrome, 0, 0.085, ridge + 0.0095)
  stringEnds(guitar, 6, [0.085, ridge + 0.012], 0.05, [bridgeY, ridge + 0.0175], 0.052, 0.0006)
  // Amber-brown top hats, two volume and two tone, on the lower treble bout.
  for (const [x, y] of [
    [0.066, 0.118],
    [0.106, 0.138],
    [0.08, 0.075],
    [0.12, 0.095]
  ])
    knob(guitar, x, y, surface(x, y) - 0.002, MAT.mahogany)
  toggle(guitar, -0.098, 0.386, surface(-0.098, 0.386))

  const { nutY, boardTop, atNut } = guitarNeck(guitar, {
    face: ridge,
    bridgeY,
    bridgeHeight: 0.0175,
    boardHeight: 0.007,
    scale: 0.628,
    frets: 22,
    nutWidth: 0.043,
    endWidth: 0.057,
    neckMaterial: MAT.mahogany,
    strings: 6,
    gauge: 0.0006,
    stringSpread: 0.052
  })
  headThreeAside(guitar, nutY, boardTop, atNut, MAT.mahogany)
  retint(guitar, MAT.whitePlastic, M.cream)
  onStand(root, guitar, SINGLE_CUT)
}

/** A wide semi-hollow in cherry: two f-holes, chrome humbuckers, a trapeze tailpiece, a raised black guard. */
function buildSemiHollow(root, { values }) {
  const guitar = new THREE.Group()
  const depth = 0.046
  const front = depth / 2
  const arch = 0.006
  const finished = finishedTop('semi_hollow', values.finish)
  const body = finished ?? M.cherry
  const sideTexel = finished ? SEMI_HOLLOW_SIDE_TEXEL : TEX.cherry.userData.side
  add(
    guitar,
    oneTexel(slab(SEMI_HOLLOW, depth - 0.003, { bevel: 0.003 }), ...sideTexel),
    body,
    0,
    0,
    -front
  )
  add(
    guitar,
    slab(SEMI_HOLLOW, 0.003, { uv: outlineUv(SEMI_HOLLOW, OUTSIDE_TEXEL) }),
    body,
    0,
    0,
    front - 0.003
  )
  const rim = front + 0.0002
  carvedTop(guitar, SEMI_HOLLOW, arch, body, rim)
  const surface = (x, y) => rim + archHeight(SEMI_HOLLOW, arch, x, y)
  const ridge = rim + arch

  const bridgeY = 0.168
  for (const y of [0.208, 0.31])
    humbucker(guitar, 0, y, ridge, { cover: MAT.chrome, ring: MAT.plastic })
  archtopBridge(guitar, bridgeY, ridge, 0.052)
  // The trapeze: a hinged bar at the strap button, two rails up to the bar the strings hook into.
  const tailY = 0.098
  add(guitar, smallBox(0.03, 0.012, 0.012, 0.004), MAT.chrome, 0, 0.0, 0.0)
  for (const side of [-1, 1])
    tube(
      guitar,
      [side * 0.006, 0.004, surface(0, 0.02) + 0.004],
      [side * 0.034, tailY, ridge + 0.009],
      0.0022,
      MAT.chrome
    )
  add(guitar, smallBox(0.074, 0.012, 0.006, 0.0025), MAT.chrome, 0, tailY, ridge + 0.01)
  stringEnds(
    guitar,
    6,
    [tailY + 0.004, ridge + 0.012],
    0.05,
    [bridgeY, ridge + 0.0175],
    0.052,
    0.0006
  )
  // The guard floats above the top on its bracket.
  const guard = smoothOutline(
    [
      [0.05, 0.302],
      [0.072, 0.307],
      [0.095, 0.287],
      [0.122, 0.225],
      [0.146, 0.162],
      [0.144, 0.126],
      [0.124, 0.12],
      [0.104, 0.155],
      [0.08, 0.215],
      [0.058, 0.266]
    ],
    40
  )
  add(guitar, slab(guard, 0.002), MAT.plastic, 0, 0, ridge + 0.007)
  for (const [x, y] of [
    [0.075, 0.086],
    [0.118, 0.1],
    [0.088, 0.044],
    [0.13, 0.058]
  ])
    knob(guitar, x, y, surface(x, y) - 0.001, MAT.plastic)
  toggle(guitar, 0.128, 0.405, surface(0.128, 0.405))

  const { nutY, boardTop, atNut } = guitarNeck(guitar, {
    face: ridge,
    bridgeY,
    bridgeHeight: 0.0175,
    boardHeight: 0.007,
    scale: 0.628,
    frets: 22,
    nutWidth: 0.043,
    endWidth: 0.057,
    neckMaterial: MAT.mahogany,
    strings: 6,
    gauge: 0.0006,
    stringSpread: 0.052
  })
  headThreeAside(guitar, nutY, boardTop, atNut, MAT.mahogany)
  retint(guitar, MAT.whitePlastic, M.cream)
  onStand(root, guitar, SEMI_HOLLOW)
}

/** A flat slab single cut in blue: parchment guard, two single coils, a chrome bridge plate and control plate, maple neck. */
function buildSlab(root, { values }) {
  const guitar = new THREE.Group()
  const depth = 0.044
  const front = depth / 2
  // Mapped across the outline, so a grained finish shows its wood across the body.
  add(
    guitar,
    slab(SLAB, depth, { uv: outlineUv(SLAB), bevel: 0.0035 }),
    finishMaterial(values.finish) ?? M.blue,
    0,
    0,
    -front
  )
  const guard = smoothOutline(
    [
      [0.022, 0.287],
      [0.04, 0.283],
      [0.05, 0.265],
      [0.05, 0.236],
      [0.04, 0.207],
      [0.02, 0.192],
      [-0.04, 0.19],
      [-0.075, 0.18],
      [-0.1, 0.188],
      [-0.118, 0.215],
      [-0.124, 0.255],
      [-0.116, 0.3],
      [-0.098, 0.338],
      [-0.072, 0.365],
      [-0.045, 0.378],
      [-0.024, 0.372],
      [-0.01, 0.345]
    ],
    56
  )
  add(guitar, slab(guard, 0.0025), M.cream, 0, 0, front)
  const top = front + 0.0025

  const bridgeY = 0.098
  // The bridge plate: three barrel saddles, the bridge pickup slanted into it.
  add(guitar, rboxG(0.082, 0.09, 0.003, 0.004), MAT.chrome, 0, 0.11, front + 0.0015)
  for (let i = 0; i < 3; i++)
    add(
      guitar,
      cylG(0.004, 0.004, 0.017, 10),
      MAT.chrome,
      -0.018 + i * 0.018,
      bridgeY,
      front + 0.0075,
      0,
      0,
      Math.PI / 2
    )
  const bridgePickup = new THREE.Group()
  bridgePickup.position.set(0, 0.133, front + 0.003)
  bridgePickup.rotation.z = 0.14
  guitar.add(bridgePickup)
  add(bridgePickup, rboxG(0.074, 0.019, 0.009, 0.004), MAT.plastic, 0, 0, 0.0045)
  for (let i = 0; i < 6; i++)
    add(
      bridgePickup,
      cylG(0.0024, 0.0024, 0.002, 8),
      MAT.chrome,
      -0.026 + i * 0.0104,
      0,
      0.0095,
      Math.PI / 2
    )
  // The neck single coil under its chrome cover.
  add(guitar, rboxG(0.07, 0.019, 0.011, 0.006), MAT.chrome, 0, 0.252, top + 0.0045)
  // The control plate along the lower treble edge: two knobs and the switch.
  const plate = new THREE.Group()
  plate.position.set(0.098, 0.105, front)
  plate.rotation.z = 0.32
  guitar.add(plate)
  add(plate, rboxG(0.03, 0.125, 0.003, 0.008), MAT.chrome, 0, 0, 0.0015)
  for (const y of [-0.03, 0.006]) knob(plate, 0, y, 0.003, MAT.chrome, 0.0095, 0.015)
  tube(plate, [0, 0.042, 0.003], [0, 0.046, 0.016], 0.0015, MAT.chrome)
  add(plate, cylG(0.003, 0.0035, 0.008, 10), MAT.plastic, 0, 0.047, 0.019, Math.PI / 2)

  const { nutY, boardTop, atNut } = guitarNeck(guitar, {
    face: front,
    bridgeY,
    bridgeHeight: 0.012,
    boardHeight: 0.0115,
    scale: 0.648,
    frets: 21,
    nutWidth: 0.042,
    endWidth: 0.055,
    neckMaterial: MAT.maple,
    strings: 6,
    gauge: 0.0006,
    stringSpread: 0.052
  })
  retint(guitar, MAT.fretboard, M.mapleBoard)
  // Six in line on the bass side, straight sides and a rounded tip, the headstock below the fretboard.
  const headZ = boardTop - 0.017
  const head = smoothOutline(
    [
      [-0.021, 0],
      [0.021, 0],
      [0.021, 0.03],
      [0.016, 0.07],
      [0.014, 0.13],
      [0.017, 0.168],
      [0.012, 0.19],
      [-0.006, 0.197],
      [-0.026, 0.192],
      [-0.04, 0.178],
      [-0.044, 0.15],
      [-0.043, 0.07],
      [-0.036, 0.025]
    ],
    56
  ).map((point) => point.add(v2(0, nutY)))
  add(guitar, slab(head, 0.014, { bevel: 0.002 }), MAT.maple, 0, 0, headZ - 0.014)
  const posts = Array.from({ length: 6 }, (_, i) => [-0.026, nutY + 0.03 + i * 0.0265, -1])
  tuners(guitar, posts, {
    faceZ: headZ,
    backZ: headZ - 0.014,
    keyOut: 0.016,
    keySize: [0.012, 0.016],
    postRadius: 0.0036,
    strings: atNut,
    gauge: 0.0006
  })
  add(
    guitar,
    cylG(0.0035, 0.0035, 0.006, 10),
    MAT.chrome,
    -0.006,
    nutY + 0.075,
    headZ + 0.003,
    Math.PI / 2
  )
  retint(guitar, MAT.whitePlastic, M.cream)
  onStand(root, guitar, SLAB)
}

function stadium(cx, cy, width, length, segments = 6) {
  const r = width / 2
  const points = []
  for (let i = 0; i <= segments; i++) {
    const a = Math.PI + (i / segments) * Math.PI
    points.push(v2(cx + Math.cos(a) * r, cy - length / 2 + r + Math.sin(a) * r))
  }
  for (let i = 0; i <= segments; i++) {
    const a = (i / segments) * Math.PI
    points.push(v2(cx + Math.cos(a) * r, cy + length / 2 - r + Math.sin(a) * r))
  }
  return points
}

/** A classical guitar: cedar top and rosette, rosewood body, tie block bridge, wide flat neck, slotted head, nylon strings. */
function buildClassical(root) {
  const guitar = new THREE.Group()
  const depth = 0.095
  const front = depth / 2
  add(guitar, slab(CLASSICAL, depth - 0.003, { bevel: 0.003 }), M.rosewood, 0, 0, -front)
  add(
    guitar,
    slab(CLASSICAL, 0.003, { uv: outlineUv(CLASSICAL, OUTSIDE_TEXEL) }),
    M.cedar,
    0,
    0,
    front - 0.003
  )
  const face = front
  add(
    guitar,
    new THREE.CircleGeometry(CLASSICAL_HOLE.r, 36),
    MAT.rubber,
    0,
    CLASSICAL_HOLE.y,
    face + 0.0005
  )

  // The tie block bridge: strings knotted round the block behind a bone saddle.
  const bridgeY = 0.16
  add(guitar, rboxG(0.18, 0.026, 0.007, 0.003), M.rosewood, 0, bridgeY - 0.006, face + 0.0035)
  add(guitar, rboxG(0.078, 0.012, 0.011, 0.003), M.rosewood, 0, bridgeY - 0.012, face + 0.0055)
  add(guitar, boxG(0.078, 0.003, 0.005), MAT.whitePlastic, 0, bridgeY, face + 0.0095)

  const nutWidth = 0.052
  const { nutY, boardTop } = guitarNeck(guitar, {
    face,
    bridgeY,
    bridgeHeight: 0.012,
    boardHeight: 0.0065,
    scale: 0.65,
    frets: 19,
    nutWidth,
    endWidth: 0.062,
    heelY: 0.48,
    neckMaterial: MAT.mahogany,
    strings: 0,
    gauge: 0.0006,
    stringSpread: 0.058
  })
  acousticHeel(guitar, boardTop, 0.48, 0.525, 0.055, MAT.mahogany)
  // guitarNeck() draws steel strings; these are nylon trebles and silver-wound basses, drawn here.
  const atNut = Array.from({ length: 6 }, (_, i) => [
    (i / 5 - 0.5) * (nutWidth - 0.009),
    nutY,
    boardTop + 0.0016
  ])
  atNut.forEach((point, i) => {
    const f = i / 5 - 0.5
    const material = i < 3 ? MAT.chrome : MAT.whitePlastic
    tube(guitar, [f * 0.058, bridgeY, face + 0.012], point, 0.0005, material, 8)
    tube(
      guitar,
      [f * 0.058, bridgeY, face + 0.012],
      [f * 0.062, bridgeY - 0.012, face + 0.0105],
      0.0005,
      material,
      8
    )
  })

  // The slotted head: two windows with three white rollers each, the keys pointing back.
  const { head, toHead } = tiltedHead(guitar, nutY, boardTop, 0.26)
  const strings = [0, 1, 2, 3, 4, 5].map((s) => toHead(atNut[s]))
  const thickness = 0.02
  const plate = smoothOutline(
    mirrored([
      [0, 0],
      [0.027, 0],
      [0.028, 0.04],
      [0.029, 0.15],
      [0.034, 0.172],
      [0.027, 0.188],
      [0.012, 0.182],
      [0, 0.19]
    ]),
    56
  )
  const shape = new THREE.Shape(plate)
  for (const side of [-1, 1])
    shape.holes.push(new THREE.Path(stadium(side * 0.0125, 0.098, 0.011, 0.105)))
  const block = new THREE.ExtrudeGeometry(shape, {
    depth: thickness - 0.003,
    bevelEnabled: true,
    bevelThickness: 0.0015,
    bevelSize: 0.0015,
    bevelSegments: 1
  })
  add(head, block.translate(0, 0, -thickness + 0.0015), MAT.mahogany)
  add(head, new THREE.ShapeGeometry(shape), M.rosewood, 0, 0, 0.0004)
  const rollers = [0.065, 0.098, 0.131]
  const rollerZ = -thickness / 2
  for (const side of [-1, 1]) {
    add(head, boxG(0.0025, 0.118, 0.013), MAT.chrome, side * 0.0305, 0.098, rollerZ)
    for (const y of rollers) {
      add(
        head,
        cylG(0.0042, 0.0042, 0.025, 12),
        MAT.whitePlastic,
        side * 0.0185,
        y,
        rollerZ,
        0,
        0,
        Math.PI / 2
      )
      tube(
        head,
        [side * 0.0305, y, rollerZ - 0.006],
        [side * 0.0305, y, rollerZ - 0.024],
        0.0022,
        MAT.chrome
      )
      add(
        head,
        rboxG(0.0045, 0.015, 0.011, 0.002),
        MAT.whitePlastic,
        side * 0.0305,
        y,
        rollerZ - 0.029
      )
    }
  }
  // The outer strings go to the far rollers, so none cross: D, A, low E up the bass window, G, B, high E up the treble one.
  const roller = [
    [-1, 2],
    [-1, 1],
    [-1, 0],
    [1, 0],
    [1, 1],
    [1, 2]
  ]
  strings.forEach((point, i) => {
    const [side, index] = roller[i]
    tube(
      head,
      point,
      [side * 0.0125, rollers[index], rollerZ + 0.0045],
      0.0005,
      i < 3 ? MAT.chrome : MAT.whitePlastic,
      8
    )
  })
  onStand(root, guitar, CLASSICAL)
}

/** A five-string offset bass in natural ash: two soapbars, a heavy bridge, three plus two tuners. */
function buildBassFive(root, { values }) {
  const guitar = new THREE.Group()
  const depth = 0.045
  const front = depth / 2
  add(
    guitar,
    slab(BASS_FIVE, depth, { uv: outlineUv(BASS_FIVE, OUTSIDE_TEXEL), bevel: 0.005 }),
    finishMaterial(values.finish) ?? M.ash,
    0,
    0,
    -front
  )
  for (const y of [0.125, 0.226]) {
    add(guitar, rboxG(0.104, 0.036, 0.012, 0.009), MAT.plastic, 0, y, front + 0.006)
  }
  for (const [x, y] of [
    [0.074, 0.074],
    [0.1, 0.058],
    [0.126, 0.07],
    [0.144, 0.098]
  ])
    knob(guitar, x, y, front, MAT.plastic, 0.011, 0.017)
  const bridgeY = 0.07
  add(guitar, rboxG(0.09, 0.062, 0.006, 0.005), MAT.chrome, 0, 0.067, front + 0.003)
  for (let i = 0; i < 5; i++)
    add(guitar, boxG(0.0135, 0.022, 0.01), MAT.chrome, -0.036 + i * 0.018, bridgeY, front + 0.009)

  const { nutY, boardTop, atNut } = guitarNeck(guitar, {
    face: front,
    bridgeY,
    bridgeHeight: 0.014,
    boardHeight: 0.012,
    scale: 0.889,
    frets: 24,
    nutWidth: 0.046,
    endWidth: 0.075,
    neckMaterial: MAT.maple,
    strings: 5,
    gauge: 0.001,
    stringSpread: 0.072
  })
  // Three tuners on the bass side, two on the treble side; the outer strings take the far posts.
  const { head, toHead } = tiltedHead(guitar, nutY, boardTop, 0.21)
  const strings = [2, 3, 1, 4, 0].map((s) => toHead(atNut[s]))
  const plate = smoothOutline(
    [
      [-0.026, 0],
      [0.026, 0],
      [0.032, 0.03],
      [0.04, 0.075],
      [0.041, 0.115],
      [0.032, 0.14],
      [0.014, 0.16],
      [-0.006, 0.185],
      [-0.026, 0.205],
      [-0.042, 0.2],
      [-0.048, 0.17],
      [-0.047, 0.1],
      [-0.04, 0.04]
    ],
    60
  )
  add(head, slab(plate, 0.016, { bevel: 0.002 }), MAT.maple, 0, 0, -0.016)
  const posts = [
    [-0.028, 0.05, -1],
    [0.028, 0.05, 1],
    [-0.028, 0.1, -1],
    [0.028, 0.1, 1],
    [-0.028, 0.15, -1]
  ]
  tuners(head, posts, {
    faceZ: 0,
    backZ: -0.016,
    keyOut: 0.018,
    keySize: [0.024, 0.02],
    postRadius: 0.006,
    strings,
    gauge: 0.001
  })
  onStand(root, guitar, BASS_FIVE)
}

/** A four-string acoustic bass: jumbo body with a cutaway, tobacco top, two tuners a side, a long neck. */
function buildAcousticBass(root) {
  const guitar = new THREE.Group()
  const depth = 0.12
  const front = depth / 2
  add(guitar, slab(ACOUSTIC_BASS, depth - 0.003, { bevel: 0.003 }), MAT.mahogany, 0, 0, -front)
  add(
    guitar,
    slab(ACOUSTIC_BASS, 0.003, { uv: outlineUv(ACOUSTIC_BASS, OUTSIDE_TEXEL) }),
    M.tobacco,
    0,
    0,
    front - 0.003
  )
  const face = front
  const hole = ACOUSTIC_BASS_HOLE
  add(guitar, new THREE.CircleGeometry(hole.r, 36), MAT.rubber, 0, hole.y, face + 0.0005)
  add(
    guitar,
    new THREE.RingGeometry(hole.r + 0.004, hole.r + 0.011, 40),
    M.cream,
    0,
    hole.y,
    face + 0.0004
  )
  add(
    guitar,
    new THREE.RingGeometry(hole.r + 0.014, hole.r + 0.017, 40),
    M.cream,
    0,
    hole.y,
    face + 0.0004
  )
  const bridgeY = 0.157
  add(guitar, rboxG(0.15, 0.032, 0.009, 0.003), MAT.plastic, 0, bridgeY - 0.004, face + 0.0045)
  add(guitar, boxG(0.072, 0.003, 0.004), MAT.whitePlastic, 0, bridgeY, face + 0.0105)
  for (let i = 0; i < 4; i++)
    add(
      guitar,
      cylG(0.0035, 0.0035, 0.003, 8),
      MAT.whitePlastic,
      -0.028 + i * 0.0187,
      bridgeY - 0.013,
      face + 0.0102,
      Math.PI / 2
    )

  const { nutY, boardTop, atNut } = guitarNeck(guitar, {
    face,
    bridgeY,
    bridgeHeight: 0.0125,
    boardHeight: 0.0065,
    scale: 0.864,
    frets: 20,
    nutWidth: 0.043,
    endWidth: 0.058,
    heelY: 0.505,
    neckMaterial: MAT.mahogany,
    strings: 4,
    gauge: 0.0009,
    stringSpread: 0.058
  })
  acousticHeel(guitar, boardTop, 0.505, 0.55, 0.055, MAT.mahogany)
  const { head, toHead } = tiltedHead(guitar, nutY, boardTop, 0.24)
  const strings = [1, 2, 0, 3].map((s) => toHead(atNut[s]))
  const plate = smoothOutline(
    mirrored([
      [0, 0],
      [0.026, 0],
      [0.031, 0.04],
      [0.036, 0.1],
      [0.038, 0.14],
      [0.03, 0.158],
      [0.012, 0.162],
      [0, 0.162]
    ]),
    48
  )
  add(head, slab(plate, 0.016, { bevel: 0.002 }), MAT.mahogany, 0, 0, -0.016)
  add(head, new THREE.ShapeGeometry(new THREE.Shape(plate)), MAT.plastic, 0, 0, 0.0004)
  const posts = [
    [-0.026, 0.052, -1],
    [0.026, 0.052, 1],
    [-0.026, 0.108, -1],
    [0.026, 0.108, 1]
  ]
  tuners(head, posts, {
    faceZ: 0,
    backZ: -0.016,
    keyOut: 0.016,
    keySize: [0.024, 0.02],
    postRadius: 0.0055,
    strings,
    gauge: 0.0009
  })
  retint(guitar, MAT.whitePlastic, M.cream)
  onStand(root, guitar, ACOUSTIC_BASS)
}

/** An upright bass on its endpin, leaning back a little, its high stool beside it: about 1.8 m. */
function buildDoubleBass(root) {
  const S = 2.9
  const outline = violinOutline().map((point) => point.clone().multiplyScalar(S))
  const bass = new THREE.Group()
  const rim = outlineUv(outline, [0.5, 0.004])
  const plain = (geometry) => oneTexel(geometry, 0.5, 0.004)
  const back = 0.008
  const ribs = 0.19
  add(bass, slab(outline, back, { uv: rim }), MAT.varnish)
  const inset = outline.map((point) => point.clone().multiplyScalar(0.985).add(v2(0, 0.008)))
  add(bass, slab(inset, ribs, { uv: rim }), MAT.varnish, 0, 0, back)
  const topZ = back + ribs
  add(bass, slab(outline, 0.008, { uv: outlineUv(outline) }), MAT.varnish, 0, 0, topZ)
  const archZ = topZ + 0.008
  const arch = 0.04
  carvedTop(bass, outline, arch, MAT.varnish, archZ + 0.0003)

  // The bridge stands on the arch; its feet sit a little down the slope from the crown.
  const bridgeY = 0.16 * S
  const bridgeBase = archZ + archHeight(outline, arch, 0.055, bridgeY) - 0.003
  const peak = 0.135
  const bridge = new THREE.Shape()
  bridge.moveTo(-0.075, 0)
  bridge.lineTo(-0.034, 0)
  bridge.quadraticCurveTo(0, 0.034, 0.034, 0)
  bridge.lineTo(0.075, 0)
  bridge.lineTo(0.07, 0.016)
  bridge.quadraticCurveTo(0.036, 0.055, 0.05, 0.118)
  bridge.quadraticCurveTo(0, 2 * peak - 0.118, -0.05, 0.118)
  bridge.quadraticCurveTo(-0.036, 0.055, -0.07, 0.016)
  bridge.closePath()
  const heart = new THREE.Path()
  heart.absellipse(0, 0.075, 0.014, 0.019, 0, Math.PI * 2, false)
  bridge.holes.push(heart)
  add(
    bass,
    new THREE.ExtrudeGeometry(bridge, { depth: 0.01, bevelEnabled: false }),
    MAT.maple,
    0,
    bridgeY + 0.005,
    bridgeBase,
    Math.PI / 2
  )
  const bridgeTop = bridgeBase + peak

  // The neck tilts back so the fingerboard follows the strings: about 1 cm of clearance at its end.
  const nutY = bridgeY + 1.02
  const nutZ = archZ + 0.035
  const nutStringZ = nutZ + 0.003
  const boardLength = 0.92
  const fall = ((bridgeTop - nutStringZ) * boardLength) / (nutY - bridgeY)
  const angle = Math.atan((fall + 0.003 - 0.01) / boardLength)
  const neck = new THREE.Group()
  neck.position.set(0, nutY, nutZ - 0.012)
  neck.rotation.x = -angle
  bass.add(neck)
  const trapezoid = (bottom, top, from, to) => [
    v2(-bottom / 2, from),
    v2(bottom / 2, from),
    v2(top / 2, to),
    v2(-top / 2, to)
  ]
  add(neck, slab(trapezoid(0.105, 0.042, -boardLength, 0.004), 0.012), MAT.plastic)
  add(neck, plain(slab(trapezoid(0.062, 0.044, -0.47, 0.004), 0.05)), MAT.varnish, 0, 0, -0.05)
  add(neck, boxG(0.044, 0.006, 0.006), MAT.plastic, 0, 0.004, 0.015)
  // The pegbox, open at the front, two machines a side, and the scroll.
  add(neck, plain(boxG(0.058, 0.18, 0.07)), MAT.varnish, 0, 0.095, -0.025)
  add(neck, new THREE.PlaneGeometry(0.036, 0.15), MAT.plastic, 0, 0.098, 0.0105)
  add(neck, plain(cylG(0.052, 0.052, 0.06, 22)), MAT.varnish, 0, 0.215, -0.02, 0, 0, Math.PI / 2)
  add(neck, plain(cylG(0.027, 0.027, 0.07, 18)), MAT.varnish, 0, 0.224, -0.012, 0, 0, Math.PI / 2)
  for (const side of [-1, 1])
    add(neck, boxG(0.003, 0.15, 0.04), MAT.gold, side * 0.0305, 0.095, -0.03)
  ;[0.035, 0.075, 0.115, 0.155].forEach((y, i) => {
    const side = i % 2 ? 1 : -1
    add(neck, cylG(0.005, 0.005, 0.03, 10), MAT.gold, side * 0.046, y, -0.03, 0, 0, Math.PI / 2)
    add(neck, rboxG(0.006, 0.032, 0.026, 0.003), MAT.gold, side * 0.063, y, -0.03)
  })

  // The tailpiece rises from the saddle at the bottom edge; the endpin leaves the bottom block.
  const tail = new THREE.Group()
  tail.position.set(0, 0.05, archZ + 0.016)
  tail.rotation.x = 0.13
  bass.add(tail)
  const tailpiece = smoothOutline(
    mirrored([
      [0, 0],
      [0.022, 0.004],
      [0.044, 0.2],
      [0.054, 0.3],
      [0.03, 0.33],
      [0, 0.332]
    ]),
    48
  )
  add(tail, slab(tailpiece, 0.012, { bevel: 0.002 }), MAT.plastic)
  add(bass, boxG(0.07, 0.016, 0.016), MAT.plastic, 0, 0.012, archZ + 0.006)
  const pinZ = back + ribs / 2
  add(bass, cylG(0.022, 0.026, 0.03, 16), MAT.plastic, 0, -0.012, pinZ)
  tube(bass, [0, -0.02, pinZ], [0, -0.08, pinZ], 0.005, MAT.chrome, 10)
  add(bass, cylG(0.011, 0.014, 0.024, 12), MAT.rubber, 0, -0.086, pinZ)

  tail.updateMatrixWorld(true)
  const tailTop = new THREE.Vector3(0, 0.318, 0.012).applyMatrix4(tail.matrix)
  for (let i = 0; i < 4; i++) {
    const f = i / 3 - 0.5
    const atBridge = [f * 0.07, bridgeY, bridgeTop]
    const atNut = [f * 0.026, nutY, nutStringZ]
    tube(bass, [f * 0.05, tailTop.y, tailTop.z], atBridge, 0.0011, MAT.chrome, 8)
    tube(bass, atBridge, atNut, 0.0011, MAT.chrome, 8)
  }

  const model = new THREE.Group()
  root.add(model)
  bass.rotation.x = -THREE.MathUtils.degToRad(13)
  model.add(bass)
  bass.updateMatrixWorld(true)
  bass.position.y -= new THREE.Box3().setFromObject(bass).min.y
  highStool(model, -0.45, -0.32)
  centreFootprint(model)
}

/** A single-neck pedal steel on four legs: pedal bar, knee levers, a volume pedal and the player's seat. */
function buildPedalSteel(root) {
  // The player sits upstage of it: drawn with the seat toward +z, then turned round.
  const inner = facingUpstage(root)
  const steel = new THREE.Group()
  inner.add(steel)
  const length = 0.82
  const width = 0.27
  const thick = 0.075
  const bottom = 0.64
  const top = bottom + thick
  add(steel, rboxG(length, thick, width, 0.012), MAT.maple, 0, bottom + thick / 2, 0)
  for (const side of [-1, 1])
    add(
      steel,
      rboxG(0.022, thick + 0.024, width + 0.008, 0.005),
      MAT.silver,
      side * (length / 2 + 0.006),
      bottom + thick / 2 - 0.004,
      0
    )
  add(
    steel,
    new THREE.PlaneGeometry(0.56, 0.115),
    M.steelBoard,
    -0.055,
    top + 0.0012,
    0,
    -Math.PI / 2
  )

  // The keyhead at the left end, its keys toward the back; the changer at the right end.
  add(steel, rboxG(0.085, 0.03, 0.13, 0.006), MAT.silver, -0.375, top + 0.012, 0)
  for (let i = 0; i < 10; i++) {
    const x = -0.405 + (i % 5) * 0.015
    const y = top + (i < 5 ? 0.006 : 0.02)
    add(steel, cylG(0.0025, 0.0025, 0.022, 8), MAT.chrome, x, y, -0.076, Math.PI / 2)
    add(steel, rboxG(0.011, 0.009, 0.004, 0.0015), MAT.chrome, x, y, -0.088)
  }
  add(steel, boxG(0.008, 0.012, 0.096), MAT.chrome, -0.335, top + 0.009, 0)
  add(steel, rboxG(0.09, 0.034, 0.12, 0.006), MAT.silver, 0.37, top + 0.012, 0)
  add(steel, cylG(0.007, 0.007, 0.1, 14), MAT.chrome, 0.33, top + 0.016, 0, Math.PI / 2)
  add(steel, rboxG(0.032, 0.02, 0.1, 0.005), MAT.plastic, 0.245, top + 0.009, 0)
  for (let i = 0; i < 10; i++) {
    const z = -0.036 + i * 0.008
    tube(steel, [-0.335, top + 0.015, z], [0.33, top + 0.023, z], 0.0005, MAT.chrome, 6)
  }

  // Legs, cross shafts under the body, knee levers on the player's side.
  for (const x of [-0.36, 0.36]) {
    for (const z of [-0.09, 0.09]) {
      tube(steel, [x, bottom, z], [x, 0.02, z], 0.012, MAT.silver, 12)
      add(steel, cylG(0.016, 0.018, 0.02, 12), MAT.rubber, x, 0.01, z)
    }
  }
  for (const z of [-0.06, -0.01, 0.04, 0.085])
    tube(steel, [-0.38, bottom - 0.016, z], [0.38, bottom - 0.016, z], 0.0045, MAT.silver, 8)
  for (const [x, lean] of [
    [-0.2, -1],
    [-0.16, 0],
    [-0.12, 1],
    [0.06, -1],
    [0.11, 1]
  ]) {
    tube(
      steel,
      [x, bottom - 0.01, 0.112],
      [x + lean * 0.028, bottom - 0.085, 0.124],
      0.0048,
      MAT.silver,
      8
    )
    add(steel, cylG(0.008, 0.008, 0.026, 10), MAT.rubber, x + lean * 0.03, bottom - 0.098, 0.125)
  }

  // The pedal bar between the front legs, three pedals, their pull rods up to the shafts.
  const barY = 0.12
  const barZ = 0.18
  tube(steel, [-0.36, barY, barZ], [0.36, barY, barZ], 0.011, MAT.silver, 12)
  for (const x of [-0.36, 0.36])
    tube(steel, [x, barY, 0.09], [x, barY, barZ], 0.009, MAT.silver, 10)
  for (const x of [-0.17, -0.11, -0.05]) {
    add(steel, rboxG(0.042, 0.012, 0.15, 0.004), MAT.plastic, x, barY - 0.03, barZ + 0.07, 0.28)
    tube(steel, [x, barY + 0.006, barZ - 0.004], [x, bottom - 0.016, 0.085], 0.0032, MAT.chrome, 6)
  }

  // The volume pedal under the right foot, its cable up to the end plate.
  const pedal = new THREE.Group()
  pedal.position.set(0.12, 0, 0.3)
  steel.add(pedal)
  add(pedal, rboxG(0.11, 0.03, 0.24, 0.008), MAT.plastic, 0, 0.015, 0)
  add(pedal, rboxG(0.1, 0.014, 0.21, 0.005), MAT.plastic, 0, 0.05, 0, 0.12)
  add(
    pedal,
    new THREE.PlaneGeometry(0.084, 0.18),
    MAT.rubber,
    0,
    0.0575,
    0.002,
    -Math.PI / 2 + 0.12
  )
  const cable = new THREE.CatmullRomCurve3([
    new THREE.Vector3(0.425, bottom + 0.02, 0.06),
    new THREE.Vector3(0.44, 0.3, 0.14),
    new THREE.Vector3(0.3, 0.03, 0.24),
    new THREE.Vector3(0.17, 0.03, 0.2)
  ])
  add(steel, new THREE.TubeGeometry(cable, 28, 0.0035, 6), MAT.plastic)

  // The seat the player brings, its padded lid on a tolex box.
  const seatZ = 0.6
  add(steel, rboxG(0.4, 0.44, 0.28, 0.012), MAT.tolex, 0, 0.22, seatZ)
  add(steel, rboxG(0.41, 0.06, 0.29, 0.025), MAT.plastic, 0, 0.465, seatZ)
  for (const side of [-1, 1])
    add(steel, smallBox(0.015, 0.03, 0.12, 0.006), MAT.chrome, side * 0.205, 0.33, seatZ)
  centreFootprint(inner)
}

function buildElectricGuitar(root, { values }) {
  const guitar = new THREE.Group()
  const depth = 0.045
  const front = depth / 2
  const outline = electricGuitarOutline()
  // The sides take the burst's darkest texel, at the left edge of its canvas.
  add(
    guitar,
    slab(outline, depth, { uv: outlineUv(outline, [0.01, 0.5]), bevel: 0.004 }),
    finishMaterial(values.finish) ?? MAT.sunburst,
    0,
    0,
    -front
  )
  const guard = smoothOutline(
    [
      [0.032, 0.332],
      [0.063, 0.332],
      [0.09, 0.311],
      [0.106, 0.273],
      [0.11, 0.224],
      [0.117, 0.174],
      [0.122, 0.12],
      [0.112, 0.077],
      [0.09, 0.062],
      [0.07, 0.075],
      [0.058, 0.116],
      [0.045, 0.172],
      [-0.045, 0.176],
      [-0.081, 0.183],
      [-0.106, 0.215],
      [-0.112, 0.264],
      [-0.099, 0.307],
      [-0.068, 0.332],
      [-0.032, 0.332]
    ],
    64
  )
  add(guitar, slab(guard, 0.0025), MAT.whitePlastic, 0, 0, front)

  const top = front + 0.0025
  for (const [y, tilt] of [
    [0.19, 0.17],
    [0.243, 0],
    [0.298, 0]
  ]) {
    const pickup = new THREE.Group()
    pickup.position.set(0, y, top)
    pickup.rotation.z = tilt
    guitar.add(pickup)
    add(pickup, rboxG(0.072, 0.018, 0.008, 0.003), MAT.plastic, 0, 0, 0.004)
    for (let i = 0; i < 6; i++)
      add(
        pickup,
        cylG(0.0022, 0.0022, 0.002, 8),
        MAT.chrome,
        -0.026 + i * 0.0104,
        0,
        0.0085,
        Math.PI / 2
      )
  }
  for (const [x, y] of [
    [0.079, 0.158],
    [0.09, 0.122],
    [0.094, 0.086]
  ]) {
    add(guitar, cylG(0.0105, 0.0115, 0.016, 16), MAT.whitePlastic, x, y, top + 0.008, Math.PI / 2)
  }
  add(guitar, boxG(0.004, 0.012, 0.012), MAT.whitePlastic, 0.068, 0.2, top + 0.006)
  add(guitar, boxG(0.072, 0.05, 0.004), MAT.chrome, 0, 0.14, front + 0.002)
  for (let i = 0; i < 6; i++)
    add(guitar, boxG(0.0095, 0.016, 0.009), MAT.chrome, -0.026 + i * 0.0104, 0.142, front + 0.0075)
  tube(guitar, [0.034, 0.122, front + 0.006], [0.075, 0.03, front + 0.02], 0.002, MAT.chrome)
  add(
    guitar,
    cylG(0.004, 0.004, 0.022, 10),
    MAT.whitePlastic,
    0.079,
    0.02,
    front + 0.021,
    0,
    0,
    0.42
  )

  const { nutY, boardTop, atNut } = guitarNeck(guitar, {
    face: front,
    bridgeY: 0.14,
    bridgeHeight: 0.012,
    boardHeight: 0.0115,
    scale: 0.648,
    frets: 22,
    nutWidth: 0.043,
    endWidth: 0.056,
    neckMaterial: MAT.maple,
    strings: 6,
    gauge: 0.0006,
    stringSpread: 0.052
  })
  // Six in line on the bass side, low E nearest the nut; the headstock sits below the fretboard.
  const headZ = boardTop - 0.017
  const head = smoothOutline(
    [
      [-0.022, 0],
      [0.022, 0],
      [0.023, 0.04],
      [0.019, 0.1],
      [0.021, 0.148],
      [0.03, 0.178],
      [0.022, 0.196],
      [0.002, 0.199],
      [-0.022, 0.19],
      [-0.039, 0.168],
      [-0.047, 0.13],
      [-0.046, 0.08],
      [-0.038, 0.035]
    ],
    56
  ).map((point) => point.add(new THREE.Vector2(0, nutY)))
  add(guitar, slab(head, 0.014, { bevel: 0.002 }), MAT.maple, 0, 0, headZ - 0.014)
  const posts = Array.from({ length: 6 }, (_, i) => [-0.026, nutY + 0.03 + i * 0.0265, -1])
  tuners(guitar, posts, {
    faceZ: headZ,
    backZ: headZ - 0.014,
    keyOut: 0.016,
    keySize: [0.012, 0.016],
    postRadius: 0.0036,
    strings: atNut,
    gauge: 0.0006
  })
  onStand(root, guitar, outline)
}

function buildBassGuitar(root, { values }) {
  const guitar = new THREE.Group()
  const depth = 0.045
  const front = depth / 2
  // The electric's outline, wider and longer, its horns drawn out further.
  const outline = electricGuitarOutline().map(
    (point) => new THREE.Vector2(point.x * 1.04, point.y * 1.05 + Math.max(0, point.y - 0.33) * 0.2)
  )
  // Mapped across the outline, so a grained finish shows its wood across the body.
  add(
    guitar,
    slab(outline, depth, { uv: outlineUv(outline), bevel: 0.004 }),
    finishMaterial(values.finish) ?? MAT.blackLacquer,
    0,
    0,
    -front
  )
  const guard = smoothOutline(
    [
      [0.035, 0.362],
      [0.075, 0.36],
      [0.11, 0.33],
      [0.126, 0.28],
      [0.13, 0.2],
      [0.14, 0.13],
      [0.128, 0.07],
      [0.1, 0.055],
      [0.075, 0.075],
      [0.062, 0.13],
      [0.045, 0.2],
      [-0.055, 0.205],
      [-0.1, 0.22],
      [-0.126, 0.265],
      [-0.128, 0.32],
      [-0.105, 0.352],
      [-0.07, 0.362],
      [-0.035, 0.362]
    ],
    64
  )
  add(guitar, slab(guard, 0.0025), MAT.whitePlastic, 0, 0, front)
  const top = front + 0.0025
  // Split coil: the E-A half nearer the neck, the D-G half nearer the bridge.
  for (const [x, y] of [
    [-0.022, 0.262],
    [0.022, 0.236]
  ]) {
    add(guitar, rboxG(0.05, 0.022, 0.01, 0.004), MAT.plastic, x, y, top + 0.005)
    for (const dx of [-0.011, 0.011])
      add(guitar, cylG(0.0028, 0.0028, 0.002, 8), MAT.chrome, x + dx, y, top + 0.0105, Math.PI / 2)
  }
  for (const [x, y] of [
    [0.098, 0.12],
    [0.108, 0.078]
  ]) {
    add(guitar, cylG(0.012, 0.0125, 0.017, 18), MAT.chrome, x, y, top + 0.0085, Math.PI / 2)
  }
  add(guitar, boxG(0.074, 0.06, 0.004), MAT.chrome, 0, 0.088, front + 0.002)
  for (let i = 0; i < 4; i++)
    add(guitar, boxG(0.013, 0.02, 0.011), MAT.chrome, -0.0285 + i * 0.019, 0.09, front + 0.0075)

  const { nutY, boardTop, atNut } = guitarNeck(guitar, {
    face: front,
    bridgeY: 0.09,
    bridgeHeight: 0.013,
    boardHeight: 0.012,
    scale: 0.864,
    frets: 20,
    nutWidth: 0.042,
    endWidth: 0.064,
    neckMaterial: MAT.maple,
    strings: 4,
    gauge: 0.0009,
    stringSpread: 0.057
  })
  const headZ = boardTop - 0.017
  const head = smoothOutline(
    [
      [-0.021, 0],
      [0.021, 0],
      [0.024, 0.05],
      [0.021, 0.12],
      [0.026, 0.175],
      [0.036, 0.205],
      [0.026, 0.222],
      [0.002, 0.224],
      [-0.026, 0.212],
      [-0.046, 0.185],
      [-0.055, 0.14],
      [-0.054, 0.08],
      [-0.042, 0.035]
    ],
    56
  ).map((point) => point.add(new THREE.Vector2(0, nutY)))
  add(guitar, slab(head, 0.016, { bevel: 0.002 }), MAT.maple, 0, 0, headZ - 0.016)
  const posts = Array.from({ length: 4 }, (_, i) => [-0.029, nutY + 0.05 + i * 0.043, -1])
  tuners(guitar, posts, {
    faceZ: headZ,
    backZ: headZ - 0.016,
    keyOut: 0.018,
    keySize: [0.026, 0.022],
    postRadius: 0.006,
    strings: atNut,
    gauge: 0.0009
  })
  onStand(root, guitar, outline)
}

function buildAcousticGuitar(root) {
  const guitar = new THREE.Group()
  const depth = 0.11
  const front = depth / 2
  const outline = smoothOutline(
    mirrored([
      [0, 0],
      [0.09, 0.008],
      [0.155, 0.04],
      [0.19, 0.09],
      [0.2, 0.145],
      [0.19, 0.205],
      [0.163, 0.262],
      [0.138, 0.3],
      [0.14, 0.338],
      [0.147, 0.39],
      [0.141, 0.44],
      [0.12, 0.476],
      [0.075, 0.496],
      [0.03, 0.5],
      [0, 0.5]
    ]),
    110
  )
  add(guitar, slab(outline, depth, { bevel: 0.003 }), MAT.mahogany, 0, 0, -front)
  add(guitar, slab(outline, 0.001, { uv: outlineUv(outline) }), MAT.spruce, 0, 0, front)
  const face = front + 0.001
  const hole = 0.355
  add(guitar, new THREE.CircleGeometry(0.05, 36), MAT.rubber, 0, hole, face + 0.0005)
  add(guitar, new THREE.RingGeometry(0.053, 0.062, 40), MAT.whitePlastic, 0, hole, face + 0.0004)
  add(guitar, new THREE.RingGeometry(0.0645, 0.068, 40), MAT.plastic, 0, hole, face + 0.0004)
  const guard = smoothOutline(
    [
      [0.072, 0.3],
      [0.11, 0.29],
      [0.135, 0.33],
      [0.125, 0.385],
      [0.09, 0.41],
      [0.07, 0.392],
      [0.075, 0.345]
    ],
    40
  )
  add(guitar, slab(guard, 0.0012), MAT.plastic, 0, 0, face)
  const bridgeY = 0.213
  add(guitar, rboxG(0.155, 0.032, 0.009, 0.003), MAT.plastic, 0, bridgeY - 0.004, face + 0.0045)
  add(guitar, boxG(0.075, 0.003, 0.004), MAT.whitePlastic, 0, bridgeY, face + 0.0105)
  for (let i = 0; i < 6; i++) {
    add(
      guitar,
      cylG(0.0028, 0.0028, 0.003, 8),
      MAT.whitePlastic,
      -0.026 + i * 0.0104,
      bridgeY - 0.012,
      face + 0.0102,
      Math.PI / 2
    )
  }

  const { nutY, boardTop, atNut } = guitarNeck(guitar, {
    face,
    bridgeY,
    bridgeHeight: 0.0125,
    boardHeight: 0.0065,
    scale: 0.645,
    frets: 20,
    nutWidth: 0.044,
    endWidth: 0.055,
    heelY: 0.49,
    neckMaterial: MAT.mahogany,
    strings: 6,
    gauge: 0.0006,
    stringSpread: 0.054
  })
  // The heel: the back of the neck curving down into the top of the body, drawn side on and extruded across.
  const heel = new THREE.Shape()
  heel.moveTo(boardTop - 0.028, 0.49)
  heel.lineTo(boardTop - 0.028, 0.535)
  heel.quadraticCurveTo(0, 0.53, -0.03, 0.49)
  add(
    guitar,
    new THREE.ExtrudeGeometry(heel, { depth: 0.05, bevelEnabled: false }).rotateY(-Math.PI / 2),
    MAT.mahogany,
    0.025
  )
  // The headstock tilts back from the nut, three tuners a side; the low E goes to the top bass-side post.
  const head = new THREE.Group()
  head.position.set(0, nutY + 0.004, boardTop - 0.006)
  head.rotation.x = -0.24
  guitar.add(head)
  const plate = smoothOutline(
    mirrored([
      [0, 0],
      [0.025, 0],
      [0.032, 0.025],
      [0.037, 0.075],
      [0.04, 0.14],
      [0.032, 0.158],
      [0.012, 0.162],
      [0, 0.158]
    ]),
    48
  )
  add(head, slab(plate, 0.015, { bevel: 0.002 }), MAT.mahogany, 0, 0, -0.015)
  add(head, new THREE.ShapeGeometry(new THREE.Shape(plate)), MAT.plastic, 0, 0, 0.0004)
  head.updateMatrix()
  const intoHead = head.matrix.clone().invert()
  // The rows sit outside the outer strings, so the A and the low E pass inside the posts below theirs.
  const posts = []
  for (let i = 0; i < 3; i++)
    posts.push([-0.025, 0.05 + i * 0.037, -1], [0.025, 0.05 + i * 0.037, 1])
  const strings = [2, 3, 1, 4, 0, 5].map((s) =>
    new THREE.Vector3(...atNut[s]).applyMatrix4(intoHead).toArray()
  )
  tuners(head, posts, {
    faceZ: 0,
    backZ: -0.015,
    keyOut: 0.014,
    keySize: [0.014, 0.018],
    postRadius: 0.0035,
    strings,
    gauge: 0.0006
  })
  onStand(root, guitar, outline)
}

/** None of this family's models takes the element's colour. */
export const COLOURED = []

export const BUILDERS = {
  electric_guitar: buildElectricGuitar,
  acoustic_guitar: buildAcousticGuitar,
  bass_guitar: buildBassGuitar,
  electric_guitar_single_cut: buildSingleCut,
  electric_guitar_hollow: buildSemiHollow,
  electric_guitar_slab: buildSlab,
  classical_guitar: buildClassical,
  bass_guitar_5: buildBassFive,
  acoustic_bass: buildAcousticBass,
  double_bass: buildDoubleBass,
  pedal_steel: buildPedalSteel
}
