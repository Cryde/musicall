// Strings: the violin, the viola and the cello, a concert harp, and six plucked folk instruments.
// Each stands the way it is left on stage between songs, facing the audience (+z). A plucked
// instrument is built along +y from the bottom of its body, front +z, bass side toward -x, then set
// on its stand.
import * as THREE from 'three'
import {
  add,
  archedPlate,
  archHeight,
  boxG,
  centreFootprint,
  chair,
  cylG,
  guitarNeck,
  oneTexel,
  outlineUv,
  rboxG,
  retint,
  roundedRect,
  slab,
  smallBox,
  tiltedHead,
  tripod,
  tube,
  v2
} from '../../geometry.js'
import { lazyRecord } from '../../lazyRecord.js'
import { MAT, std } from '../../materials.js'
import { mirrored, smoothOutline, violinOutline } from '../../outlines.js'
import {
  binding,
  bodyTexture,
  CREAM,
  canvasTexture,
  circle,
  outlinePath,
  rimShade,
  TEXTURES,
  woodGrain
} from '../../textures.js'

const deg = THREE.MathUtils.degToRad

// The body outlines are in metres, from the bottom centre.

// A teardrop: the full lower bout narrowing to a point at the neck.
const MANDOLIN = smoothOutline(
  mirrored([
    [0, 0],
    [0.074, 0.01],
    [0.114, 0.044],
    [0.126, 0.096],
    [0.12, 0.146],
    [0.1, 0.192],
    [0.074, 0.234],
    [0.05, 0.268],
    [0.031, 0.293],
    [0.017, 0.306],
    [0, 0.31]
  ]),
  96
)

// A concert ukulele: a small figure of eight.
const UKULELE = smoothOutline(
  mirrored([
    [0, 0],
    [0.055, 0.006],
    [0.09, 0.03],
    [0.102, 0.07],
    [0.098, 0.11],
    [0.082, 0.145],
    [0.07, 0.168],
    [0.073, 0.195],
    [0.08, 0.225],
    [0.074, 0.255],
    [0.05, 0.274],
    [0.02, 0.28],
    [0, 0.28]
  ]),
  96
)

// A round bowl-backed body, smaller and rounder than the oud's pear.
const BOUZOUKI = smoothOutline(
  mirrored([
    [0, 0],
    [0.08, 0.012],
    [0.13, 0.05],
    [0.152, 0.11],
    [0.155, 0.17],
    [0.145, 0.23],
    [0.12, 0.29],
    [0.085, 0.345],
    [0.05, 0.39],
    [0.026, 0.418],
    [0, 0.428]
  ]),
  96
)

// The oud's pear: widest low down, a long taper to the neck.
const OUD = smoothOutline(
  mirrored([
    [0, 0],
    [0.09, 0.012],
    [0.15, 0.05],
    [0.178, 0.11],
    [0.18, 0.17],
    [0.168, 0.235],
    [0.14, 0.3],
    [0.105, 0.36],
    [0.072, 0.415],
    [0.047, 0.455],
    [0.032, 0.48],
    [0, 0.49]
  ]),
  110
)

// The harp's neck in the string plane (xy), from the soundbox's shoulder at -x to the column at +x.
const HARP_NECK = smoothOutline(
  [
    [-0.58, 1.36],
    [-0.47, 1.43],
    [-0.35, 1.46],
    [-0.21, 1.445],
    [-0.05, 1.48],
    [0.1, 1.55],
    [0.24, 1.6],
    [0.35, 1.615],
    [0.36, 1.7],
    [0.24, 1.715],
    [0.1, 1.67],
    [-0.05, 1.6],
    [-0.2, 1.565],
    [-0.32, 1.59],
    [-0.43, 1.605],
    [-0.54, 1.565],
    [-0.61, 1.46]
  ],
  120
)

function disc(ctx, [x, y], r, colour) {
  ctx.fillStyle = colour
  circle(ctx, x, y, r)
}

function ring(ctx, [x, y], r, width, colour) {
  ctx.strokeStyle = colour
  ctx.lineWidth = width
  ctx.beginPath()
  ctx.arc(x, y, r, 0, Math.PI * 2)
  ctx.stroke()
}

function oval(ctx, [x, y], rx, ry, colour) {
  ctx.fillStyle = colour
  ctx.beginPath()
  ctx.ellipse(x, y, rx, ry, 0, 0, Math.PI * 2)
  ctx.fill()
}

/** An oud's carved rosette: a dark disc behind a light lattice of rings, spokes and petals. */
function lattice(ctx, at, r, scale) {
  const [x, y] = at
  const R = r * scale
  disc(ctx, at, R * 1.14, '#6b3d18')
  disc(ctx, at, R, '#160b05')
  ctx.strokeStyle = '#d2ae74'
  ctx.lineWidth = Math.max(1, R * 0.07)
  for (const k of [0.32, 0.66, 0.97]) {
    ctx.beginPath()
    ctx.arc(x, y, R * k, 0, Math.PI * 2)
    ctx.stroke()
  }
  for (let i = 0; i < 12; i++) {
    const a = (i / 12) * Math.PI * 2
    ctx.beginPath()
    ctx.moveTo(x + Math.cos(a) * R * 0.32, y + Math.sin(a) * R * 0.32)
    ctx.lineTo(x + Math.cos(a) * R * 0.97, y + Math.sin(a) * R * 0.97)
    ctx.stroke()
    ctx.beginPath()
    ctx.arc(
      x + Math.cos(a + Math.PI / 12) * R * 0.5,
      y + Math.sin(a + Math.PI / 12) * R * 0.5,
      R * 0.1,
      0,
      Math.PI * 2
    )
    ctx.stroke()
  }
}

