// Amps and effects: the guitar and bass amps, heads on their cabinets, then combos, cabinets, a
// stack and a pedalboard. The amps face the audience (+z); the pedalboard faces its player, who
// stands upstage of it.
import * as THREE from 'three'
import {
  add,
  boxG,
  casters,
  centreFootprint,
  cylG,
  facingUpstage,
  oneTexel,
  profileX,
  rboxG,
  roundedRect,
  smallBox,
  tube
} from '../../geometry.js'
import { lazyRecord } from '../../lazyRecord.js'
import { MAT, std } from '../../materials.js'
import { canvasTexture, circle } from '../../textures.js'

/** Metres of grille cloth per texture tile: cloth planes count tiles in their UVs, so the weave keeps one size. */
const CLOTH_TILE = 0.05

// Pedal and cable colours, one texel each: every pedal shares one material and picks its colour with oneTexel.
const PALETTE = [
  '#e8742c',
  '#3d9e4f',
  '#2f6fd1',
  '#e3c12f',
  '#7a4bc2',
  '#c92f2f',
  '#dcdde0',
  '#1f2023',
  '#8e939b'
]
const SWATCH = 8
const swatch = (geometry, i) => oneTexel(geometry, (i + 0.5) / PALETTE.length, 0.5)

/** A perforated metal grille over its speakers, painted for one baffle: cones and horns in metres from its centre. */
function speakerGrille(width, height, { metal, cones, horns = [], px = 512 }) {
  return canvasTexture(px, Math.round((px * height) / width), (ctx, w, h) => {
    const s = w / width
    const at = (x, y) => [w / 2 + x * s, h / 2 - y * s]
    ctx.fillStyle = '#0c0d0f'
    ctx.fillRect(0, 0, w, h)
    for (const { x, y, r } of cones) {
      const [cx, cy] = at(x, y)
      ctx.fillStyle = '#5d6067'
      circle(ctx, cx, cy, r * s)
      ctx.fillStyle = '#25272b'
      circle(ctx, cx, cy, r * 0.92 * s)
      const cone = ctx.createRadialGradient(cx, cy, r * 0.2 * s, cx, cy, r * 0.85 * s)
      cone.addColorStop(0, '#1b1c20')
      cone.addColorStop(1, '#3d4046')
      ctx.fillStyle = cone
      circle(ctx, cx, cy, r * 0.85 * s)
      const cap = ctx.createRadialGradient(
        cx - r * 0.07 * s,
        cy - r * 0.07 * s,
        0,
        cx,
        cy,
        r * 0.25 * s
      )
      cap.addColorStop(0, '#80838a')
      cap.addColorStop(1, '#2e3035')
      ctx.fillStyle = cap
      circle(ctx, cx, cy, r * 0.25 * s)
    }
    for (const horn of horns) {
      const [cx, cy] = at(horn.x, horn.y)
      ctx.fillStyle = '#5d6067'
      ctx.fillRect(cx - (horn.w / 2) * s, cy - (horn.h / 2) * s, horn.w * s, horn.h * s)
      ctx.fillStyle = '#141518'
      ctx.fillRect(
        cx - (horn.w / 2 - 0.007) * s,
        cy - (horn.h / 2 - 0.007) * s,
        (horn.w - 0.014) * s,
        (horn.h - 0.014) * s
      )
    }
    // The sheet: solid metal with staggered round holes punched out, laid over the speakers.
    const sheet = document.createElement('canvas')
    sheet.width = w
    sheet.height = h
    const m = sheet.getContext('2d')
    m.fillStyle = metal
    m.fillRect(0, 0, w, h)
    m.globalCompositeOperation = 'destination-out'
    const pitch = 0.008 * s
    for (let row = 0, y = pitch / 2; y < h; y += pitch * 0.866, row++) {
      for (let x = row % 2 ? pitch : pitch / 2; x < w; x += pitch) circle(m, x, y, pitch * 0.34)
    }
    ctx.drawImage(sheet, 0, 0)
  })
}

const BASS_COMBO_GRILLE = { w: 0.5, h: 0.44 }
const BASS_CAB_GRILLE = { w: 0.56, h: 0.56 }
const KEYBOARD_GRILLE = { w: 0.5, h: 0.52 }