const TEX = lazyRecord({
  // A sunburst top, cream binding, the oval hole of a teardrop mandolin.
  mandolinTop: () =>
    bodyTexture(MANDOLIN, {
      outside: '#2a1408',
      side: '#3a1a0a',
      paint: (ctx, w, h, { outline, at, scale }) => {
        const burst = ctx.createRadialGradient(...at(0, 0.12), 0, ...at(0, 0.12), 0.17 * scale)
        burst.addColorStop(0, '#e8ad55')
        burst.addColorStop(0.45, '#c97c2a')
        burst.addColorStop(0.78, '#6e3412')
        burst.addColorStop(1, '#2a1006')
        ctx.fillStyle = burst
        ctx.fillRect(0, 0, w, h)
        woodGrain(ctx, w, h, 'rgba(60, 25, 5, 0.12)', 46)
        binding(ctx, outline, CREAM, 0.0035 * scale)
        oval(ctx, at(0, 0.172), 0.031 * scale, 0.045 * scale, CREAM)
        oval(ctx, at(0, 0.172), 0.0275 * scale, 0.0415 * scale, '#1d0d05')
        oval(ctx, at(0, 0.172), 0.025 * scale, 0.039 * scale, '#0a0503')
      }
    }),

  // Koa: a golden red top with soft flame across the grain, cream binding and rosette.
  ukuleleTop: () =>
    bodyTexture(UKULELE, {
      outside: CREAM,
      side: '#7e3c19',
      paint: (ctx, w, h, { outline, at, scale }) => {
        ctx.fillStyle = '#bd6c30'
        ctx.fillRect(0, 0, w, h)
        for (let i = 0; i < 20; i++) {
          ctx.fillStyle = i % 2 ? 'rgba(255, 214, 150, 0.12)' : 'rgba(90, 35, 10, 0.12)'
          ctx.fillRect(0, (i / 20) * h, w, h / 20)
        }
        woodGrain(ctx, w, h, 'rgba(80, 30, 8, 0.2)', 40)
        rimShade(ctx, outline, 'rgba(70, 25, 5, 0.1)', 4, 0.006 * scale)
        binding(ctx, outline, CREAM, 0.003 * scale)
        ring(ctx, at(0, 0.205), 0.0315 * scale, 0.006 * scale, CREAM)
        ring(ctx, at(0, 0.205), 0.0315 * scale, 0.0015 * scale, '#2a1408')
        disc(ctx, at(0, 0.205), 0.026 * scale, '#120804')
      }
    }),

  // Spruce with a black and pearl border, a pearl ring round the hole and a black guard.
  bouzoukiTop: () =>
    bodyTexture(BOUZOUKI, {
      outside: '#16100c',
      side: '#16100c',
      paint: (ctx, w, h, { at, scale, points }) => {
        // An amber lacquered top, so it never reads as the oud's pale one in a thumbnail.
        ctx.fillStyle = '#d9a55a'
        ctx.fillRect(0, 0, w, h)
        woodGrain(ctx, w, h, 'rgba(120, 70, 20, 0.2)', 60)
        ctx.lineJoin = 'round'
        ctx.lineWidth = 0.022 * scale
        ctx.strokeStyle = '#16100c'
        ctx.stroke(outlinePath(points, w, h))
        ctx.setLineDash([0.004 * scale, 0.005 * scale])
        ctx.lineCap = 'round'
        ctx.lineWidth = 0.0035 * scale
        ctx.strokeStyle = '#f4f1e8'
        ctx.stroke(outlinePath(points, w, h, 1 - (0.013 * scale) / w))
        ctx.setLineDash([])
        disc(ctx, at(0, 0.19), 0.046 * scale, '#16100c')
        ring(ctx, at(0, 0.19), 0.04 * scale, 0.005 * scale, '#f4f1e8')
        disc(ctx, at(0, 0.19), 0.032 * scale, '#0a0604')
        ctx.fillStyle = '#16100c'
        ctx.beginPath()
        ctx.ellipse(...at(0.074, 0.115), 0.036 * scale, 0.058 * scale, -0.35, 0, Math.PI * 2)
        ctx.fill()
        for (const [x, y] of [
          [0.07, 0.085],
          [0.078, 0.115],
          [0.082, 0.145]
        ])
          disc(ctx, at(x, y), 0.004 * scale, '#f4f1e8')
      }
    }),

  // Light spruce, a dark border, the big carved rosette and two small ones, the dark guard below.
  oudTop: () =>
    bodyTexture(OUD, {
      outside: '#1c0f07',
      side: '#1c0f07',
      paint: (ctx, w, h, { outline, at, scale }) => {
        ctx.fillStyle = '#dfc28a'
        ctx.fillRect(0, 0, w, h)
        woodGrain(ctx, w, h, 'rgba(140, 90, 35, 0.15)', 64)
        binding(ctx, outline, '#2a1609', 0.006 * scale)
        binding(ctx, outline, '#c9a46a', 0.0075 * scale)
        binding(ctx, outline, '#2a1609', 0.0055 * scale)
        // The guard: grained wood inside a pale inlay, so it never reads as a second, solid hole.
        const [gx, gy] = at(0, 0.165)
        oval(ctx, [gx, gy], 0.061 * scale, 0.055 * scale, '#c9a46a')
        oval(ctx, [gx, gy], 0.055 * scale, 0.049 * scale, '#5a3214')
        ctx.save()
        ctx.beginPath()
        ctx.ellipse(gx, gy, 0.055 * scale, 0.049 * scale, 0, 0, Math.PI * 2)
        ctx.clip()
        woodGrain(ctx, w, h, 'rgba(25, 12, 4, 0.45)', 90)
        ctx.restore()
        lattice(ctx, at(0, 0.29), 0.05, scale)
        for (const side of [-1, 1]) lattice(ctx, at(side * 0.068, 0.37), 0.021, scale)
      }
    }),

  // Alternating light and dark staves, cream seams: the striped bowl of a bouzouki.
  bouzoukiStaves: () =>
    canvasTexture(512, 64, (ctx, w, h) => {
      const staves = 22
      const width = w / staves
      for (let i = 0; i < staves; i++) {
        ctx.fillStyle = i % 2 ? '#dcb47a' : '#4a2412'
        ctx.fillRect(i * width, 0, width, h)
        ctx.fillStyle = CREAM
        ctx.fillRect(i * width, 0, 1.5, h)
      }
    }),

  // The sitar's soundboard: pale wood, a painted border of dots and a flower in the middle.
  tabli: () =>
    canvasTexture(256, 256, (ctx, w, h) => {
      ctx.fillStyle = '#d8aa66'
      ctx.fillRect(0, 0, w, h)
      woodGrain(ctx, w, h, 'rgba(120, 70, 25, 0.14)', 40)
      const c = [w / 2, h / 2]
      ring(ctx, c, 122, 10, '#4c2410')
      ring(ctx, c, 109, 3, CREAM)
      for (let i = 0; i < 40; i++) {
        const a = (i / 40) * Math.PI * 2
        disc(ctx, [c[0] + Math.cos(a) * 101, c[1] + Math.sin(a) * 101], 3, '#4c2410')
      }
      for (let i = 0; i < 8; i++) {
        const a = (i / 8) * Math.PI * 2
        ctx.save()
        ctx.translate(c[0] + Math.cos(a) * 26, c[1] + Math.sin(a) * 26)
        ctx.rotate(a)
        oval(ctx, [0, 0], 20, 9, CREAM)
        ctx.restore()
      }
      disc(ctx, c, 14, '#4c2410')
      ring(ctx, c, 52, 3, '#4c2410')
    }),

  // A floor rug unlike the drum rug: an indigo field, a saffron border, cream motifs.
  rug: () =>
    canvasTexture(512, 352, (ctx, w, h) => {
      ctx.fillStyle = '#c98b2e'
      ctx.fillRect(0, 0, w, h)
      ctx.fillStyle = '#5a1c22'
      ctx.fillRect(26, 26, w - 52, h - 52)
      ctx.fillStyle = '#1e3456'
      ctx.fillRect(33, 33, w - 66, h - 66)
      ctx.fillStyle = '#5a1c22'
      for (let x = 8; x < w; x += 18) {
        circle(ctx, x, 13, 4)
        circle(ctx, x, h - 13, 4)
      }
      for (let y = 26; y < h - 20; y += 18) {
        circle(ctx, 13, y, 4)
        circle(ctx, w - 13, y, 4)
      }
      const diamond = (x, y, r, colour) => {
        ctx.fillStyle = colour
        ctx.beginPath()
        ctx.moveTo(x, y - r)
        ctx.lineTo(x + r, y)
        ctx.lineTo(x, y + r)
        ctx.lineTo(x - r, y)
        ctx.closePath()
        ctx.fill()
      }
      for (let x = 58; x < w - 40; x += 34)
        for (let y = 56; y < h - 40; y += 34) diamond(x, y, 5, '#e6d6ad')
      diamond(w / 2, h / 2, 92, '#c98b2e')
      diamond(w / 2, h / 2, 80, '#5a1c22')
      diamond(w / 2, h / 2, 54, '#e6d6ad')
      diamond(w / 2, h / 2, 26, '#1e3456')
    })
})

const M = lazyRecord({
  // The violin texture tinted: deeper and browner than the violin's and the double bass's orange.
  violaVarnish: () => std('#c9937c', 0.3, 0, { map: TEXTURES.violinTop }),
  celloVarnish: () => std('#ad7c62', 0.3, 0, { map: TEXTURES.violinTop }),
  gut: () => std('#e8d5a6', 0.45),
  mandolinTop: () => std('#ffffff', 0.3, 0, { map: TEX.mandolinTop }),
  ukuleleTop: () => std('#ffffff', 0.35, 0, { map: TEX.ukuleleTop }),
  bouzoukiTop: () => std('#ffffff', 0.35, 0, { map: TEX.bouzoukiTop }),
  bouzoukiStaves: () => std('#ffffff', 0.3, 0, { map: TEX.bouzoukiStaves }),
  oudTop: () => std('#ffffff', 0.4, 0, { map: TEX.oudTop }),
  tabli: () => std('#ffffff', 0.4, 0, { map: TEX.tabli }),
  sitarWood: () => std('#6e3414', 0.38),
  rug: () => std('#ffffff', 0.95, 0, { map: TEX.rug, envMapIntensity: 0.25 }),
  cushion: () => std('#7d1f2c', 0.92, 0, { envMapIntensity: 0.25 })
})

const trapezoid = (bottom, top, from, to) => [
  v2(-bottom / 2, from),
  v2(bottom / 2, from),
  v2(top / 2, to),
  v2(-top / 2, to)
]

/** Where a closed outline crosses the line y = value (the xs), or x = value with axis 'x' (the ys). */
function crossings(points, value, axis = 'y') {
  const found = []
  for (let i = 0; i < points.length; i++) {
    const a = points[i]
    const b = points[(i + 1) % points.length]
    const [ua, ub] = axis === 'y' ? [a.y, b.y] : [a.x, b.x]
    if ((ua <= value && ub > value) || (ub <= value && ua > value)) {
      const t = (value - ua) / (ub - ua)
      found.push(axis === 'y' ? a.x + t * (b.x - a.x) : a.y + t * (b.y - a.y))
    }
  }
  return found
}

const halfWidthAt = (points, y) => Math.max(0, ...crossings(points, y).map(Math.abs))

/**
 * A round back under an outline in the xy plane: half ellipses across its width, bulging toward -z and
 * `depth` deep where it is widest. Its rim is the outline at z = 0, where the flat top sits. `caps` closes
 * ends that are cut square, as a harp's soundbox is.
 */
function bowlBack(points, depth, { rings = 24, around = 14, caps = false } = {}) {
  const box = new THREE.Box2().setFromPoints(points)
  const widest = Math.max(...points.map((p) => Math.abs(p.x)))
  const positions = []
  const uvs = []
  const index = []
  const ends = []
  for (let r = 0; r <= rings; r++) {
    const s = r / rings
    // Rings bunch toward the ends, where the outline turns fastest.
    const y =
      box.min.y +
      1e-4 +
      (box.max.y - box.min.y - 2e-4) * (caps ? s : 0.5 - 0.5 * Math.cos(s * Math.PI))
    const half = halfWidthAt(points, y)
    const d = depth * (half / widest)
    const ringPoints = []
    for (let a = 0; a <= around; a++) {
      const t = (a / around) * Math.PI
      ringPoints.push([half * Math.cos(t), y, -d * Math.sin(t)])
      positions.push(...ringPoints[a])
      uvs.push(a / around, s)
    }
    if (r === 0 || r === rings) ends.push({ y, ringPoints, outward: r === 0 ? -1 : 1 })
  }
  const row = around + 1
  for (let r = 0; r < rings; r++) {
    for (let a = 0; a < around; a++) {
      const i = r * row + a
      index.push(i, i + 1, i + row, i + 1, i + row + 1, i + row)
    }
  }
  if (caps) {
    // Separate vertices, so each end keeps a flat normal rather than one averaged with the shell.
    for (const { y, ringPoints, outward } of ends) {
      const centre = positions.length / 3
      positions.push(0, y, 0)
      uvs.push(0.5, 0.5)
      for (const point of ringPoints) {
        positions.push(...point)
        uvs.push(0.5, 0.5)
      }
      for (let a = 0; a < around; a++) {
        const [p, q] = [centre + 1 + a, centre + 2 + a]
        if (outward > 0) index.push(centre, p, q)
        else index.push(centre, q, p)
      }
    }
  }
  const geometry = new THREE.BufferGeometry()
  geometry.setAttribute('position', new THREE.Float32BufferAttribute(positions, 3))
  geometry.setAttribute('uv', new THREE.Float32BufferAttribute(uvs, 2))
  geometry.setIndex(index)
  geometry.computeVertexNormals()
  return geometry
}

/** The back of a neck curving down into a body, drawn side on and extruded across: from the neck's back to `bottom`. */
function heel(instrument, neckBack, bottom, from, to, width, wood) {
  const shape = new THREE.Shape()
  shape.moveTo(neckBack, from)
  shape.lineTo(neckBack, to)
  shape.quadraticCurveTo(bottom + 0.4 * (neckBack - bottom), to - 0.005, bottom, from)
  add(
    instrument,
    new THREE.ExtrudeGeometry(shape, { depth: width, bevelEnabled: false }).rotateY(-Math.PI / 2),
    wood,
    width / 2
  )
}

/** Courses of two strings from `from` [y, z] spread `fromSpread` to `to` [y, z] spread `toSpread`; returns the far ends. */
function courses(
  parent,
  count,
  from,
  to,
  { fromSpread, toSpread, pair, gauge, material = MAT.chrome }
) {
  const ends = []
  for (let c = 0; c < count; c++) {
    const f = c / (count - 1) - 0.5
    for (const p of [-1, 1]) {
      const end = [f * toSpread + p * pair[1], to[0], to[1]]
      tube(parent, [f * fromSpread + p * pair[0], from[0], from[1]], end, gauge, material, 6)
      ends.push(end)
    }
  }
  return ends
}

/** Mandolin style tuners: a post through the face, a shaft out of the side behind it, a pearl button past the edge. */
function sideTuners(head, posts, ends, { faceZ, backZ, edge, gauge }) {
  posts.forEach(([x, y, side], i) => {
    add(head, cylG(0.0024, 0.0024, 0.012, 8), MAT.chrome, x, y, faceZ + 0.006, Math.PI / 2)
    tube(
      head,
      [x, y, backZ - 0.004],
      [side * (edge + 0.011), y, backZ - 0.004],
      0.0016,
      MAT.chrome,
      6
    )
    add(
      head,
      smallBox(0.009, 0.011, 0.004, 0.0015),
      MAT.whitePlastic,
      side * (edge + 0.0155),
      y,
      backZ - 0.004
    )
    tube(head, ends[i], [x - side * 0.0024, y, faceZ + 0.009], gauge, MAT.chrome, 6)
  })
  const ys = posts.map(([, y]) => y)
  const [low, high] = [Math.min(...ys) - 0.01, Math.max(...ys) + 0.01]
  for (const side of [-1, 1]) {
    const x = posts.find(([, , s]) => s === side)[0]
    add(head, boxG(0.012, high - low, 0.003), MAT.chrome, x, (low + high) / 2, backZ - 0.0015)
  }
}

/** Guitar style tuners with light keys: a post on the face, a gear behind, the key out past the edge. */
function keyTuners(head, posts, ends, { faceZ, backZ, keyOut, key, gauge, stringMaterial }) {
  posts.forEach(([x, y, side], i) => {
    add(head, cylG(0.003, 0.003, 0.012, 10), MAT.chrome, x, y, faceZ + 0.006, Math.PI / 2)
    add(head, boxG(0.013, 0.013, 0.01), MAT.chrome, x + side * 0.003, y, backZ - 0.005)
    add(
      head,
      cylG(0.002, 0.002, keyOut, 6),
      MAT.chrome,
      x + side * (0.0095 + keyOut / 2),
      y,
      backZ - 0.005,
      0,
      0,
      Math.PI / 2
    )
    add(
      head,
      smallBox(key[0], key[1], 0.004, 0.0015),
      MAT.chrome,
      x + side * (0.0095 + keyOut + key[0] / 2),
      y,
      backZ - 0.005
    )
    tube(head, ends[i], [x - side * 0.003, y, faceZ + 0.009], gauge, stringMaterial, 6)
  })
}

/** The vertices of an instrument's parts up to `bodyTop` along its length, in the frame of its parent. */
function bodyPoints(instrument, bodyTop) {
  instrument.updateMatrixWorld(true)
  const intoInstrument = instrument.matrixWorld.clone().invert()
  const points = []
  instrument.traverse((mesh) => {
    if (!mesh.isMesh) return
    const matrix = intoInstrument.clone().multiply(mesh.matrixWorld)
    const position = mesh.geometry.attributes.position
    for (let i = 0; i < position.count; i++) {
      const point = new THREE.Vector3().fromBufferAttribute(position, i).applyMatrix4(matrix)
      if (point.y <= bodyTop) points.push(point.applyMatrix4(instrument.matrix))
    }
  })
  return points
}

/**
 * Leans an instrument on an A-frame stand fitted to its own back: it rests on two padded rails and against
 * the top pad. The frame stands behind every point of the body, so a round back nests between the arms as a
 * flat one does; without `padHeight` the pad sits where the back reaches furthest, the deepest point of a bowl.
 */
function aFrame(model, instrument, options) {
  const {
    lean,
    frameLean = lean,
    bodyTop,
    padHeight = null,
    cradle = 0.085,
    rail = 0.06,
    spread = [0.16, 0.105]
  } = options
  const { reach = null, frame = MAT.plastic, pad = MAT.rubber, k = 1, bar = 0.008 } = options
  instrument.rotation.x = -lean
  instrument.position.set(0, 0, 0)
  model.add(instrument)
  const points = bodyPoints(instrument, bodyTop)
  let low = Number.POSITIVE_INFINITY
  for (const p of points) if (Math.abs(Math.abs(p.x) - rail) < 0.012) low = Math.min(low, p.y)
  instrument.position.y = cradle - low
  for (const p of points) p.y += cradle - low

  const back = new THREE.Vector3(0, -Math.sin(frameLean), -Math.cos(frameLean))
  const padR = 0.016 * k
  let touch = null
  for (const p of points)
    if (p.y > cradle + 0.02 && (!touch || p.dot(back) > touch.dot(back))) touch = p
  const offset = touch.dot(back) + padR
  const zAt = (y) => -(offset + y * Math.sin(frameLean)) / Math.cos(frameLean)
  const top = padHeight ?? touch.y
  const foot = 0.012
  const widthAt = (y) => spread[0] + ((y - foot) / (top - foot)) * (spread[1] - spread[0])
  const arm = (y, side, inset = 0) => [side * (widthAt(y) - inset), y, zAt(y)]
  const backReach = reach ?? top * 0.8
  const backFoot = (side) => [side * spread[0] * 0.82, foot, zAt(top) - backReach]
  const railY = cradle - 0.011 * k
  let front = Number.NEGATIVE_INFINITY
  for (const p of points) if (p.y < cradle + 0.12 * k) front = Math.max(front, p.z)

  for (const side of [-1, 1]) {
    tube(model, arm(foot, side), arm(top, side), bar * k, frame)
    tube(model, arm(top, side), backFoot(side), bar * k, frame)
    for (const [x, y, z] of [arm(foot, side), backFoot(side)])
      add(model, cylG(0.014 * k, 0.014 * k, 0.03 * k, 12), pad, x, y, z, 0, 0, Math.PI / 2)
    // The padded rails turn up at their tips, so the instrument cannot slide off forward.
    const railBack = zAt(railY)
    tube(model, arm(cradle + 0.02 * k, side), [side * rail, railY, railBack], 0.006 * k, frame)
    tube(
      model,
      [side * rail, railY, railBack],
      [side * rail, railY, front + 0.035 * k],
      0.011 * k,
      pad,
      12
    )
    tube(
      model,
      [side * rail, railY, front + 0.03 * k],
      [side * rail, railY + 0.05 * k, front + 0.045 * k],
      0.009 * k,
      pad,
      12
    )
  }
  tube(model, arm(top, -1, -0.015 * k), arm(top, 1, -0.015 * k), padR, pad, 14)
  const crossY = cradle + 0.05 * k
  tube(model, arm(crossY, -1), arm(crossY, 1), 0.006 * k, frame)
  const onBackLeg = (side, y) => {
    const [a, b] = [arm(top, side), backFoot(side)]
    const t = (top - y) / (top - foot)
    return a.map((value, i) => value + t * (b[i] - value))
  }
  const backBar = Math.min(0.12 * k, top * 0.45)
  tube(model, onBackLeg(-1, backBar), onBackLeg(1, backBar), 0.006 * k, frame)
  centreFootprint(model)
}

/** The violin scaled up 12 %, upright on a small stand: tripod, post, a padded cradle and a neck yoke. */
function buildViola(root) {
  const S = 1.12
  const model = new THREE.Group()
  root.add(model)
  const viola = new THREE.Group()
  violinBody(viola)
  retint(viola, MAT.varnish, M.violaVarnish)
  viola.scale.setScalar(S)
  viola.rotation.x = -deg(10)
  viola.position.set(0, 0.2, 0)
  model.add(viola)
  viola.updateMatrix()
  // A point in the violin's own units, in the model's frame.
  const at = (x, y, z) => new THREE.Vector3(x, y, z).applyMatrix4(viola.matrix).toArray()
  const postZ = -0.13

  // The cradle: two padded arms under the lower bout, joined behind the back.
  for (const side of [-1, 1]) {
    tube(
      model,
      at(side * 0.062, 0.003, -0.014),
      at(side * 0.062, 0.003, 0.046),
      0.007,
      MAT.rubber,
      10
    )
    tube(
      model,
      at(side * 0.062, 0.003, 0.046),
      at(side * 0.062, 0.011, 0.054),
      0.006,
      MAT.rubber,
      10
    )
  }
  tube(model, at(-0.062, 0.003, -0.014), at(0.062, 0.003, -0.014), 0.006, MAT.plastic)
  const cradle = at(0, 0.003, -0.014)
  tube(model, cradle, [0, cradle[1], postZ], 0.006, MAT.plastic)

  // The neck yoke: a small padded fork round the back of the neck.
  for (const side of [-1, 1])
    tube(
      model,
      at(side * 0.018, 0.44, 0.0345),
      at(side * 0.018, 0.44, 0.056),
      0.005,
      MAT.rubber,
      10
    )
  tube(model, at(-0.018, 0.44, 0.0345), at(0.018, 0.44, 0.0345), 0.005, MAT.rubber, 10)
  const yoke = at(0, 0.44, 0.0345)
  tube(model, yoke, [0, yoke[1], postZ], 0.006, MAT.plastic)

  add(model, cylG(0.011, 0.011, 0.04, 12), MAT.plastic, 0, 0.08, postZ)
  tube(model, [0, 0.07, postZ], [0, yoke[1] + 0.006, postZ], 0.008, MAT.plastic)
  tripod(model, 0, postZ, 0.07, 0.19, MAT.plastic, 0.006, Math.PI / 2)
  for (let i = 0; i < 3; i++) {
    const a = Math.PI / 2 + (i * Math.PI * 2) / 3
    add(
      model,
      cylG(0.011, 0.011, 0.016, 10),
      MAT.rubber,
      Math.cos(a) * 0.19,
      0.008,
      postZ + Math.sin(a) * 0.19
    )
  }
  centreFootprint(model)
}