const TEX = lazyRecord({
  // A fine light weave with a dark thread running across: a silver and black cloth.
  silverCloth: () =>
    canvasTexture(
      64,
      64,
      (ctx, w, h) => {
        ctx.fillStyle = '#b0b4ba'
        ctx.fillRect(0, 0, w, h)
        ctx.fillStyle = 'rgba(40, 42, 48, 0.16)'
        for (let i = 0; i < w; i += 2) {
          ctx.fillRect(i, 0, 1, h)
          ctx.fillRect(0, i, w, 1)
        }
        ctx.fillStyle = 'rgba(20, 22, 26, 0.3)'
        for (let y = 0; y < h; y += 8) ctx.fillRect(0, y, w, 1)
      },
      { repeat: [1, 1] }
    ),

  // Brown ribs with a lighter thread: a vintage grille cloth.
  brownCloth: () =>
    canvasTexture(
      64,
      64,
      (ctx, w, h) => {
        ctx.fillStyle = '#4c271c'
        ctx.fillRect(0, 0, w, h)
        ctx.fillStyle = 'rgba(176, 122, 80, 0.42)'
        for (let y = 0; y < h; y += 4) ctx.fillRect(0, y, w, 2)
        ctx.fillStyle = 'rgba(18, 6, 2, 0.3)'
        for (let x = 0; x < w; x += 8) ctx.fillRect(x, 0, 1, h)
      },
      { repeat: [1, 1] }
    ),

  // Grey basket weave: three strands a cell, the cells alternating across and along.
  basketWeave: () =>
    canvasTexture(
      64,
      64,
      (ctx, w, h) => {
        ctx.fillStyle = '#1b1c1f'
        ctx.fillRect(0, 0, w, h)
        const cell = 16
        for (let row = 0; row < 4; row++) {
          for (let col = 0; col < 4; col++) {
            const across = (row + col) % 2 === 0
            for (let strand = 0; strand < 3; strand++) {
              ctx.fillStyle = strand === 1 ? '#9c9fa5' : '#7d8087'
              const offset = 1.5 + strand * 4.5
              if (across) ctx.fillRect(col * cell + 1, row * cell + offset, cell - 2, 3.5)
              else ctx.fillRect(col * cell + offset, row * cell + 1, 3.5, cell - 2)
            }
          }
        }
      },
      { repeat: [1, 1] }
    ),

  // Fine dark brown weave for the acoustic amp.
  acousticCloth: () =>
    canvasTexture(
      64,
      64,
      (ctx, w, h) => {
        ctx.fillStyle = '#3a291e'
        ctx.fillRect(0, 0, w, h)
        ctx.fillStyle = 'rgba(160, 120, 84, 0.32)'
        for (let i = 0; i < w; i += 4) {
          ctx.fillRect(i, 0, 1, h)
          ctx.fillRect(0, i, w, 1)
        }
      },
      { repeat: [1, 1] }
    ),

  // Birch plywood, its grain running across.
  birch: () =>
    canvasTexture(256, 256, (ctx, w, h) => {
      ctx.fillStyle = '#c9985d'
      ctx.fillRect(0, 0, w, h)
      for (let i = 0; i < 46; i++) {
        const y = (((i * 53) % 46) / 46) * h
        ctx.strokeStyle = i % 3 ? 'rgba(120, 72, 32, 0.18)' : 'rgba(90, 50, 20, 0.3)'
        ctx.lineWidth = i % 4 ? 1 : 2
        ctx.beginPath()
        for (let x = 0; x <= w; x += 16) ctx.lineTo(x, y + Math.sin(x * 0.03 + i) * 2.5)
        ctx.stroke()
      }
    }),

  palette: () =>
    canvasTexture(PALETTE.length * SWATCH, SWATCH, (ctx, _w, h) => {
      PALETTE.forEach((colour, i) => {
        ctx.fillStyle = colour
        ctx.fillRect(i * SWATCH, 0, SWATCH, h)
      })
    }),

  bassComboGrille: () =>
    speakerGrille(BASS_COMBO_GRILLE.w, BASS_COMBO_GRILLE.h, {
      metal: '#17181b',
      cones: [{ x: 0, y: 0.01, r: 0.18 }]
    }),
  bassCabGrille: () =>
    speakerGrille(BASS_CAB_GRILLE.w, BASS_CAB_GRILLE.h, {
      metal: '#17181b',
      cones: [-1, 1].flatMap((sx) =>
        [-1, 1].map((sy) => ({ x: sx * 0.137, y: sy * 0.137, r: 0.117 }))
      ),
      horns: [{ x: 0, y: 0, w: 0.05, h: 0.032 }]
    }),
  keyboardGrille: () =>
    speakerGrille(KEYBOARD_GRILLE.w, KEYBOARD_GRILLE.h, {
      metal: '#b3b7bd',
      cones: [{ x: 0, y: -0.07, r: 0.175 }],
      horns: [{ x: 0, y: 0.19, w: 0.16, h: 0.065 }]
    })
})

const M = lazyRecord({
  silverCloth: () => std('#ffffff', 0.9, 0, { map: TEX.silverCloth }),
  brownCloth: () => std('#ffffff', 0.92, 0, { map: TEX.brownCloth }),
  basketWeave: () => std('#ffffff', 0.9, 0, { map: TEX.basketWeave }),
  acousticCloth: () => std('#ffffff', 0.92, 0, { map: TEX.acousticCloth }),
  cream: () => std('#e2d5b5', 0.72),
  birch: () => std('#ffffff', 0.5, 0, { map: TEX.birch }),
  palette: () => std('#ffffff', 0.4, 0.05, { map: TEX.palette }),
  bassComboGrille: () => std('#ffffff', 0.5, 0.25, { map: TEX.bassComboGrille }),
  bassCabGrille: () => std('#ffffff', 0.5, 0.25, { map: TEX.bassCabGrille }),
  keyboardGrille: () => std('#ffffff', 0.45, 0.3, { map: TEX.keyboardGrille })
})