/** A cello on its endpin in a low stand that cradles its lower bout, leaning back 14 degrees, its chair behind: about 1.2 m. */
function buildCello(root) {
  const S = 2.12
  const outline = violinOutline().map((point) => point.clone().multiplyScalar(S))
  const cello = new THREE.Group()
  const rim = outlineUv(outline, [0.5, 0.004])
  const plain = (geometry) => oneTexel(geometry, 0.5, 0.004)
  const back = 0.006
  const ribs = 0.115
  add(cello, slab(outline, back, { uv: rim }), M.celloVarnish)
  const inset = outline.map((point) => point.clone().multiplyScalar(0.985).add(v2(0, 0.0057)))
  add(cello, slab(inset, ribs, { uv: rim }), M.celloVarnish, 0, 0, back)
  const topZ = back + ribs
  add(cello, slab(outline, 0.006, { uv: outlineUv(outline) }), M.celloVarnish, 0, 0, topZ)
  const archZ = topZ + 0.006
  const arch = 0.026
  add(cello, archedPlate(outline, arch), M.celloVarnish, 0, 0, archZ + 0.0003)

  // The bridge, cut out with a heart, its feet a little down the arch from the crown.
  const bridgeY = 0.16 * S
  const bridgeBase = archZ + archHeight(outline, arch, 0.035, bridgeY) - 0.002
  const shoulder = [0.031, 0.073]
  const peak = 0.084
  const bridge = new THREE.Shape()
  bridge.moveTo(-0.0465, 0)
  bridge.lineTo(-0.021, 0)
  bridge.quadraticCurveTo(0, 0.021, 0.021, 0)
  bridge.lineTo(0.0465, 0)
  bridge.lineTo(0.0434, 0.01)
  bridge.quadraticCurveTo(0.0223, 0.034, shoulder[0], shoulder[1])
  bridge.quadraticCurveTo(0, 2 * peak - shoulder[1], -shoulder[0], shoulder[1])
  bridge.quadraticCurveTo(-0.0223, 0.034, -0.0434, 0.01)
  bridge.closePath()
  const heart = new THREE.Path()
  heart.absellipse(0, 0.047, 0.009, 0.012, 0, Math.PI * 2, false)
  bridge.holes.push(heart)
  add(
    cello,
    new THREE.ExtrudeGeometry(bridge, { depth: 0.007, bevelEnabled: false }),
    MAT.maple,
    0,
    bridgeY + 0.0035,
    bridgeBase,
    Math.PI / 2
  )
  // The top edge of the bridge is a quadratic arc: each string sits on it.
  const onBridge = (x) => {
    const t = (x / shoulder[0] + 1) / 2
    return (
      bridgeBase +
      shoulder[1] * ((1 - t) ** 2 + t ** 2) +
      (2 * peak - shoulder[1]) * 2 * t * (1 - t)
    )
  }

  // The neck tilts back so the fingerboard follows the strings, about 7 mm under them at its end.
  const nutY = bridgeY + 0.695
  const nutZ = archZ + 0.022
  const nutStringZ = nutZ + 0.002
  const boardLength = 0.58
  const fall = ((onBridge(0) - nutStringZ) * boardLength) / (nutY - bridgeY)
  const angle = Math.atan((fall + 0.002 - 0.007) / boardLength)
  const neck = new THREE.Group()
  neck.position.set(0, nutY, nutZ - 0.009)
  neck.rotation.x = -angle
  cello.add(neck)
  add(neck, slab(trapezoid(0.062, 0.031, -boardLength, 0.003), 0.009), MAT.plastic)
  add(neck, plain(slab(trapezoid(0.042, 0.032, -0.3, 0.003), 0.036)), M.celloVarnish, 0, 0, -0.036)
  add(neck, boxG(0.031, 0.004, 0.005), MAT.paper, 0, 0.003, 0.0115)
  // The pegbox, open at the front, four ebony pegs and the scroll.
  add(neck, plain(boxG(0.04, 0.125, 0.046)), M.celloVarnish, 0, 0.066, -0.016)
  add(neck, new THREE.PlaneGeometry(0.026, 0.1), MAT.plastic, 0, 0.068, 0.0071)
  add(
    neck,
    plain(cylG(0.035, 0.035, 0.042, 20)),
    M.celloVarnish,
    0,
    0.15,
    -0.013,
    0,
    0,
    Math.PI / 2
  )
  add(
    neck,
    plain(cylG(0.018, 0.018, 0.048, 16)),
    M.celloVarnish,
    0,
    0.157,
    -0.007,
    0,
    0,
    Math.PI / 2
  )
  ;[0.03, 0.054, 0.078, 0.102].forEach((y, i) => {
    const side = i % 2 ? 1 : -1
    add(neck, cylG(0.004, 0.005, 0.05, 8), MAT.plastic, side * 0.012, y, -0.016, 0, 0, Math.PI / 2)
    add(neck, smallBox(0.007, 0.026, 0.02, 0.003), MAT.plastic, side * 0.042, y, -0.016)
  })

  // The tailpiece rises from the saddle at the bottom edge, its four fine tuners near the top.
  const tail = new THREE.Group()
  tail.position.set(0, 0.04, archZ + 0.01)
  tail.rotation.x = 0.1
  cello.add(tail)
  const tailpiece = smoothOutline(
    mirrored([
      [0, 0],
      [0.014, 0.003],
      [0.03, 0.15],
      [0.036, 0.212],
      [0.02, 0.23],
      [0, 0.232]
    ]),
    40
  )
  add(tail, slab(tailpiece, 0.008, { bevel: 0.0015 }), MAT.plastic)
  for (let i = 0; i < 4; i++)
    add(tail, smallBox(0.007, 0.016, 0.008, 0.002), MAT.chrome, (i / 3 - 0.5) * 0.045, 0.195, 0.012)
  add(cello, boxG(0.05, 0.012, 0.012), MAT.plastic, 0, 0.009, archZ + 0.004)
  tail.updateMatrix()
  const tailTop = new THREE.Vector3(0, 0.222, 0.009).applyMatrix4(tail.matrix)
  for (let i = 0; i < 4; i++) {
    const f = i / 3 - 0.5
    const atBridge = [f * 0.05, bridgeY, onBridge(f * 0.05) + 0.0008]
    tube(cello, [f * 0.032, tailTop.y, tailTop.z], atBridge, 0.0009, MAT.chrome, 6)
    tube(cello, atBridge, [f * 0.021, nutY, nutStringZ], 0.0009, MAT.chrome, 6)
  }

  // The endpin, pulled in to a few centimetres, its tip in the stand's rubber cup.
  const pinZ = back + ribs / 2
  add(cello, cylG(0.018, 0.022, 0.024, 14), MAT.plastic, 0, -0.008, pinZ)
  tube(cello, [0, -0.016, pinZ], [0, -0.068, pinZ], 0.0045, MAT.chrome, 10)

  const model = new THREE.Group()
  root.add(model)
  cello.rotation.x = -deg(14)
  model.add(cello)
  cello.updateMatrix()
  const tip = new THREE.Vector3(0, -0.068, pinZ).applyMatrix4(cello.matrix)
  cello.position.set(-tip.x, 0.018 - tip.y, -tip.z)
  cello.updateMatrix()
  const at = (x, y, z) => new THREE.Vector3(x, y, z).applyMatrix4(cello.matrix).toArray()

  // The stand: a rubber cup for the endpin, a floor bar back to a short post, a padded U round the lower bout.
  add(
    cello,
    new THREE.TubeGeometry(
      new THREE.CatmullRomCurve3([
        new THREE.Vector3(-0.232, 0.18, 0.085),
        new THREE.Vector3(-0.232, 0.18, 0.02),
        new THREE.Vector3(-0.218, 0.18, -0.008),
        new THREE.Vector3(-0.16, 0.18, -0.013),
        new THREE.Vector3(0, 0.18, -0.013),
        new THREE.Vector3(0.16, 0.18, -0.013),
        new THREE.Vector3(0.218, 0.18, -0.008),
        new THREE.Vector3(0.232, 0.18, 0.02),
        new THREE.Vector3(0.232, 0.18, 0.085)
      ]),
      32,
      0.012,
      8,
      false
    ),
    MAT.rubber
  )
  const yoke = at(0, 0.18, -0.026)
  const postZ = yoke[2] - 0.035
  tube(model, yoke, [0, yoke[1], postZ], 0.009, MAT.plastic)
  tube(model, [0, 0.016, postZ], [0, yoke[1] + 0.01, postZ], 0.012, MAT.plastic)
  add(model, cylG(0.032, 0.034, 0.024, 16), MAT.rubber, 0, 0.012, 0)
  add(model, boxG(0.045, 0.016, -postZ + 0.03), MAT.plastic, 0, 0.008, postZ / 2)
  add(model, boxG(0.38, 0.016, 0.045), MAT.plastic, 0, 0.008, postZ)
  for (const side of [-1, 1])
    add(model, cylG(0.016, 0.016, 0.012, 10), MAT.rubber, side * 0.19, 0.006, postZ)

  chair(model, -0.12, at(0, 1.2, 0)[2] - 0.36)
  centreFootprint(model)
}

/** A harp bench: padded top on a wooden frame. */
function harpBench(parent, x, z) {
  const seat = 0.56
  add(parent, rboxG(0.36, 0.07, 0.54, 0.02), MAT.velvet, x, seat - 0.035, z)
  add(parent, boxG(0.32, 0.05, 0.5), MAT.maple, x, seat - 0.095, z)
  for (const sx of [-1, 1])
    for (const sz of [-1, 1])
      add(
        parent,
        boxG(0.04, seat - 0.1, 0.04),
        MAT.maple,
        x + sx * 0.14,
        (seat - 0.1) / 2,
        z + sz * 0.22
      )
}