/** A plane whose UVs count cloth tiles, so a repeating weave keeps the same size on any grille. */
function clothPlane(w, h) {
  const geometry = new THREE.PlaneGeometry(w, h)
  const uv = geometry.attributes.uv
  for (let i = 0; i < uv.count; i++)
    uv.setXY(i, (uv.getX(i) * w) / CLOTH_TILE, (uv.getY(i) * h) / CLOTH_TILE)
  return geometry
}

/** A group on the slanted face between side profile points [z, y]: local z out of the face, local y up the slope. */
function slantFace(parent, [z0, y0], [z1, y1]) {
  const face = new THREE.Group()
  face.position.set(0, (y0 + y1) / 2, (z0 + z1) / 2)
  face.quaternion.setFromUnitVectors(
    new THREE.Vector3(0, 0, 1),
    new THREE.Vector3(0, z0 - z1, y1 - y0).normalize()
  )
  parent.add(face)
  return { face, length: Math.hypot(z1 - z0, y1 - y0) }
}

/** The corners of a w x h rectangle centred at (0, y) on the plane z, closed, for piping(). */
const rectangle = (w, h, y, z) => [
  [-w / 2, y - h / 2, z],
  [w / 2, y - h / 2, z],
  [w / 2, y + h / 2, z],
  [-w / 2, y + h / 2, z],
  [-w / 2, y - h / 2, z]
]

/** A piping cord along a polyline, one thin tube a segment. */
function piping(parent, points, material, radius = 0.0028) {
  for (let i = 0; i < points.length - 1; i++)
    tube(parent, points[i], points[i + 1], radius, material, 6)
}

/** A knob on a front panel, its axis along +z from the panel at z. */
function frontKnob(parent, x, y, z, material, r = 0.011) {
  add(parent, cylG(r, r * 1.12, 0.016, 14), material, x, y, z + 0.008, Math.PI / 2)
}

/** A knob standing on a top panel at height y. */
function topKnob(parent, x, y, z, material, r = 0.01) {
  add(parent, cylG(r, r * 1.12, 0.016, 14), material, x, y + 0.008, z)
}

/** A pointer knob on a top panel: a round base and its pointer, turned by `angle`. */
function pointerKnob(parent, x, y, z, angle) {
  add(parent, cylG(0.011, 0.0125, 0.01, 12), MAT.plastic, x, y + 0.005, z)
  add(parent, smallBox(0.009, 0.012, 0.03, 0.003), MAT.plastic, x, y + 0.014, z, 0, angle)
}

/** A strap handle on a top at height y, running across x: the strap between two end caps. */
function strapHandle(parent, x, y, z, length, strap, caps) {
  for (const side of [-1, 1])
    add(parent, smallBox(0.03, 0.014, 0.04, 0.005), caps, x + side * (length / 2), y + 0.007, z)
  add(parent, smallBox(length - 0.02, 0.012, 0.03, 0.005), strap, x, y + 0.018, z)
}

/** A recessed handle on a side panel at x (side -1 or 1): its dish and the bar across it. */
function sideHandle(parent, x, y, z, side, material) {
  add(parent, smallBox(0.01, 0.07, 0.18, 0.004), material, x + side * 0.003, y, z)
  add(parent, smallBox(0.016, 0.018, 0.14, 0.006), material, x + side * 0.008, y + 0.012, z)
}

/** A corner cap on the cabinet corner (x, y, z), `out` its outward signs, standing 3 mm proud. */
function cornerCap(parent, [x, y, z], [sx, sy, sz], material, size = 0.05) {
  const inset = size / 2 - 0.003
  add(
    parent,
    smallBox(size, size, size, 0.008),
    material,
    x - sx * inset,
    y - sy * inset,
    z - sz * inset
  )
}

/** Caps on the eight corners of a w x h x d box standing at height y. */
function boxCorners(parent, w, h, d, y, material) {
  for (const sx of [-1, 1]) {
    for (const sy of [-1, 1]) {
      for (const sz of [-1, 1])
        cornerCap(
          parent,
          [(sx * w) / 2, y + h / 2 + (sy * h) / 2, (sz * d) / 2],
          [sx, sy, sz],
          material
        )
    }
  }
}

/** Four round feet under a cabinet, `y` tall. */
function feet(parent, halfX, halfZ, material, y) {
  for (const sx of [-1, 1])
    for (const sz of [-1, 1])
      add(parent, cylG(0.018, 0.02, y, 12), material, sx * halfX, y / 2, sz * halfZ)
}

/** A 2 x 12 combo in black tolex: a black front panel with chrome knobs, a silver grille in chrome piping. */
function buildGuitarCombo(root) {
  const w = 0.7
  const h = 0.52
  const d = 0.27
  const y0 = 0.014
  const front = d / 2
  feet(root, w / 2 - 0.06, d / 2 - 0.05, MAT.rubber, y0)
  add(root, rboxG(w, h, d, 0.02), MAT.tolex, 0, y0 + h / 2, 0)

  const panelY = y0 + h - 0.072
  add(root, new THREE.PlaneGeometry(w - 0.06, 0.084), MAT.plastic, 0, panelY, front + 0.001)
  for (let i = 0; i < 10; i++)
    frontKnob(root, -0.205 + i * 0.045, panelY, front, MAT.chrome, 0.0105)
  for (const x of [-0.295, -0.26])
    add(root, cylG(0.0075, 0.0075, 0.008, 12), MAT.chrome, x, panelY, front + 0.004, Math.PI / 2)
  add(root, new THREE.SphereGeometry(0.0095, 12, 8), MAT.ledRed, 0.288, panelY, front + 0.004)

  const grilleH = h - 0.16
  const grilleY = y0 + 0.03 + grilleH / 2
  add(root, clothPlane(w - 0.06, grilleH), M.silverCloth, 0, grilleY, front + 0.001)
  piping(root, rectangle(w - 0.06, grilleH, grilleY, front + 0.002), MAT.chrome)
  strapHandle(root, 0, y0 + h, 0, 0.2, MAT.plastic, MAT.chrome)
}

/** A small vintage 1 x 12 in cream tolex: a brown grille in gold piping, a chrome panel set in the top, a leather handle. */
function buildGuitarComboSmall(root) {
  const w = 0.52
  const h = 0.44
  const d = 0.24
  const y0 = 0.012
  const front = d / 2
  feet(root, w / 2 - 0.05, d / 2 - 0.045, MAT.plastic, y0)
  add(root, rboxG(w, h, d, 0.03), M.cream, 0, y0 + h / 2, 0)

  const grilleW = w - 0.07
  const grilleH = h - 0.07
  add(root, clothPlane(grilleW, grilleH), M.brownCloth, 0, y0 + h / 2, front + 0.001)
  piping(root, rectangle(grilleW, grilleH, y0 + h / 2, front + 0.002), MAT.gold, 0.003)

  // Controls on top at the back, the knobs pointing up, as on old combos.
  const top = y0 + h
  const panelZ = -d / 2 + 0.055
  add(
    root,
    new THREE.PlaneGeometry(w - 0.1, 0.05),
    MAT.chrome,
    0,
    top + 0.001,
    panelZ,
    -Math.PI / 2
  )
  const angles = [0.7, -0.5, 0.2, 1.1, -0.9, 0.4]
  angles.forEach((angle, i) => {
    pointerKnob(root, -0.13 + i * 0.045, top, panelZ, angle)
  })
  for (const x of [-0.2, -0.175])
    add(root, cylG(0.0065, 0.0065, 0.006, 12), MAT.plastic, x, top + 0.003, panelZ)
  add(root, new THREE.SphereGeometry(0.009, 12, 8), MAT.ledRed, 0.19, top + 0.004, panelZ)
  strapHandle(root, 0, top, 0.025, 0.17, MAT.mahogany, MAT.chrome)
}

/** A cloth grille bent at a fold: a vertical lower part and a leaning upper part, the weave running on across. */
function foldedGrille(width, [z0, y0], [z1, y1], [z2, y2]) {
  const rows = [
    [z0, y0, 0],
    [z1, y1, y1 - y0],
    [z2, y2, y1 - y0 + Math.hypot(z2 - z1, y2 - y1)]
  ]
  const positions = []
  const uvs = []
  const corner = ([z, y, v], x) => {
    positions.push(x, y, z)
    uvs.push((x + width / 2) / CLOTH_TILE, v / CLOTH_TILE)
  }
  for (let i = 0; i < 2; i++) {
    const [a, b] = [rows[i], rows[i + 1]]
    for (const [row, x] of [
      [a, -width / 2],
      [a, width / 2],
      [b, width / 2],
      [a, -width / 2],
      [b, width / 2],
      [b, -width / 2]
    ])
      corner(row, x)
  }
  const geometry = new THREE.BufferGeometry()
  geometry.setAttribute('position', new THREE.Float32BufferAttribute(positions, 3))
  geometry.setAttribute('uv', new THREE.Float32BufferAttribute(uvs, 2))
  geometry.computeVertexNormals()
  return geometry
}