/** A concert harp, its strings facing the audience: column, carved neck, soundbox, pedals on the base, 47 strings, its bench. */
function buildHarp(root) {
  const model = new THREE.Group()
  root.add(model)
  // The string plane is xy: the column at +x, the soundbox rising from the base toward the harpist at -x.
  const A = v2(0.2, 0.145)
  // biome-ignore lint/suspicious/noApproximativeNumericConstant: a height in metres, not the square root of 2
  const B = v2(-0.54, 1.414)
  const length = B.distanceTo(A)
  const d = B.clone().sub(A).normalize()
  const n = v2(d.y, -d.x)
  const soundbox = new THREE.Group()
  soundbox.position.set(A.x, A.y, 0)
  soundbox.quaternion.setFromRotationMatrix(
    new THREE.Matrix4().makeBasis(
      new THREE.Vector3(0, 0, -1),
      new THREE.Vector3(d.x, d.y, 0),
      new THREE.Vector3(n.x, n.y, 0)
    )
  )
  model.add(soundbox)
  const board = trapezoid(0.38, 0.13, 0, length)
  add(soundbox, bowlBack(board, 0.19, { rings: 16, around: 14, caps: true }), MAT.maple)
  add(soundbox, slab(board, 0.006, { uv: outlineUv(board) }), MAT.spruce)
  add(soundbox, slab(trapezoid(0.036, 0.022, 0.03, length - 0.03), 0.008), MAT.maple, 0, 0, 0.006)

  add(model, slab(HARP_NECK, 0.06), MAT.maple, 0, 0, -0.03)
  const neckLow = (x) => Math.min(...crossings(HARP_NECK, x, 'x'))
  // The brass action plates on both faces of the neck, along its lower edge.
  const plate = []
  for (let x = -0.5; x <= 0.3001; x += 0.025) plate.push(v2(x, neckLow(x) - 0.002))
  for (let x = 0.3; x >= -0.5001; x -= 0.025) plate.push(v2(x, neckLow(x) + 0.034))
  for (const z of [0.03, -0.032]) add(model, slab(plate, 0.002), MAT.gold, 0, 0, z)

  add(model, cylG(0.03, 0.034, 1.52, 20), MAT.maple, 0.3, 0.13 + 0.76, 0)
  add(model, cylG(0.043, 0.043, 0.032, 20), MAT.gold, 0.3, 0.146, 0)
  add(model, cylG(0.036, 0.036, 0.016, 20), MAT.gold, 0.3, 1.25, 0)
  add(
    model,
    new THREE.LatheGeometry(
      [
        v2(0.001, 0),
        v2(0.042, 0),
        v2(0.047, 0.012),
        v2(0.04, 0.03),
        v2(0.044, 0.058),
        v2(0.058, 0.098),
        v2(0.063, 0.118),
        v2(0.05, 0.134),
        v2(0.022, 0.141),
        v2(0.001, 0.143)
      ],
      18
    ),
    MAT.gold,
    0.3,
    1.7,
    0
  )

  // The base on four feet, seven pedals out of its sides: three for the left foot, four for the right.
  add(model, rboxG(0.6, 0.1, 0.4, 0.02), MAT.maple, 0.09, 0.08, 0)
  add(model, boxG(0.612, 0.012, 0.412), MAT.gold, 0.09, 0.124, 0)
  for (const [fx, fz] of [
    [-0.17, 0.15],
    [-0.17, -0.15],
    [0.35, 0.15],
    [0.35, -0.15]
  ])
    add(model, cylG(0.022, 0.026, 0.03, 12), MAT.gold, fx, 0.015, fz)
  for (const [side, x] of [
    [-1, -0.15],
    [-1, -0.09],
    [-1, -0.03],
    [1, -0.15],
    [1, -0.09],
    [1, -0.03],
    [1, 0.03]
  ]) {
    add(model, boxG(0.014, 0.01, 0.07), MAT.gold, x, 0.055, side * 0.235)
    add(model, smallBox(0.03, 0.01, 0.028, 0.004), MAT.gold, x, 0.05, side * 0.272)
  }

  // 47 strings from the soundboard's rib to the neck: C red, F dark, the lowest twelve wound wire.
  const count = 47
  for (let i = 0; i < count; i++) {
    const x = -0.49 + (i / (count - 1)) * 0.685
    const s = (x - A.x - n.x * 0.014) / d.x
    const y = A.y + d.y * s + n.y * 0.014
    const wire = i >= 35
    const material = wire
      ? MAT.gold
      : i % 7 === 4
        ? MAT.keyboardBody
        : i % 7 === 1
          ? MAT.velvet
          : M.gut
    tube(
      model,
      [x, y, 0],
      [x, neckLow(x), 0],
      wire ? 0.0021 : 0.001 + 0.0009 * (i / count),
      material,
      6
    )
  }

  harpBench(model, -0.98, 0)
  centreFootprint(model)
}

/** A five-string banjo on a guitar stand: resonator, chrome flange and hoop, a light head, the short fifth string's side peg. */
function buildBanjo(root) {
  const banjo = new THREE.Group()
  const cy = 0.165
  // The resonator is a lathe turned to face +z: its profile's height is depth along z.
  add(
    banjo,
    new THREE.LatheGeometry(
      [
        v2(0.001, -0.066),
        v2(0.13, -0.066),
        v2(0.155, -0.061),
        v2(0.165, -0.048),
        v2(0.165, -0.004)
      ],
      32
    ),
    MAT.mahogany,
    0,
    cy,
    0,
    Math.PI / 2
  )
  add(banjo, new THREE.RingGeometry(0.134, 0.168, 32, 1), MAT.chrome, 0, cy, -0.002)
  add(
    banjo,
    new THREE.CylinderGeometry(0.168, 0.168, 0.008, 32, 1, true),
    MAT.chrome,
    0,
    cy,
    -0.006,
    Math.PI / 2
  )
  add(
    banjo,
    new THREE.CylinderGeometry(0.142, 0.142, 0.014, 32, 1, true),
    MAT.chrome,
    0,
    cy,
    0.005,
    Math.PI / 2
  )
  const face = 0.0125
  add(banjo, new THREE.CircleGeometry(0.14, 32), MAT.head, 0, cy, face)
  add(banjo, new THREE.TorusGeometry(0.1415, 0.0035, 6, 40), MAT.chrome, 0, cy, face)
  for (let i = 0; i < 24; i++) {
    const a = ((i + 0.5) / 24) * Math.PI * 2
    add(
      banjo,
      boxG(0.0045, 0.0045, 0.016),
      MAT.chrome,
      Math.cos(a) * 0.15,
      cy + Math.sin(a) * 0.15,
      0.004
    )
  }
  // The armrest sits over the hooks on the bass side toward the tail, where the picking forearm crosses the rim.
  const armFrom = Math.PI * 0.98
  const armArc = Math.PI * 0.38
  add(
    banjo,
    new THREE.TorusGeometry(0.149, 0.005, 6, 14, armArc),
    MAT.chrome,
    0,
    cy,
    0.021,
    0,
    0,
    armFrom
  )
  for (const a of [armFrom + 0.06, armFrom + armArc - 0.06]) {
    add(
      banjo,
      boxG(0.007, 0.007, 0.016),
      MAT.chrome,
      Math.cos(a) * 0.149,
      cy + Math.sin(a) * 0.149,
      0.012
    )
  }

  // Tailpiece from the bottom edge, a three-footed bridge on the head.
  add(
    banjo,
    slab(trapezoid(0.026, 0.042, 0.012, 0.085), 0.004, { bevel: 0.001 }),
    MAT.chrome,
    0,
    0,
    0.018
  )
  const bridgeY = 0.118
  add(banjo, boxG(0.072, 0.004, 0.016), MAT.maple, 0, bridgeY, face + 0.008)

  const { nutY, boardTop } = guitarNeck(banjo, {
    face,
    bridgeY,
    bridgeHeight: 0.017,
    boardHeight: 0.012,
    scale: 0.667,
    frets: 22,
    nutWidth: 0.032,
    endWidth: 0.04,
    heelY: 0.29,
    neckMaterial: MAT.mahogany,
    strings: 0,
    gauge: 0.0005,
    stringSpread: 0.052,
    nutMaterial: MAT.head
  })
  add(banjo, smallBox(0.04, 0.06, 0.058, 0.008), MAT.mahogany, 0, 0.33, -0.031)

  // Four strings to the nut; the fifth, on the bass side, stops at a pip at the fifth fret.
  const strings = []
  for (let i = 0; i < 5; i++) {
    const atBridge = [(i / 4 - 0.5) * 0.052, bridgeY, face + 0.017]
    tube(banjo, [(i / 4 - 0.5) * 0.03, 0.08, 0.0235], atBridge, 0.0005, MAT.chrome, 6)
    if (i > 0) {
      const atNut = [((i - 1) / 3 - 0.5) * 0.024, nutY, boardTop + 0.0015]
      tube(banjo, atBridge, atNut, 0.0005, MAT.chrome, 6)
      strings.push(atNut)
    }
  }
  const fifth = nutY - 0.667 * (1 - 2 ** (-5 / 12))
  tube(
    banjo,
    [-0.026, bridgeY, face + 0.017],
    [-0.0135, fifth, boardTop + 0.0015],
    0.0005,
    MAT.chrome,
    6
  )
  add(
    banjo,
    cylG(0.0018, 0.0018, 0.004, 8),
    MAT.chrome,
    -0.0135,
    fifth,
    boardTop + 0.001,
    Math.PI / 2
  )
  add(
    banjo,
    cylG(0.003, 0.003, 0.016, 8),
    MAT.chrome,
    -0.024,
    fifth + 0.012,
    boardTop - 0.014,
    0,
    0,
    Math.PI / 2
  )
  add(
    banjo,
    smallBox(0.007, 0.012, 0.009, 0.002),
    MAT.head,
    -0.034,
    fifth + 0.012,
    boardTop - 0.014
  )

  // A peghead with a black face; planetary tuners whose buttons point straight back.
  const { head, toHead } = tiltedHead(banjo, nutY, boardTop, 0.2)
  const plate = smoothOutline(
    mirrored([
      [0, 0],
      [0.02, 0],
      [0.03, 0.04],
      [0.043, 0.09],
      [0.041, 0.13],
      [0.028, 0.158],
      [0.012, 0.15],
      [0, 0.163]
    ]),
    52
  )
  add(head, slab(plate, 0.015, { bevel: 0.002 }), MAT.mahogany, 0, 0, -0.015)
  add(head, new THREE.ShapeGeometry(new THREE.Shape(plate)), MAT.plastic, 0, 0, 0.0004)
  const posts = [
    [-0.024, 0.055],
    [0.024, 0.055],
    [-0.03, 0.112],
    [0.03, 0.112]
  ]
  const ends = [1, 2, 0, 3].map((s) => toHead(strings[s]))
  posts.forEach(([x, y], i) => {
    add(head, cylG(0.003, 0.003, 0.012, 10), MAT.chrome, x, y, 0.006, Math.PI / 2)
    add(head, cylG(0.008, 0.008, 0.018, 12), MAT.chrome, x, y, -0.024, Math.PI / 2)
    add(head, smallBox(0.013, 0.017, 0.006, 0.002), MAT.head, x, y, -0.039)
    tube(head, ends[i], [x, y, 0.009], 0.0005, MAT.chrome, 6)
  })

  const model = new THREE.Group()
  root.add(model)
  aFrame(model, banjo, { lean: deg(15), bodyTop: 0.345, padHeight: 0.33 })
}