/** A head on two 4 x 12 cabinets, the top one slanted: grey basket weave in white piping, silver corners, about 1.8 m. */
function buildGuitarStack(root) {
  const w = 0.75
  const cabH = 0.75
  const d = 0.36
  const front = d / 2
  const y0 = 0.05
  const gw = w - 0.07
  casters(root, w / 2 - 0.06, d / 2 - 0.05)

  // Bottom cabinet, straight.
  add(root, rboxG(w, cabH, d, 0.018), MAT.tolex, 0, y0 + cabH / 2, 0)
  add(root, clothPlane(gw, cabH - 0.07), M.basketWeave, 0, y0 + cabH / 2, front + 0.001)
  piping(root, rectangle(gw, cabH - 0.07, y0 + cabH / 2, front + 0.002), MAT.whitePlastic)
  boxCorners(root, w, cabH, d, y0, MAT.silver)
  for (const side of [-1, 1])
    sideHandle(root, (side * w) / 2, y0 + cabH * 0.62, 0, side, MAT.plastic)

  // Top cabinet: its front leans back above the fold.
  const y1 = y0 + cabH
  const fold = 0.27
  const lean = 0.07
  const b = 0.012
  const profile = [
    [-front + b, b],
    [front - b, b],
    [front - b, fold],
    [front - lean - b, cabH - b],
    [-front + b, cabH - b]
  ]
  add(root, profileX(profile, w, { bevel: b, bevelSegments: 2 }), MAT.tolex, 0, y1, 0)
  const leanAt = (y) => (y <= fold ? 0 : (lean * (y - fold)) / (cabH - fold))
  const gTop = cabH - 0.035
  const lower = [front + 0.0015, y1 + 0.035]
  const bend = [front + 0.0015, y1 + fold]
  const upper = [front - leanAt(gTop) + 0.0015, y1 + gTop]
  add(root, foldedGrille(gw, lower, bend, upper), M.basketWeave)
  const pipe = (x, [z, y]) => [x, y, z + 0.001]
  piping(
    root,
    [
      pipe(-gw / 2, lower),
      pipe(gw / 2, lower),
      pipe(gw / 2, bend),
      pipe(gw / 2, upper),
      pipe(-gw / 2, upper),
      pipe(-gw / 2, bend),
      pipe(-gw / 2, lower)
    ],
    MAT.whitePlastic
  )
  for (const sx of [-1, 1]) {
    for (const sz of [-1, 1])
      cornerCap(root, [(sx * w) / 2, y1, (sz * d) / 2], [sx, -1, sz], MAT.silver)
    cornerCap(root, [(sx * w) / 2, y1 + cabH, -front], [sx, 1, -1], MAT.silver)
    cornerCap(root, [(sx * w) / 2, y1 + cabH, front - lean], [sx, 1, 1], MAT.silver)
    sideHandle(root, (sx * w) / 2, y1 + cabH * 0.62, -0.02, sx, MAT.plastic)
  }

  // Head: a weave strip above a brushed panel with black knobs.
  const y2 = y1 + cabH
  const head = { w: 0.74, h: 0.26, d: 0.25 }
  const headZ = -front + head.d / 2 + 0.01
  const headFront = headZ + head.d / 2
  add(root, rboxG(head.w, head.h, head.d, 0.014), MAT.tolex, 0, y2 + head.h / 2, headZ)
  const stripY = y2 + head.h - 0.07
  add(root, clothPlane(head.w - 0.07, 0.085), M.basketWeave, 0, stripY, headFront + 0.001)
  piping(root, rectangle(head.w - 0.07, 0.085, stripY, headFront + 0.002), MAT.whitePlastic)
  const panelY = y2 + 0.068
  add(root, new THREE.PlaneGeometry(head.w - 0.06, 0.076), MAT.silver, 0, panelY, headFront + 0.001)
  for (let i = 0; i < 8; i++)
    frontKnob(root, -0.215 + i * 0.058, panelY, headFront, MAT.plastic, 0.012)
  for (const x of [-0.3, -0.27])
    add(root, smallBox(0.008, 0.02, 0.012, 0.003), MAT.plastic, x, panelY, headFront + 0.006)
  add(root, new THREE.SphereGeometry(0.009, 12, 8), MAT.ledRed, 0.3, panelY, headFront + 0.004)
  strapHandle(root, 0, y2 + head.h, headZ, 0.24, MAT.plastic, MAT.silver)
}

/** A 1 x 15 bass combo: a black metal grille over its speaker, a port below, the controls on a slanted band on top. */
function buildBassCombo(root) {
  const w = 0.56
  const h = 0.64
  const d = 0.44
  const y0 = 0.015
  const front = d / 2
  const b = 0.01
  const shoulder = 0.53
  const setBack = 0.11
  feet(root, w / 2 - 0.06, d / 2 - 0.06, MAT.rubber, y0)
  const profile = [
    [-front + b, b],
    [front - b, b],
    [front - b, shoulder],
    [front - setBack, h - b],
    [-front + b, h - b]
  ]
  add(root, profileX(profile, w, { bevel: b, bevelSegments: 2 }), MAT.tolex, 0, y0, 0)

  const grilleY = y0 + 0.07 + BASS_COMBO_GRILLE.h / 2
  add(
    root,
    new THREE.PlaneGeometry(BASS_COMBO_GRILLE.w, BASS_COMBO_GRILLE.h),
    M.bassComboGrille,
    0,
    grilleY,
    front + 0.001
  )
  add(
    root,
    new THREE.ShapeGeometry(new THREE.Shape(roundedRect(0.38, 0.028, 0.012))),
    MAT.rubber,
    0,
    y0 + 0.04,
    front + 0.001
  )

  // The control band: a silver panel facing up and out, knobs along it.
  // The face is taken from the profile's own slant; the bevel stands b proud of it.
  const { face, length } = slantFace(
    root,
    [front - b, y0 + shoulder],
    [front - setBack, y0 + h - b]
  )
  const out = b + 0.0015
  add(face, new THREE.PlaneGeometry(w - 0.06, length - 0.02), MAT.silver, 0, 0, out)
  for (let i = 0; i < 8; i++) frontKnob(face, -0.19 + i * 0.048, -0.006, out, MAT.plastic, 0.0105)
  add(face, cylG(0.0075, 0.0075, 0.008, 12), MAT.plastic, -0.235, -0.006, out + 0.004, Math.PI / 2)
  add(face, new THREE.SphereGeometry(0.0075, 12, 8), MAT.ledBlue, 0.235, -0.006, out + 0.002)

  for (const sx of [-1, 1]) {
    for (const sz of [-1, 1])
      cornerCap(root, [(sx * w) / 2, y0, (sz * d) / 2], [sx, -1, sz], MAT.plastic)
    cornerCap(root, [(sx * w) / 2, y0 + h, -front], [sx, 1, -1], MAT.plastic)
    sideHandle(root, (sx * w) / 2, y0 + h * 0.62, -0.03, sx, MAT.plastic)
  }
}

/** A 4 x 10 bass cabinet on casters: four speakers and a horn behind a black metal grille, steel corners. */
function buildBassCab(root) {
  const w = 0.6
  const h = 0.6
  const d = 0.45
  const y0 = 0.05
  casters(root, w / 2 - 0.06, d / 2 - 0.06)
  add(root, rboxG(w, h, d, 0.016), MAT.tolex, 0, y0 + h / 2, 0)
  add(
    root,
    new THREE.PlaneGeometry(BASS_CAB_GRILLE.w, BASS_CAB_GRILLE.h),
    M.bassCabGrille,
    0,
    y0 + h / 2,
    d / 2 + 0.001
  )
  boxCorners(root, w, h, d, y0, MAT.steel)
  for (const side of [-1, 1]) sideHandle(root, (side * w) / 2, y0 + h * 0.62, 0, side, MAT.plastic)
}

/** An acoustic combo in birch: a brown cloth grille, a black panel along the top, leaning back on its chrome legs. */
function buildAcousticAmp(root) {
  const w = 0.4
  const h = 0.4
  const d = 0.27
  const tilt = 0.26
  const model = new THREE.Group()
  root.add(model)
  // Built standing on its back bottom edge at the origin, then leant back on that edge; the legs hold the front up.
  const amp = new THREE.Group()
  amp.rotation.x = -tilt
  model.add(amp)
  add(amp, rboxG(w, h, d, 0.025), M.birch, 0, h / 2, d / 2)

  const front = d
  const panelY = h - 0.052
  add(amp, new THREE.PlaneGeometry(w - 0.05, 0.058), MAT.plastic, 0, panelY, front + 0.001)
  for (let i = 0; i < 6; i++) frontKnob(amp, -0.1 + i * 0.04, panelY, front, MAT.chrome, 0.0085)
  for (const x of [-0.16, -0.135])
    add(amp, cylG(0.0065, 0.0065, 0.008, 12), MAT.chrome, x, panelY, front + 0.004, Math.PI / 2)
  add(amp, new THREE.SphereGeometry(0.006, 10, 8), MAT.ledRed, 0.158, panelY, front + 0.003)
  const grilleH = panelY - 0.029 - 0.035 - 0.012
  add(
    amp,
    clothPlane(w - 0.05, grilleH),
    M.acousticCloth,
    0,
    0.025 + grilleH / 2 + 0.006,
    front + 0.001
  )
  strapHandle(amp, 0, h, d / 2, 0.16, MAT.plastic, MAT.chrome)

  // Tilt legs: a chrome U hinged on the sides near the front, its bar on the floor ahead of the amp.
  amp.updateMatrix()
  const feetAt = []
  for (const side of [-1, 1]) {
    const hinge = new THREE.Vector3(side * (w / 2 + 0.008), 0.09, d - 0.05).applyMatrix4(amp.matrix)
    const foot = new THREE.Vector3(hinge.x, 0.007, hinge.z + 0.1)
    add(
      model,
      cylG(0.012, 0.012, 0.01, 12),
      MAT.chrome,
      hinge.x,
      hinge.y,
      hinge.z,
      0,
      0,
      Math.PI / 2
    )
    tube(model, hinge.toArray(), foot.toArray(), 0.0055, MAT.chrome, 8)
    feetAt.push(foot)
  }
  tube(model, feetAt[0].toArray(), feetAt[1].toArray(), 0.0055, MAT.chrome, 8)
  centreFootprint(model)
}