/** A teardrop mandolin, sunburst with an oval hole, eight strings in pairs, on a small stand. */
function buildMandolin(root) {
  const mando = new THREE.Group()
  const sides = TEX.mandolinTop.userData.side
  const plain = (geometry) => oneTexel(geometry, ...sides)
  // A lightly arched back: the plate turned over to bulge toward -z.
  add(mando, plain(archedPlate(MANDOLIN, 0.007)), M.mandolinTop, 0, 0, 0, 0, Math.PI, 0)
  add(mando, plain(slab(MANDOLIN, 0.002)), M.mandolinTop)
  const inset = MANDOLIN.map((point) => point.clone().multiplyScalar(0.985).add(v2(0, 0.0023)))
  add(mando, plain(slab(inset, 0.036)), M.mandolinTop, 0, 0, 0.002)
  const rimZ = 0.038
  add(mando, slab(MANDOLIN, 0.002, { uv: outlineUv(MANDOLIN, sides) }), M.mandolinTop, 0, 0, rimZ)
  add(mando, archedPlate(MANDOLIN, 0.008), M.mandolinTop, 0, 0, rimZ + 0.002)
  const face = rimZ + 0.002

  const bridgeY = 0.108
  const bridgeBase = face + archHeight(MANDOLIN, 0.008, 0.03, bridgeY)
  add(mando, boxG(0.07, 0.009, 0.004), MAT.plastic, 0, bridgeY, bridgeBase + 0.001)
  add(mando, boxG(0.058, 0.003, 0.011), MAT.plastic, 0, bridgeY, bridgeBase + 0.008)
  add(
    mando,
    slab(trapezoid(0.034, 0.042, 0.004, 0.05), 0.003, { bevel: 0.001 }),
    MAT.chrome,
    0,
    0,
    face + 0.003
  )
  add(mando, boxG(0.034, 0.006, 0.03), MAT.chrome, 0, 0.002, face - 0.012)
  const guard = smoothOutline(
    [
      [0.036, 0.125],
      [0.074, 0.112],
      [0.096, 0.145],
      [0.088, 0.196],
      [0.062, 0.222],
      [0.045, 0.198],
      [0.04, 0.16]
    ],
    30
  )
  add(mando, slab(guard, 0.0015), MAT.plastic, 0, 0, face + 0.009)

  const { nutY, boardTop } = guitarNeck(mando, {
    face,
    bridgeY,
    bridgeHeight: 0.016,
    boardHeight: 0.014,
    scale: 0.352,
    frets: 20,
    nutWidth: 0.029,
    endWidth: 0.037,
    heelY: 0.285,
    neckMaterial: MAT.mahogany,
    strings: 0,
    gauge: 0.0004,
    stringSpread: 0.033
  })
  heel(mando, boardTop - 0.028, -0.004, 0.285, 0.322, 0.03, MAT.mahogany)
  courses(mando, 4, [0.045, face + 0.007], [bridgeY, bridgeBase + 0.0145], {
    fromSpread: 0.03,
    toSpread: 0.033,
    pair: [0.0015, 0.0015],
    gauge: 0.0004
  })
  const atNut = courses(mando, 4, [bridgeY, bridgeBase + 0.0145], [nutY, boardTop + 0.0015], {
    fromSpread: 0.033,
    toSpread: 0.021,
    pair: [0.0015, 0.0012],
    gauge: 0.0004
  })

  // A paddle head, four tuners a side on plates behind it, buttons past the edges.
  const { head, toHead } = tiltedHead(mando, nutY, boardTop, 0.2)
  const plate = smoothOutline(
    mirrored([
      [0, 0],
      [0.016, 0],
      [0.024, 0.03],
      [0.029, 0.09],
      [0.03, 0.13],
      [0.024, 0.15],
      [0.01, 0.152],
      [0, 0.148]
    ]),
    48
  )
  add(head, slab(plate, 0.014, { bevel: 0.0015 }), MAT.mahogany, 0, 0, -0.014)
  add(head, new THREE.ShapeGeometry(new THREE.Shape(plate)), MAT.plastic, 0, 0, 0.0004)
  const posts = []
  for (let i = 0; i < 4; i++)
    posts.push([-0.016, 0.036 + i * 0.03, -1], [0.016, 0.036 + i * 0.03, 1])
  const ends = [3, 4, 2, 5, 1, 6, 0, 7].map((s) => toHead(atNut[s]))
  sideTuners(head, posts, ends, { faceZ: 0, backZ: -0.014, edge: 0.03, gauge: 0.0004 })

  const model = new THREE.Group()
  root.add(model)
  aFrame(model, mando, {
    lean: deg(15),
    frameLean: deg(11),
    bodyTop: 0.31,
    cradle: 0.068,
    rail: 0.05,
    spread: [0.12, 0.08],
    k: 0.8
  })
}

/** A concert ukulele in koa, four white nylon strings, a tie-bar bridge, on a small stand. */
function buildUkulele(root) {
  const uke = new THREE.Group()
  const depth = 0.07
  const sides = TEX.ukuleleTop.userData.side
  add(uke, oneTexel(slab(UKULELE, depth, { bevel: 0.002 }), ...sides), M.ukuleleTop)
  add(uke, slab(UKULELE, 0.001, { uv: outlineUv(UKULELE) }), M.ukuleleTop, 0, 0, depth)
  const face = depth + 0.001
  const bridgeY = 0.105
  add(uke, smallBox(0.07, 0.014, 0.007, 0.002), MAT.plastic, 0, bridgeY - 0.003, face + 0.0035)
  add(uke, boxG(0.05, 0.0025, 0.004), MAT.paper, 0, bridgeY, face + 0.0085)

  const { nutY, boardTop, atNut } = guitarNeck(uke, {
    face,
    bridgeY,
    bridgeHeight: 0.0105,
    boardHeight: 0.006,
    scale: 0.381,
    frets: 18,
    nutWidth: 0.036,
    endWidth: 0.044,
    heelY: 0.272,
    neckMaterial: MAT.mahogany,
    strings: 4,
    gauge: 0.0009,
    stringSpread: 0.042,
    nutMaterial: MAT.paper,
    stringMaterial: MAT.paper
  })
  heel(uke, boardTop - 0.028, 0.004, 0.272, 0.302, 0.036, MAT.mahogany)

  const { head, toHead } = tiltedHead(uke, nutY, boardTop, 0.2)
  const plate = smoothOutline(
    mirrored([
      [0, 0],
      [0.02, 0],
      [0.024, 0.03],
      [0.028, 0.072],
      [0.026, 0.094],
      [0.014, 0.098],
      [0.006, 0.09],
      [0, 0.093]
    ]),
    44
  )
  add(head, slab(plate, 0.013, { bevel: 0.0015 }), MAT.mahogany, 0, 0, -0.013)
  const posts = [
    [-0.017, 0.032, -1],
    [0.017, 0.032, 1],
    [-0.017, 0.066, -1],
    [0.017, 0.066, 1]
  ]
  const ends = [1, 2, 0, 3].map((s) => toHead(atNut[s]))
  keyTuners(head, posts, ends, {
    faceZ: 0,
    backZ: -0.013,
    keyOut: 0.009,
    key: [0.011, 0.014],
    gauge: 0.0009,
    stringMaterial: MAT.paper
  })

  const model = new THREE.Group()
  root.add(model)
  aFrame(model, uke, {
    lean: deg(15),
    bodyTop: 0.28,
    padHeight: 0.24,
    cradle: 0.065,
    rail: 0.045,
    spread: [0.11, 0.075],
    k: 0.75
  })
}