/** A keyboard amp: a light metal grille over a 15-inch speaker and a horn, a four-channel panel on top, the back sloped. */
function buildKeyboardAmp(root) {
  const w = 0.56
  const h = 0.6
  const d = 0.42
  const topDepth = 0.28
  const y0 = 0.015
  const front = d / 2
  const b = 0.01
  feet(root, w / 2 - 0.06, d / 2 - 0.06, MAT.rubber, y0)
  const profile = [
    [-front + b, b],
    [front - b, b],
    [front - b, h - b],
    [front - topDepth + b, h - b]
  ]
  add(root, profileX(profile, w, { bevel: b, bevelSegments: 2 }), MAT.tolex, 0, y0, 0)
  add(
    root,
    new THREE.PlaneGeometry(KEYBOARD_GRILLE.w, KEYBOARD_GRILLE.h),
    M.keyboardGrille,
    0,
    y0 + h / 2,
    front + 0.001
  )

  // The mixer panel set in the top: four channels of three knobs, then the master section.
  const top = y0 + h
  const panelZ = front - topDepth / 2
  add(
    root,
    new THREE.PlaneGeometry(w - 0.06, topDepth - 0.06),
    MAT.panel,
    0,
    top + 0.001,
    panelZ,
    -Math.PI / 2
  )
  for (let channel = 0; channel < 4; channel++) {
    for (let row = 0; row < 3; row++)
      topKnob(root, -0.2 + channel * 0.075, top, panelZ + 0.06 - row * 0.05, MAT.silver, 0.0095)
  }
  for (const z of [panelZ + 0.06, panelZ + 0.01]) topKnob(root, 0.15, top, z, MAT.silver, 0.012)
  add(root, new THREE.SphereGeometry(0.007, 10, 8), MAT.ledRed, 0.21, top + 0.003, panelZ + 0.06)

  for (const sx of [-1, 1]) {
    for (const sy of [0, 1])
      cornerCap(root, [(sx * w) / 2, y0 + sy * h, front], [sx, sy ? 1 : -1, 1], MAT.plastic)
    sideHandle(root, (sx * w) / 2, y0 + h * 0.62, 0, sx, MAT.plastic)
  }
}

/** A pedal on the deck: body, knobs at the back, footswitches at the front, an LED, and jacks on both sides. */
function pedal(deck, { x, z, w, d, h, colour, knobs = 3, switches = 1 }) {
  add(deck, swatch(smallBox(w, h, d, 0.005), colour), M.palette, x, h / 2, z)
  const topY = h
  const knobZ = z - d / 2 + 0.024
  for (let i = 0; i < knobs; i++)
    topKnob(
      deck,
      x + (i - (knobs - 1) / 2) * (w / (knobs + 0.6)),
      topY - 0.004,
      knobZ,
      MAT.plastic,
      0.0058
    )
  for (let i = 0; i < switches; i++) {
    const sx = x + (i - (switches - 1) / 2) * (w / 2)
    add(deck, cylG(0.0085, 0.0085, 0.004, 12), MAT.chrome, sx, topY + 0.002, z + d / 2 - 0.026)
    add(deck, cylG(0.006, 0.006, 0.012, 12), MAT.chrome, sx, topY + 0.008, z + d / 2 - 0.026)
  }
  add(deck, cylG(0.0028, 0.0028, 0.003, 8), MAT.ledRed, x, topY + 0.0015, z + 0.004)
  for (const side of [-1, 1])
    add(
      deck,
      cylG(0.0055, 0.0055, 0.008, 10),
      MAT.chrome,
      x + side * (w / 2 + 0.003),
      h * 0.55,
      z - d / 2 + 0.03,
      0,
      0,
      Math.PI / 2
    )
  return {
    left: [x - w / 2 - 0.007, h * 0.55, z - d / 2 + 0.03],
    right: [x + w / 2 + 0.007, h * 0.55, z - d / 2 + 0.03]
  }
}

/** A patch cable as a smooth tube through the given points, in a palette colour. */
function cable(parent, points, colour, radius = 0.0035) {
  const curve = new THREE.CatmullRomCurve3(points.map((p) => new THREE.Vector3(...p)))
  add(parent, swatch(new THREE.TubeGeometry(curve, 16, radius, 6), colour), M.palette)
}

/** A pedalboard on the floor: an aluminium frame, two rows of pedals and a wah, patch cables, a power supply under it. */
function buildPedalboard(root) {
  // Its player stands upstage of it: drawn with the player at +z, the low edge toward them, then turned round.
  const inner = facingUpstage(root)
  const w = 0.6
  const depth = 0.33
  const high = 0.085
  const low = 0.03
  const plate = [
    [-depth / 2, 0],
    [depth / 2, 0],
    [depth / 2, low],
    [-depth / 2, high]
  ]
  for (const side of [-1, 1])
    add(inner, profileX(plate, 0.012), MAT.silver, side * (w / 2 - 0.006), 0, 0)
  add(inner, smallBox(0.18, 0.03, 0.07, 0.004), MAT.plastic, -0.06, 0.017, -0.05)

  // The deck: slats along the slope, hook-and-loop strips on them, the pedals on top.
  const deck = new THREE.Group()
  deck.position.set(0, (high + low) / 2, 0)
  deck.rotation.x = Math.atan2(high - low, depth)
  inner.add(deck)
  for (const z of [-0.12, -0.04, 0.04, 0.12]) {
    add(deck, boxG(w - 0.012, 0.006, 0.062), MAT.silver, 0, -0.004, z)
    add(deck, boxG(w - 0.04, 0.002, 0.05), MAT.rubber, 0, 0, z)
  }

  const back = -0.072
  const near = 0.07
  const tuner = pedal(deck, { x: -0.24, z: back, w: 0.055, d: 0.1, h: 0.045, colour: 7, knobs: 0 })
  add(
    deck,
    new THREE.PlaneGeometry(0.036, 0.028),
    MAT.ledBlue,
    -0.24,
    0.0455,
    back - 0.022,
    -Math.PI / 2
  )
  const backRow = [
    tuner,
    pedal(deck, { x: -0.135, z: back, w: 0.07, d: 0.12, h: 0.05, colour: 0 }),
    pedal(deck, { x: -0.03, z: back, w: 0.07, d: 0.12, h: 0.05, colour: 1 }),
    pedal(deck, { x: 0.075, z: back, w: 0.07, d: 0.12, h: 0.05, colour: 3 })
  ]
  const nearRow = [
    pedal(deck, { x: -0.225, z: near, w: 0.07, d: 0.12, h: 0.05, colour: 2 }),
    pedal(deck, {
      x: -0.075,
      z: near,
      w: 0.11,
      d: 0.12,
      h: 0.055,
      colour: 6,
      knobs: 4,
      switches: 2
    }),
    pedal(deck, { x: 0.075, z: near, w: 0.07, d: 0.12, h: 0.05, colour: 4 })
  ]

  // The wah at the player's right: its base and the rocking treadle, toe up.
  add(deck, swatch(smallBox(0.1, 0.045, 0.25, 0.008), 7), M.palette, 0.225, 0.0225, 0)
  add(deck, smallBox(0.09, 0.02, 0.22, 0.007), MAT.rubber, 0.225, 0.062, 0, 0.12)
  const wahJack = [0.225 - 0.057, 0.025, -0.09]
  for (const side of [-1, 1])
    add(
      deck,
      cylG(0.0055, 0.0055, 0.008, 10),
      MAT.chrome,
      0.225 + side * 0.053,
      0.025,
      -0.09,
      0,
      0,
      Math.PI / 2
    )

  // Signal from the wah along the back row to the tuner, round the end to the near row, and out at the back.
  const hop = (from, to, lift = 0.02) =>
    cable(
      deck,
      [from, [(from[0] + to[0]) / 2, Math.max(from[1], to[1]) + lift, (from[2] + to[2]) / 2], to],
      8
    )
  hop(wahJack, backRow[3].right)
  for (let i = 3; i > 0; i--) hop(backRow[i].left, backRow[i - 1].right)
  cable(
    deck,
    [tuner.left, [-0.29, 0.03, back + 0.02], [-0.29, 0.03, near - 0.04], nearRow[0].left],
    8
  )
  hop(nearRow[0].right, nearRow[1].left)
  hop(nearRow[1].right, nearRow[2].left)
  // The guitar cable into the wah and the cable out to the amp trail on the floor toward the player.
  deck.updateMatrix()
  const onBoard = (point) => new THREE.Vector3(...point).applyMatrix4(deck.matrix).toArray()
  const out = onBoard(nearRow[2].right)
  cable(
    inner,
    [
      out,
      [out[0] + 0.025, out[1] + 0.012, out[2] + 0.05],
      [0.15, 0.042, 0.172],
      [0.15, 0.012, 0.23],
      [0.12, 0.004, 0.32],
      [0.06, 0.004, 0.4]
    ],
    7,
    0.004
  )
  const into = onBoard([0.225 + 0.057, 0.025, -0.09])
  cable(
    inner,
    [
      into,
      [0.318, into[1] + 0.01, into[2] + 0.03],
      [0.33, 0.004, 0.06],
      [0.31, 0.004, 0.28],
      [0.26, 0.004, 0.42]
    ],
    7,
    0.004
  )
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

/** None of this family's models takes the element's colour. */
export const COLOURED = []

export const BUILDERS = {
  guitar_amp: buildGuitarAmp,
  bass_amp: buildBassAmp,
  guitar_combo: buildGuitarCombo,
  guitar_combo_small: buildGuitarComboSmall,
  guitar_stack: buildGuitarStack,
  bass_combo: buildBassCombo,
  bass_cab: buildBassCab,
  acoustic_amp: buildAcousticAmp,
  keyboard_amp: buildKeyboardAmp,
  pedalboard: buildPedalboard
}