/** A bowl-backed bouzouki in striped staves, a long fretted neck, eight strings in pairs, on a guitar stand. */
function buildBouzouki(root) {
  const bz = new THREE.Group()
  add(bz, bowlBack(BOUZOUKI, 0.14), M.bouzoukiStaves)
  add(
    bz,
    slab(BOUZOUKI, 0.004, { uv: outlineUv(BOUZOUKI, TEX.bouzoukiTop.userData.side) }),
    M.bouzoukiTop
  )
  const face = 0.004
  const bridgeY = 0.082
  add(bz, boxG(0.066, 0.008, 0.005), MAT.plastic, 0, bridgeY, face + 0.0025)
  add(bz, boxG(0.056, 0.003, 0.008), MAT.whitePlastic, 0, bridgeY, face + 0.009)
  add(bz, boxG(0.03, 0.024, 0.004), MAT.chrome, 0, 0.02, face + 0.002)

  const { nutY, boardTop } = guitarNeck(bz, {
    face,
    bridgeY,
    bridgeHeight: 0.012,
    boardHeight: 0.008,
    scale: 0.68,
    frets: 24,
    nutWidth: 0.032,
    endWidth: 0.042,
    heelY: 0.41,
    neckMaterial: MAT.mahogany,
    strings: 0,
    gauge: 0.0004,
    stringSpread: 0.036
  })
  heel(bz, boardTop - 0.028, -0.03, 0.41, 0.445, 0.034, MAT.mahogany)
  courses(bz, 4, [0.03, face + 0.005], [bridgeY, face + 0.013], {
    fromSpread: 0.022,
    toSpread: 0.036,
    pair: [0.0012, 0.0016],
    gauge: 0.0004
  })
  const atNut = courses(bz, 4, [bridgeY, face + 0.013], [nutY, boardTop + 0.0015], {
    fromSpread: 0.036,
    toSpread: 0.023,
    pair: [0.0016, 0.0012],
    gauge: 0.0004
  })

  const { head, toHead } = tiltedHead(bz, nutY, boardTop, 0.12)
  const plate = smoothOutline(
    mirrored([
      [0, 0],
      [0.018, 0],
      [0.024, 0.04],
      [0.028, 0.12],
      [0.03, 0.16],
      [0.022, 0.185],
      [0.01, 0.192],
      [0, 0.183]
    ]),
    52
  )
  add(head, slab(plate, 0.014, { bevel: 0.0015 }), MAT.mahogany, 0, 0, -0.014)
  add(head, new THREE.ShapeGeometry(new THREE.Shape(plate)), MAT.plastic, 0, 0, 0.0004)
  const posts = []
  for (let i = 0; i < 4; i++)
    posts.push([-0.016, 0.042 + i * 0.034, -1], [0.016, 0.042 + i * 0.034, 1])
  const ends = [3, 4, 2, 5, 1, 6, 0, 7].map((s) => toHead(atNut[s]))
  sideTuners(head, posts, ends, { faceZ: 0, backZ: -0.014, edge: 0.03, gauge: 0.0004 })

  const model = new THREE.Group()
  root.add(model)
  aFrame(model, bz, { lean: deg(17), frameLean: deg(12), bodyTop: 0.43 })
}

/** A pear-shaped oud: a staved bowl, a fretless short neck, the pegbox bent back, on a wooden stand. */
function buildOud(root) {
  const oud = new THREE.Group()
  add(oud, bowlBack(OUD, 0.18), MAT.staves)
  add(oud, slab(OUD, 0.004, { uv: outlineUv(OUD, TEX.oudTop.userData.side) }), M.oudTop)
  const face = 0.004
  const bridgeY = 0.075
  add(oud, smallBox(0.13, 0.014, 0.009, 0.003), MAT.mahogany, 0, bridgeY, face + 0.0045)
  const nutY = bridgeY + 0.585
  add(oud, slab(trapezoid(0.058, 0.046, 0.46, nutY), 0.024), MAT.mahogany, 0, 0, face - 0.024)
  add(oud, slab(trapezoid(0.062, 0.046, 0.4, nutY), 0.005), MAT.plastic, 0, 0, face)
  add(oud, boxG(0.047, 0.005, 0.006), MAT.paper, 0, nutY, face + 0.008)

  // Eleven strings: a single bass on the bass side, then five pairs.
  for (let c = 0; c < 6; c++) {
    const f = c / 5 - 0.5
    for (const p of c === 0 ? [0] : [-1, 1]) {
      tube(
        oud,
        [f * 0.088 + p * 0.002, bridgeY, face + 0.011],
        [f * 0.04 + p * 0.0012, nutY, face + 0.0115],
        0.0006,
        MAT.paper,
        6
      )
    }
  }

  // The pegbox bent sharply back from the nut, six pegs a side.
  const box = new THREE.Group()
  box.position.set(0, nutY + 0.003, face + 0.004)
  box.rotation.x = -deg(55)
  oud.add(box)
  add(box, boxG(0.042, 0.2, 0.032), MAT.mahogany, 0, 0.1, -0.012)
  add(box, new THREE.PlaneGeometry(0.026, 0.17), MAT.plastic, 0, 0.1, 0.0041)
  for (let i = 0; i < 6; i++) {
    for (const side of [-1, 1]) {
      const y = 0.03 + i * 0.028 + (side > 0 ? 0.012 : 0)
      add(box, cylG(0.0035, 0.004, 0.06, 8), MAT.plastic, side * 0.02, y, -0.012, 0, 0, Math.PI / 2)
      add(box, smallBox(0.008, 0.022, 0.014, 0.003), MAT.plastic, side * 0.054, y, -0.012)
    }
  }

  const model = new THREE.Group()
  root.add(model)
  aFrame(model, oud, {
    lean: deg(20),
    frameLean: deg(13),
    bodyTop: 0.48,
    cradle: 0.075,
    rail: 0.065,
    spread: [0.17, 0.12],
    frame: MAT.mahogany,
    bar: 0.011
  })
}

/** A sitar lying face up on a rug, the player's floor cushion upstage: gourd, long neck, arched frets, sympathetic strings. */
function buildSitar(root) {
  const model = new THREE.Group()
  root.add(model)
  add(model, boxG(1.6, 0.012, 1.1), M.rug, 0, 0.006, 0)
  add(model, rboxG(0.62, 0.11, 0.5, 0.045), M.cushion, -0.25, 0.012 + 0.055, -0.27)

  // Built along +y, its soundboard (the tabli) facing +z.
  const sitar = new THREE.Group()
  const gourd = { c: new THREE.Vector3(0, 0.2, -0.09), r: 0.2 }
  const tumba = { c: new THREE.Vector3(0, 1.0, -0.13), r: 0.1 }
  const cut = Math.acos(-gourd.c.z / gourd.r)
  add(
    sitar,
    new THREE.SphereGeometry(gourd.r, 24, 16, 0, Math.PI * 2, cut, Math.PI - cut),
    M.sitarWood,
    gourd.c.x,
    gourd.c.y,
    gourd.c.z,
    Math.PI / 2
  )
  const tabliR = Math.sqrt(gourd.r ** 2 - gourd.c.z ** 2)
  add(sitar, new THREE.CircleGeometry(tabliR, 32), M.tabli, 0, gourd.c.y, 0.0005)
  add(
    sitar,
    new THREE.SphereGeometry(tumba.r, 16, 12),
    M.sitarWood,
    tumba.c.x,
    tumba.c.y,
    tumba.c.z
  )

  const neckFace = 0.015
  add(sitar, boxG(0.086, 0.9, 0.06), M.sitarWood, 0, 0.78, neckFace - 0.03)
  for (const side of [-1, 1])
    add(sitar, boxG(0.004, 0.86, 0.001), MAT.paper, side * 0.038, 0.79, neckFace + 0.0005)
  add(sitar, cylG(0.052, 0.046, 0.04, 16), MAT.paper, 0, 0.39, neckFace - 0.03)
  add(sitar, cylG(0.012, 0.03, 0.05, 12), MAT.paper, 0, 1.255, neckFace - 0.03)

  // Arched frets, high enough for the sympathetic strings to run beneath them.
  const nutY = 1.17
  const scale = 0.95
  for (const semitone of [1, 2, 3, 5, 7, 8, 9, 10, 12, 13, 14, 15, 17, 19, 20, 21, 22, 24, 25]) {
    const y = nutY - scale * (1 - 2 ** (-semitone / 12))
    const fret = add(
      sitar,
      new THREE.TorusGeometry(0.036, 0.0016, 4, 10, Math.PI),
      MAT.brass,
      0,
      y,
      neckFace,
      Math.PI / 2
    )
    fret.scale.set(1, 0.45, 1)
  }

  // The main bridge stands tall, so the playing strings clear the arched frets; the sympathetic strings
  // leave a lower bridge and run beneath the frets. Both bridges are bone, as is the anchor at the bottom.
  const over = neckFace + 0.022
  add(sitar, boxG(0.055, 0.012, over - 0.001), MAT.paper, 0, 0.12, (over - 0.001) / 2)
  add(sitar, boxG(0.036, 0.008, 0.018), MAT.paper, 0, 0.155, 0.009)
  add(sitar, boxG(0.03, 0.02, 0.012), MAT.paper, 0, 0.012, -0.012)
  for (let i = 0; i < 7; i++) {
    const f = i / 6 - 0.5
    tube(sitar, [f * 0.02, 0.016, 0.0], [f * 0.03, 0.12, over], 0.0006, MAT.chrome, 6)
    tube(sitar, [f * 0.03, 0.12, over], [f * 0.04, nutY, over], 0.0006, MAT.chrome, 6)
  }
  add(sitar, boxG(0.05, 0.006, over - neckFace), MAT.paper, 0, nutY, (over + neckFace) / 2)
  // Main pegs at the top, four on the bass side and three on the other; sympathetic pegs down the treble side.
  ;[
    [-1, 1.08],
    [-1, 1.12],
    [-1, 1.16],
    [-1, 1.2],
    [1, 1.1],
    [1, 1.14],
    [1, 1.18]
  ].forEach(([side, y]) => {
    add(
      sitar,
      cylG(0.005, 0.006, 0.05, 8),
      M.sitarWood,
      side * 0.065,
      y,
      neckFace - 0.03,
      0,
      0,
      Math.PI / 2
    )
    add(sitar, smallBox(0.012, 0.032, 0.022, 0.004), M.sitarWood, side * 0.095, y, neckFace - 0.03)
  })
  for (let i = 0; i < 11; i++) {
    const y = 0.56 + i * 0.045
    tube(
      sitar,
      [-0.015 + i * 0.003, 0.155, 0.0185],
      [0.032, y, neckFace + 0.0025],
      0.0004,
      MAT.chrome,
      4
    )
    add(
      sitar,
      cylG(0.003, 0.003, 0.03, 6),
      MAT.paper,
      0.058,
      y,
      neckFace - 0.012,
      0,
      0,
      Math.PI / 2
    )
    add(
      sitar,
      cylG(0.006, 0.006, 0.008, 8),
      MAT.paper,
      0.076,
      y,
      neckFace - 0.012,
      0,
      0,
      Math.PI / 2
    )
  }

  // Face up, then tipped about its width until the gourd and the upper gourd both rest on the rug.
  const a = gourd.c.y - tumba.c.y
  const b = gourd.c.z - tumba.c.z
  const tip = Math.PI - Math.asin((gourd.r - tumba.r) / Math.hypot(a, b)) - Math.atan2(b, a)
  sitar.rotation.x = -Math.PI / 2 + tip
  const lowest = gourd.c.y * Math.sin(tip) + gourd.c.z * Math.cos(tip) - gourd.r
  sitar.position.y = 0.012 - lowest
  const holder = new THREE.Group()
  holder.rotation.y = deg(-67)
  holder.position.set(-0.6, 0, 0.36)
  holder.add(sitar)
  model.add(holder)
  centreFootprint(model)
}

function buildViolin(root) {
  const length = 0.8
  const width = 0.25
  const wall = 0.012
  const height = 0.1
  // The case, open toward the audience: shell, padded lining, the violin, the bow clipped in the lid.
  add(root, rboxG(length, 0.035, width, 0.012), MAT.tolex, 0, 0.0175, 0)
  const outer = roundedRect(length, width, 0.03)
  const hole = roundedRect(length - wall * 2, width - wall * 2, 0.02)
  const shell = new THREE.Shape(outer)
  shell.holes.push(new THREE.Path(hole))
  add(
    root,
    new THREE.ExtrudeGeometry(shell, { depth: height - 0.03, bevelEnabled: false }),
    MAT.tolex,
    0,
    0.03,
    0,
    -Math.PI / 2
  )
  const lining = new THREE.Shape(hole)
  lining.holes.push(
    new THREE.Path(roundedRect(length - wall * 2 - 0.01, width - wall * 2 - 0.01, 0.016))
  )
  add(
    root,
    new THREE.ExtrudeGeometry(lining, { depth: height - 0.036, bevelEnabled: false }),
    MAT.velvet,
    0,
    0.032,
    0,
    -Math.PI / 2
  )
  add(
    root,
    new THREE.PlaneGeometry(length - wall * 2 - 0.008, width - wall * 2 - 0.008),
    MAT.velvet,
    0,
    0.0352,
    0,
    -Math.PI / 2
  )
  // A lidded pocket past the scroll, and the neck's padded rest.
  add(root, rboxG(0.075, 0.04, width - wall * 2 - 0.012, 0.008), MAT.velvet, 0.345, 0.055, 0)
  add(root, cylG(0.006, 0.006, 0.012, 10), MAT.chrome, 0.345, 0.078, 0.04)
  add(root, rboxG(0.05, 0.04, 0.05, 0.01), MAT.velvet, 0.12, 0.055, 0)
  for (const xl of [-0.22, 0.22])
    add(root, boxG(0.05, 0.03, 0.01), MAT.chrome, xl, 0.085, width / 2 + 0.002)

  const violin = new THREE.Group()
  violin.position.set(-0.3, 0.036, 0)
  violin.rotation.set(-Math.PI / 2, 0, -Math.PI / 2)
  root.add(violin)
  violinBody(violin)

  // The lid, hinged along the back edge and opened a little past upright.
  const lid = new THREE.Group()
  lid.position.set(0, height, -width / 2)
  lid.rotation.x = -THREE.MathUtils.degToRad(102)
  root.add(lid)
  add(lid, rboxG(length, 0.028, width, 0.012), MAT.tolex, 0, 0.014, width / 2)
  add(
    lid,
    new THREE.PlaneGeometry(length - 0.024, width - 0.024),
    MAT.velvet,
    0,
    -0.0005,
    width / 2,
    Math.PI / 2
  )
  const bow = new THREE.Group()
  bow.position.set(0, -0.006, width / 2)
  bow.rotation.x = Math.PI / 2
  lid.add(bow)
  const stick = new THREE.QuadraticBezierCurve3(
    new THREE.Vector3(-0.37, 0, 0),
    new THREE.Vector3(0, 0.036, 0),
    new THREE.Vector3(0.365, 0.004, 0)
  )
  add(bow, new THREE.TubeGeometry(stick, 32, 0.0038, 8), MAT.mahogany)
  add(bow, boxG(0.66, 0.0012, 0.009), MAT.paper, 0.025, 0.026, 0)
  add(bow, rboxG(0.045, 0.024, 0.014, 0.003), MAT.plastic, -0.325, 0.016, 0)
  add(bow, cylG(0.0045, 0.0045, 0.022, 10), MAT.chrome, -0.37, 0.001, 0, 0, 0, Math.PI / 2)
  add(bow, boxG(0.016, 0.024, 0.008), MAT.paper, 0.355, 0.014, 0)
  for (const xc of [-0.2, 0.15])
    add(bow, cylG(0.008, 0.008, 0.012, 12), MAT.velvet, xc, 0.01, -0.007, Math.PI / 2)
}

/** A violin built along +y from its end button, its top toward +z, its back at z = 0. */
function violinBody(violin) {
  const outline = violinOutline()
  const ribs = 0.03
  // The back and the ribs take the darker varnish at the rim of the texture.
  const rim = outlineUv(outline, [0.5, 0.004])
  add(violin, slab(outline, 0.004, { uv: rim }), MAT.varnish)
  const inset = outline.map((point) =>
    point.clone().multiplyScalar(0.985).add(new THREE.Vector2(0, 0.0027))
  )
  add(violin, slab(inset, ribs, { uv: rim }), MAT.varnish, 0, 0, 0.004)
  add(violin, slab(outline, 0.003, { uv: outlineUv(outline) }), MAT.varnish, 0, 0, 0.004 + ribs)
  const topZ = 0.007 + ribs
  add(violin, archedPlate(outline, 0.015), MAT.varnish, 0, 0, topZ + 0.0002)
  const arch = topZ + 0.015

  // Neck, pegbox and scroll, varnished like the ribs.
  const plain = (geometry) => oneTexel(geometry, 0.5, 0.004)
  add(violin, plain(boxG(0.026, 0.135, 0.02)), MAT.varnish, 0, 0.42, topZ + 0.012)
  add(violin, plain(boxG(0.024, 0.075, 0.022)), MAT.varnish, 0, 0.52, topZ + 0.012)
  add(
    violin,
    plain(cylG(0.017, 0.017, 0.036, 20)),
    MAT.varnish,
    0,
    0.568,
    topZ + 0.018,
    0,
    0,
    Math.PI / 2
  )
  add(
    violin,
    plain(cylG(0.009, 0.009, 0.042, 16)),
    MAT.varnish,
    0,
    0.574,
    topZ + 0.022,
    0,
    0,
    Math.PI / 2
  )
  add(violin, boxG(0.016, 0.055, 0.002), MAT.plastic, 0, 0.52, topZ + 0.0235)
  for (const [y, side] of [
    [0.497, 1],
    [0.51, -1],
    [0.528, 1],
    [0.541, -1]
  ]) {
    add(
      violin,
      cylG(0.0035, 0.004, 0.034, 10),
      MAT.plastic,
      side * 0.028,
      y,
      topZ + 0.012,
      0,
      0,
      Math.PI / 2
    )
    add(violin, rboxG(0.006, 0.02, 0.016, 0.002), MAT.plastic, side * 0.048, y, topZ + 0.012)
  }

  // The fingerboard, raised clear of the top on its way to the bridge.
  const board = new THREE.Group()
  board.position.set(0, 0.485, topZ + 0.022)
  board.rotation.x = -0.035
  violin.add(board)
  const fingerboard = [
    [-0.021, -0.27],
    [0.021, -0.27],
    [0.012, 0],
    [-0.012, 0]
  ].map(([x, y]) => new THREE.Vector2(x, y))
  add(board, slab(fingerboard, 0.006), MAT.plastic)
  add(violin, boxG(0.024, 0.004, 0.004), MAT.paper, 0, 0.485, topZ + 0.03)

  const bridgeY = 0.16
  const bridge = new THREE.Shape()
  bridge.moveTo(-0.0205, 0)
  bridge.lineTo(-0.014, 0)
  bridge.lineTo(-0.012, 0.012)
  bridge.lineTo(0.012, 0.012)
  bridge.lineTo(0.014, 0)
  bridge.lineTo(0.0205, 0)
  bridge.quadraticCurveTo(0.017, 0.022, 0.019, 0.033)
  bridge.quadraticCurveTo(0, 0.038, -0.019, 0.033)
  bridge.quadraticCurveTo(-0.017, 0.022, -0.0205, 0)
  add(
    violin,
    new THREE.ExtrudeGeometry(bridge, { depth: 0.004, bevelEnabled: false }),
    MAT.maple,
    0,
    bridgeY + 0.002,
    arch - 0.002,
    Math.PI / 2
  )

  const tail = new THREE.Group()
  tail.position.set(0, 0, arch - 0.012)
  tail.rotation.x = 0.1
  violin.add(tail)
  const tailpiece = smoothOutline(
    mirrored([
      [0, 0.012],
      [0.01, 0.014],
      [0.019, 0.08],
      [0.02, 0.112],
      [0, 0.118]
    ]),
    40
  )
  add(tail, slab(tailpiece, 0.005, { bevel: 0.0015 }), MAT.plastic)
  add(violin, cylG(0.004, 0.005, 0.012, 10), MAT.plastic, 0, -0.004, topZ - 0.012)
  const chin = add(
    violin,
    new THREE.CylinderGeometry(0.032, 0.028, 0.012, 24),
    MAT.plastic,
    -0.05,
    0.045,
    arch - 0.004,
    Math.PI / 2
  )
  chin.scale.set(1, 1, 0.75)

  for (let i = 0; i < 4; i++) {
    const f = i / 3 - 0.5
    const atBridge = [f * 0.034, bridgeY, arch + 0.034]
    tube(violin, [f * 0.022, 0.112, arch + 0.002], atBridge, 0.0005, MAT.chrome, 10)
    tube(violin, atBridge, [f * 0.017, 0.485, topZ + 0.032], 0.0005, MAT.chrome, 10)
  }
}

/** None of this family's models takes the element's colour. */
export const COLOURED = []

export const BUILDERS = {
  violin: buildViolin,
  viola: buildViola,
  cello: buildCello,
  harp: buildHarp,
  banjo: buildBanjo,
  mandolin: buildMandolin,
  ukulele: buildUkulele,
  bouzouki: buildBouzouki,
  oud: buildOud,
  sitar: buildSitar
}
