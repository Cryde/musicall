// Percussion: fifteen instruments, each on the stand, chair or frame it is played from. A player
// stands or sits upstage (-z) facing the audience, so their left hand is at +x: the smaller bongo
// and timbal, the lower timpano and the long end of the mark tree are on that side. What the player
// faces (the two keyboards, the frame drum's skin, the cowbell's mouth) is drawn for a player at +z
// and turned round, so the catalogue shows that side.
import * as THREE from 'three'
import {
  add,
  bar,
  boxG,
  centreFootprint,
  chair,
  cylG,
  cymbalGeometry,
  facingUpstage,
  lathe,
  oneTexel,
  rboxG,
  tileSubject,
  tripod,
  tube,
  UP
} from '../../geometry.js'
import { lazyRecord } from '../../lazyRecord.js'
import { MAT, std } from '../../materials.js'
import { canvasTexture, woodGrain } from '../../textures.js'

const TAU = Math.PI * 2
// Metres per tile of the repeating textures: the table cloth, and the grain on the xylophone's bars.
const CLOTH_TILE = 0.2
const GRAIN_TILE = 0.12

const TEX = lazyRecord({
  // Wrapped once round the body, v up its height (see remapV): carving above the foot and round the waist.
  djembe: () =>
    canvasTexture(256, 256, (ctx, w, h) => {
      const y = (v) => h * (1 - v)
      ctx.fillStyle = '#5c321a'
      ctx.fillRect(0, 0, w, h)
      woodGrain(ctx, w, h, 'rgba(26, 11, 4, 0.34)', 72)
      ctx.fillStyle = 'rgba(24, 9, 3, 0.6)'
      const teeth = 14
      for (let i = 0; i < teeth; i++) {
        const left = (i / teeth) * w
        ctx.beginPath()
        ctx.moveTo(left, y(0.035))
        ctx.lineTo(left + w / teeth / 2, y(0.12))
        ctx.lineTo(left + w / teeth, y(0.035))
        ctx.closePath()
        ctx.fill()
      }
      for (const v of [0.025, 0.13, 0.36, 0.39, 0.42]) ctx.fillRect(0, y(v) - 1.5, w, 3)
    }),

  // Cast aluminium, v up its height: a band of inlay round the bowl and the foot, turned rings on the neck.
  darbuka: () =>
    canvasTexture(512, 256, (ctx, w, h) => {
      const y = (v) => h * (1 - v)
      ctx.fillStyle = '#c4c8ce'
      ctx.fillRect(0, 0, w, h)
      ctx.fillStyle = 'rgba(70, 74, 82, 0.5)'
      for (const v of [0.2, 0.24, 0.28, 0.32, 0.36, 0.4]) ctx.fillRect(0, y(v) - 1, w, 2)
      const shades = ['#f3efe6', '#e7d3e2', '#cfe7e3', '#efe0c4', '#dfe4f1']
      // A whole number of tiles round the drum, so the band meets itself at the seam.
      const inlay = (v0, v1, rows, columns) => {
        const top = y(v1)
        const height = y(v0) - top
        const size = w / columns
        const rise = height / rows
        ctx.fillStyle = '#2b2a30'
        ctx.fillRect(0, top, w, height)
        for (let row = 0; row < rows; row++) {
          for (let col = -1; col <= columns; col++) {
            const cx = (col + (row % 2 ? 0.5 : 0)) * size
            const cy = top + (row + 0.5) * rise
            ctx.fillStyle = shades[(row * 3 + col * 7 + 70) % shades.length]
            ctx.beginPath()
            ctx.moveTo(cx, cy - rise * 0.44)
            ctx.lineTo(cx + size * 0.44, cy)
            ctx.lineTo(cx, cy + rise * 0.44)
            ctx.lineTo(cx - size * 0.44, cy)
            ctx.closePath()
            ctx.fill()
          }
        }
        ctx.fillStyle = '#b8954a'
        ctx.fillRect(0, top - 2, w, 3)
        ctx.fillRect(0, top + height - 1, w, 3)
      }
      inlay(0.63, 0.9, 4, 28)
      inlay(0.035, 0.11, 1, 24)
    }),

  // Read along the lathe's profile, v from the centre (canvas bottom) out to the turned rim: lathe rings on bronze.
  gong: () =>
    canvasTexture(16, 512, (ctx, w, h) => {
      const y = (v) => h * (1 - v)
      ctx.fillStyle = '#b4873f'
      ctx.fillRect(0, 0, w, h)
      for (let i = 0; i < 75; i++) {
        ctx.fillStyle = i % 2 ? 'rgba(90, 55, 15, 0.22)' : 'rgba(255, 230, 170, 0.14)'
        ctx.fillRect(0, y((i + 1) * 0.012), w, h * 0.006)
      }
      // A hammered dark centre fading out, a polished band near the edge, and the darker turned rim.
      const centre = ctx.createLinearGradient(0, y(0), 0, y(0.32))
      centre.addColorStop(0, 'rgba(58, 34, 12, 0.85)')
      centre.addColorStop(0.6, 'rgba(58, 34, 12, 0.6)')
      centre.addColorStop(1, 'rgba(58, 34, 12, 0)')
      ctx.fillStyle = centre
      ctx.fillRect(0, y(0.32), w, y(0) - y(0.32))
      ctx.fillStyle = 'rgba(255, 228, 160, 0.35)'
      ctx.fillRect(0, y(0.86), w, h * 0.035)
      ctx.fillStyle = '#6e4a1f'
      ctx.fillRect(0, 0, w, y(0.9))
    }),

  // Bar tops: the grain runs along v, which grainAlongZ() lays along each bar.
  rosewood: () =>
    canvasTexture(
      64,
      256,
      (ctx, w, h) => {
        ctx.fillStyle = '#7b3219'
        ctx.fillRect(0, 0, w, h)
        woodGrain(ctx, w, h, 'rgba(36, 10, 3, 0.4)', 22)
        woodGrain(ctx, w, h, 'rgba(190, 100, 60, 0.14)', 9)
      },
      { repeat: [1, 1] }
    ),

  // Dark stage cloth with a faint nap; each panel's UVs count tiles of CLOTH_TILE metres.
  cloth: () =>
    canvasTexture(
      128,
      128,
      (ctx, w, h) => {
        ctx.fillStyle = '#26272b'
        ctx.fillRect(0, 0, w, h)
        for (let i = 0; i < 2400; i++) {
          ctx.fillStyle = i % 3 ? 'rgba(0, 0, 0, 0.18)' : 'rgba(255, 255, 255, 0.05)'
          ctx.fillRect((i * 97 + ((i * i) % 89)) % w, (i * 61 + ((i * 7) % 113)) % h, 1, 1)
        }
      },
      { repeat: [1, 1] }
    ),

  // One swatch per colour of small percussion; a part takes its colour with swatch().
  palette: () =>
    canvasTexture(64, 8, (ctx) => {
      ;[
        '#d0352b',
        '#f0b62a',
        '#2f6fd0',
        '#2f9e57',
        '#e8742a',
        '#1b1c20',
        '#5a2412',
        '#efe9dc'
      ].forEach((colour, i) => {
        ctx.fillStyle = colour
        ctx.fillRect(i * 8, 0, 8, 8)
      })
    })
})

const M = lazyRecord({
  // Dark parts reflect little of the room, or they turn grey where they face away from the camera.
  black: () => std('#1d1e22', 0.85, 0, { envMapIntensity: 0.25 }),
  cloth: () => std('#ffffff', 0.95, 0, { map: TEX.cloth, envMapIntensity: 0.25 }),
  felt: () => std('#8e2027', 0.95, 0, { envMapIntensity: 0.25 }),
  djembe: () => std('#ffffff', 0.7, 0, { map: TEX.djembe, envMapIntensity: 0.5 }),
  rope: () => std('#ebe5d6', 0.9),
  darbuka: () => std('#ffffff', 0.3, 0.55, { map: TEX.darbuka }),
  copper: () => std('#c27a4e', 0.3, 0.85),
  gong: () => std('#ffffff', 0.38, 0.8, { map: TEX.gong, side: THREE.DoubleSide }),
  rosewood: () => std('#ffffff', 0.45, 0, { map: TEX.rosewood }),
  palette: () => std('#ffffff', 0.5, 0, { map: TEX.palette }),
  // A frame drum's or a tambourine's thin wooden shell, seen from inside as well as out.
  frame: () => std('#a06d3c', 0.5, 0, { side: THREE.DoubleSide })
})

const SWATCHES = ['red', 'yellow', 'blue', 'green', 'orange', 'black', 'rosewood', 'cream']
const swatch = (geometry, name) =>
  oneTexel(geometry, (SWATCHES.indexOf(name) + 0.5) / SWATCHES.length, 0.5)

/** Sets a lathe's v from each vertex's radius and height, so painted bands land at a place rather than a profile index. */
function remapV(geometry, v) {
  const { position, uv } = geometry.attributes
  for (let i = 0; i < uv.count; i++)
    uv.setY(i, v(Math.hypot(position.getX(i), position.getZ(i)), position.getY(i)))
  return geometry
}

/** The radius of a profile [[r, y], ...], listed upward, at height y. */
function radiusAt(profile, y) {
  for (let i = 1; i < profile.length; i++) {
    const [r0, y0] = profile[i - 1]
    const [r1, y1] = profile[i]
    if (y <= y1) return r0 + ((y - y0) / (y1 - y0)) * (r1 - r0)
  }
  return profile.at(-1)[0]
}

/** UVs in metres with the grain (v) along z, so bars of every length and width show the same grain. */
function grainAlongZ(geometry, offset = 0) {
  const { position, normal, uv } = geometry.attributes
  for (let i = 0; i < position.count; i++) {
    const [nx, ny] = [Math.abs(normal.getX(i)), Math.abs(normal.getY(i))]
    const [x, y, z] = [position.getX(i), position.getY(i), position.getZ(i)]
    const u = ny >= 0.5 ? x : nx >= 0.5 ? y : x
    const v = ny >= 0.5 || nx >= 0.5 ? z : y
    uv.setXY(i, (u + offset) / GRAIN_TILE, v / GRAIN_TILE)
  }
  return geometry
}

/** A straight stand: a tripod on rubber feet, a tube up to the height clamp at `joint`, a thinner one up to `top`. */
function straightStand(parent, x, z, { joint, top, spread, hubY = 0.3, phase = Math.PI / 2 }) {
  tripod(parent, x, z, hubY, spread, MAT.chrome, 0.009, phase)
  for (let i = 0; i < 3; i++) {
    const angle = phase + (i * TAU) / 3
    add(
      parent,
      cylG(0.012, 0.012, 0.014, 8),
      MAT.rubber,
      x + Math.cos(angle) * spread,
      0.007,
      z + Math.sin(angle) * spread
    )
  }
  tube(parent, [x, 0.06, z], [x, joint, z], 0.012, MAT.chrome, 10)
  add(parent, cylG(0.017, 0.017, 0.035, 12), MAT.chrome, x, joint, z)
  tube(parent, [x, joint, z], [x, top, z], 0.009, MAT.chrome, 10)
}

/** A cowbell from its closed end at `at` along `direction`: a black four-sided flare, a bare steel band and inside at the mouth. */
function cowbell(
  parent,
  at,
  direction,
  { length = 0.165, mouth = [0.09, 0.058], taper = 0.55 } = {}
) {
  const bell = new THREE.Group()
  // A square frustum, turned flat side up and stretched to the mouth's width and height.
  const flare = (top, bottom, height, open) => {
    const geometry = new THREE.CylinderGeometry(top, bottom, height, 4, 1, open)
    geometry.rotateY(Math.PI / 4)
    return geometry.scale(mouth[0] / Math.SQRT2, 1, mouth[1] / Math.SQRT2)
  }
  add(bell, flare(1, taper, length, false), M.black, 0, length / 2, 0)
  const band = 0.014
  add(
    bell,
    flare(1.035, 1.035 - ((1 - taper) * band) / length, band, true),
    MAT.chrome,
    0,
    length - band / 2,
    0
  )
  // The bare metal inside, seen through the mouth: without it a black bell seen from the player's side is a black box.
  add(bell, boxG(mouth[0] * 0.86, 0.001, mouth[1] * 0.8), MAT.steel, 0, length + 0.0006, 0)
  add(bell, boxG(0.018, 0.008, 0.018), MAT.chrome, 0, -0.004, 0)
  bell.position.set(...at)
  bell.quaternion.setFromUnitVectors(UP, direction.clone().normalize())
  parent.add(bell)
  return bell
}

/** A tambourine lying flat, centred at (x, y, z): a wooden frame, its head, a pair of jingles in each slot. */
function tambourine(parent, x, y, z, { r = 0.127, depth = 0.05, slots = 6 } = {}) {
  const group = new THREE.Group()
  group.position.set(x, y, z)
  parent.add(group)
  add(group, new THREE.CylinderGeometry(r, r, depth, 40, 1, true), M.frame)
  add(group, cylG(r - 0.001, r - 0.001, 0.003, 40), MAT.head, 0, depth / 2 + 0.0015, 0)
  // The slots are clear of the side the mount grips (-x).
  for (let i = 0; i < slots; i++) {
    const angle = ((i + 0.5) * TAU) / slots
    const [c, s] = [Math.cos(angle), Math.sin(angle)]
    const slot = add(group, boxG(0.06, 0.022, 0.009), MAT.rubber, c * r, 0, s * r)
    slot.rotation.y = -angle - Math.PI / 2
    for (const dy of [-0.0045, 0.0045])
      add(group, cylG(0.024, 0.024, 0.0022, 14), MAT.chrome, c * r, dy, s * r)
  }
  return group
}

/** One bongo hanging from its head at y = 0: a staved shell tapering to its foot, the crown, four L hooks. */
function bongo(parent, headR, height) {
  const footR = headR * 0.86
  const shellAt = (y) =>
    THREE.MathUtils.lerp(footR, headR + 0.002, (y + height - 0.012) / (height - 0.03))
  add(
    parent,
    lathe(
      [
        [footR + 0.005, -height],
        [footR, -height + 0.012],
        [headR + 0.002, -0.018],
        [headR + 0.002, 0]
      ],
      28
    ),
    MAT.staves
  )
  add(parent, cylG(headR, headR, 0.004, 28), MAT.rawhide, 0, 0.002, 0)
  // The steel crown over the bearing edge, its rolled top, and the hooks that pull it down onto the skin.
  add(
    parent,
    new THREE.CylinderGeometry(headR + 0.007, headR + 0.006, 0.022, 28, 1, true),
    MAT.chrome,
    0,
    -0.006,
    0
  )
  add(
    parent,
    new THREE.TorusGeometry(headR + 0.0065, 0.0045, 6, 28),
    MAT.chrome,
    0,
    0.005,
    0,
    Math.PI / 2
  )
  const low = -0.1
  for (let i = 0; i < 4; i++) {
    const angle = TAU / 8 + (i * TAU) / 4
    const at = (r, y) => [Math.cos(angle) * r, y, Math.sin(angle) * r]
    const hook = headR + 0.016
    tube(parent, at(headR + 0.004, 0.007), at(hook, 0.007), 0.0028, MAT.chrome, 6)
    tube(parent, at(hook, 0.007), at(shellAt(low) + 0.012, low), 0.0028, MAT.chrome, 6)
    const bracket = add(
      parent,
      boxG(0.014, 0.024, 0.016),
      MAT.chrome,
      ...at(shellAt(low - 0.012) + 0.006, low - 0.012)
    )
    bracket.rotation.y = -angle
    add(
      parent,
      cylG(0.0055, 0.0055, 0.008, 6),
      MAT.chrome,
      ...at(shellAt(low) + 0.012, low - 0.028)
    )
  }
}

/** « Bongos »: a 7" macho and an 8.5" hembra joined by their block, on a bongo stand at seated height. */
function buildBongos(root) {
  const model = new THREE.Group()
  root.add(model)
  const height = 0.165
  const gap = 0.034
  // The macho on the player's left (+x), as a right-handed player sets them.
  const drums = [
    { r: 0.0889, side: 1 },
    { r: 0.108, side: -1 }
  ].map((drum) => ({ ...drum, x: drum.side * (drum.r + 0.007 + gap / 2) }))
  straightStand(model, 0, 0, { joint: 0.3, top: 0.44, spread: 0.24, hubY: 0.24 })
  add(model, cylG(0.016, 0.016, 0.036, 12), MAT.chrome, 0, 0.452, 0, 0, 0, Math.PI / 2)
  // Everything above the tilter tips toward the player, who sits upstage.
  const pair = new THREE.Group()
  pair.position.set(0, 0.452, 0)
  pair.rotation.x = -0.12
  model.add(pair)
  const headY = 0.19
  for (const { r, x } of drums) {
    const drum = new THREE.Group()
    drum.position.set(x, headY, 0)
    pair.add(drum)
    bongo(drum, r, height)
  }
  add(pair, rboxG(gap + 0.03, 0.062, 0.05, 0.006), MAT.mahogany, 0, headY - 0.07, 0)
  // The cradle: a bar under both shells, and an upturned arm with a rubber pad against each one's outer side.
  const barY = headY - height - 0.014
  const ends = drums.map(({ r, x, side }) => x + side * (r * 0.86 + 0.02))
  tube(pair, [ends[1], barY, 0], [ends[0], barY, 0], 0.008, MAT.chrome, 8)
  drums.forEach(({ r, x, side }, i) => {
    const armTop = [x + side * (r * 0.95 + 0.014), headY - 0.085, 0]
    tube(pair, [ends[i], barY, 0], armTop, 0.007, MAT.chrome, 8)
    add(
      pair,
      cylG(0.012, 0.012, 0.014, 10),
      MAT.rubber,
      armTop[0] - side * 0.006,
      armTop[1],
      0,
      0,
      0,
      Math.PI / 2
    )
  })
  centreFootprint(model)
}

const DJEMBE = [
  [0.112, 0],
  [0.116, 0.012],
  [0.111, 0.03],
  [0.097, 0.06],
  [0.082, 0.11],
  [0.07, 0.16],
  [0.064, 0.21],
  [0.064, 0.25],
  [0.072, 0.285],
  [0.09, 0.32],
  [0.112, 0.36],
  [0.132, 0.41],
  [0.145, 0.46],
  [0.151, 0.51],
  [0.152, 0.55],
  [0.149, 0.566]
]

/** « Djembé »: a 12" goblet drum 60 cm tall, its goatskin pulled down by a rope zigzag between two rings. */
function buildDjembe(root) {
  add(
    root,
    remapV(lathe(DJEMBE, 36), (_r, y) => y / 0.566),
    M.djembe
  )
  // The skin over the top and its collar down to the top ring.
  add(root, cylG(0.159, 0.161, 0.032, 36), MAT.rawhide, 0, 0.567, 0)
  const top = { r: 0.166, y: 0.553 }
  const bottom = { r: radiusAt(DJEMBE, 0.335) + 0.007, y: 0.335 }
  for (const ring of [top, bottom])
    add(root, new THREE.TorusGeometry(ring.r, 0.006, 6, 40), M.rope, 0, ring.y, 0, Math.PI / 2)
  // The verticals: one rope down and up between the rings, bent over the bowl so it never cuts into the wood.
  const loops = 22
  const along = (a, b, t) => {
    const y = THREE.MathUtils.lerp(a.y, b.y, t)
    const angle = THREE.MathUtils.lerp(a.angle, b.angle, t)
    const r = Math.max(THREE.MathUtils.lerp(a.r, b.r, t), radiusAt(DJEMBE, y) + 0.0045)
    return [Math.cos(angle) * r, y, Math.sin(angle) * r]
  }
  for (let i = 0; i < loops; i++) {
    const upper = { ...top, angle: (i * TAU) / loops }
    const lower = { ...bottom, angle: ((i + 0.5) * TAU) / loops }
    const next = { ...top, angle: ((i + 1) * TAU) / loops }
    for (const [a, b] of [
      [upper, lower],
      [lower, next]
    ]) {
      const points = [0, 1 / 3, 2 / 3, 1].map((t) => along(a, b, t))
      for (let j = 0; j < 3; j++) tube(root, points[j], points[j + 1], 0.0028, M.rope, 5)
    }
  }
}

const DARBUKA = [
  [0.066, 0],
  [0.069, 0.006],
  [0.063, 0.016],
  [0.055, 0.04],
  [0.05, 0.09],
  [0.049, 0.15],
  [0.051, 0.2],
  [0.058, 0.235],
  [0.075, 0.27],
  [0.1, 0.305],
  [0.12, 0.34],
  [0.131, 0.375],
  [0.133, 0.4],
  [0.128, 0.42],
  [0.12, 0.433],
  [0.112, 0.441]
]

/** « Darbouka »: a 45 cm cast metal goblet drum, laid on its side on the chair it is played from. */
function buildDarbuka(root) {
  const seat = chair(root)
  const drum = new THREE.Group()
  // The lathe starts inside the throat, so the open foot shows a wall rather than a paper edge, and a dark disc
  // closes the view up the neck, which would otherwise see through the drum.
  const throat = [
    [0.044, 0.08],
    [0.052, 0.035],
    [0.058, 0.01],
    [0.062, 0.001]
  ]
  add(
    drum,
    remapV(lathe([...throat, ...DARBUKA], 32), (r, y) =>
      r < radiusAt(DARBUKA, y) - 0.003 ? 0.5 : y / 0.441
    ),
    M.darbuka
  )
  add(drum, cylG(0.044, 0.044, 0.002, 16), M.black, 0, 0.079, 0)
  add(drum, cylG(0.112, 0.112, 0.004, 32), MAT.head, 0, 0.443, 0)
  add(drum, new THREE.TorusGeometry(0.113, 0.0045, 6, 32), MAT.chrome, 0, 0.441, 0, Math.PI / 2)
  // On its side it rests on the lip of its foot and the belly of its bowl, so its axis rises toward the head.
  const rise = Math.atan2(0.133 - 0.069, 0.4 - 0.006)
  drum.rotation.set(0, 0.35, rise - Math.PI / 2)
  root.add(drum)
  const box = new THREE.Box3().setFromObject(drum, true)
  drum.position.set(
    -(box.min.x + box.max.x) / 2,
    seat - box.min.y,
    0.02 - (box.min.z + box.max.z) / 2
  )
}

/** A timbal hanging from its bracket at the origin: an open metal shell, head and hoop at `headY`, six tension rods. */
function timbal(parent, r, depth, headY, side) {
  add(
    parent,
    new THREE.CylinderGeometry(r, r, depth, 32, 1, true),
    MAT.brass,
    0,
    headY - depth / 2,
    0
  )
  add(
    parent,
    new THREE.TorusGeometry(r + 0.002, 0.004, 6, 32),
    MAT.brass,
    0,
    headY - depth,
    0,
    Math.PI / 2
  )
  add(parent, cylG(r + 0.002, r + 0.002, 0.004, 32), MAT.head, 0, headY + 0.002, 0)
  add(
    parent,
    new THREE.TorusGeometry(r + 0.008, 0.0065, 6, 36),
    MAT.chrome,
    0,
    headY + 0.004,
    0,
    Math.PI / 2
  )
  for (let i = 0; i < 6; i++) {
    const angle = ((i + 0.5) * TAU) / 6
    const at = (out, y) => [Math.cos(angle) * (r + out), y, Math.sin(angle) * (r + out)]
    const ear = add(parent, boxG(0.02, 0.008, 0.016), MAT.chrome, ...at(0.016, headY + 0.004))
    ear.rotation.y = -angle
    tube(parent, at(0.019, headY + 0.004), at(0.019, headY - 0.06), 0.003, MAT.chrome, 6)
    const lug = add(parent, boxG(0.014, 0.04, 0.016), MAT.chrome, ...at(0.009, headY - 0.078))
    lug.rotation.y = -angle
  }
  // The bracket on the inner side, which the stand's centre block holds.
  add(parent, boxG(0.03, 0.06, 0.036), MAT.chrome, -side * (r + 0.012), 0, 0)
}

/** « Timbales »: 13" and 14" metal shells on their stand at standing height, with a cowbell and a 14" cymbal on it. */
function buildTimbales(root) {
  const model = new THREE.Group()
  root.add(model)
  const top = 0.96
  const mountY = 0.86
  // The 13" macho on the player's left (+x), the 14" hembra on their right.
  const drums = [
    { r: 0.1651, side: 1 },
    { r: 0.1778, side: -1 }
  ]
  straightStand(model, 0, 0, { joint: 0.62, top: 1.02, spread: 0.3, hubY: 0.34 })
  add(model, boxG(0.07, 0.07, 0.05), MAT.chrome, 0, mountY, 0)
  for (const { r, side } of drums) {
    const drum = new THREE.Group()
    drum.position.set(side * (r + 0.0445), mountY, 0)
    drum.rotation.x = -0.08
    model.add(drum)
    timbal(drum, r, 0.165, top - mountY, side)
  }
  // The cowbell sits on the post's top above the gap, its mouth toward the player, turned so its flare shows from the front.
  add(model, boxG(0.02, 0.03, 0.03), MAT.chrome, 0, 1.035, 0.01)
  cowbell(model, [0, 1.072, 0.075], new THREE.Vector3(0.3, -0.15, -1), {
    length: 0.15,
    mouth: [0.085, 0.055]
  })
  // The cymbal on an arm that climbs out over the hembra's far side, so the plan still shows most of that drum.
  add(model, cylG(0.015, 0.015, 0.03, 12), MAT.chrome, 0, 0.98, 0)
  tube(model, [0, 0.98, 0], [-0.38, 1.19, -0.14], 0.008, MAT.chrome, 8)
  const cymbal = new THREE.Group()
  cymbal.position.set(-0.38, 1.2, -0.14)
  cymbal.rotation.set(-0.12, 0, 0.12)
  model.add(cymbal)
  add(cymbal, cylG(0.012, 0.012, 0.03, 10), MAT.chrome, 0, -0.005, 0)
  add(cymbal, cymbalGeometry(0.178), MAT.brass, 0, 0.005, 0)
  add(cymbal, cylG(0.011, 0.011, 0.01, 10), M.black, 0, 0.04, 0)
  centreFootprint(model)
}

/**
 * One pedal timpano at (x, z), its head `r` across at `top`: copper bowl, chrome hoop and T-handles, a ring on three
 * struts with casters, and its pedal and tuning gauge on the player's side (-z), the gauge turned toward `gaugeSide`.
 */
function timpano(parent, x, z, r, top, gaugeSide) {
  const depth = r * 0.98
  const collar = top - 0.035
  const bowl = []
  for (let i = 0; i <= 12; i++) {
    const phi = (i / 12) * (Math.PI / 2)
    bowl.push([r * Math.sin(phi), collar - depth * Math.cos(phi) ** 1.3])
  }
  bowl.push([r, top - 0.006])
  add(parent, lathe(bowl, 48), M.copper, x, 0, z)
  add(parent, cylG(r + 0.003, r + 0.003, 0.004, 48), MAT.head, x, top, z)
  add(
    parent,
    new THREE.CylinderGeometry(r + 0.014, r + 0.014, 0.03, 48, 1, true),
    MAT.chrome,
    x,
    top - 0.01,
    z
  )
  const around = (angle, radius, y) => [
    x + Math.cos(angle) * radius,
    y,
    z + Math.sin(angle) * radius
  ]
  for (let i = 0; i < 8; i++) {
    const angle = ((i + 0.5) * TAU) / 8
    const ear = add(
      parent,
      boxG(0.03, 0.022, 0.024),
      MAT.chrome,
      ...around(angle, r + 0.03, top - 0.012)
    )
    ear.rotation.y = -angle
    tube(
      parent,
      around(angle, r + 0.034, top - 0.02),
      around(angle, r + 0.034, top + 0.03),
      0.004,
      MAT.chrome,
      6
    )
    const handle = around(angle, r + 0.034, top + 0.032)
    const [tx, tz] = [-Math.sin(angle) * 0.03, Math.cos(angle) * 0.03]
    tube(
      parent,
      [handle[0] - tx, handle[1], handle[2] - tz],
      [handle[0] + tx, handle[1], handle[2] + tz],
      0.005,
      MAT.chrome,
      6
    )
  }
  // The suspension ring on three struts with casters, and a spider from the struts to the spindle under the bowl.
  const ringY = top - 0.075
  add(parent, new THREE.TorusGeometry(r + 0.03, 0.011, 6, 48), MAT.steel, x, ringY, z, Math.PI / 2)
  const hub = [x, 0.16, z]
  tube(parent, [x, collar - depth + 0.01, z], hub, 0.016, MAT.steel, 10)
  add(parent, cylG(0.035, 0.035, 0.05, 14), MAT.steel, ...hub)
  for (const angle of [Math.PI / 2, Math.PI / 2 + TAU / 3, Math.PI / 2 + (2 * TAU) / 3]) {
    const foot = around(angle, r * 0.78, 0.07)
    tube(parent, around(angle, r + 0.03, ringY), foot, 0.013, MAT.steel, 8)
    const t = (ringY - 0.15) / (ringY - 0.07)
    tube(
      parent,
      hub,
      around(angle, THREE.MathUtils.lerp(r + 0.03, r * 0.78, t), 0.15),
      0.011,
      MAT.steel,
      8
    )
    add(parent, boxG(0.034, 0.03, 0.034), MAT.steel, ...foot)
    add(parent, cylG(0.03, 0.03, 0.022, 14), MAT.rubber, foot[0], 0.03, foot[2], 0, 0, Math.PI / 2)
  }
  // The pedal, its heel out past the bowl toward the player, and its rod to the spindle.
  bar(parent, [x, 0.035, z - r - 0.12], [x, 0.1, z - r * 0.56], 0.1, 0.016, M.black)
  add(parent, boxG(0.12, 0.04, 0.05), MAT.steel, x, 0.025, z - r - 0.13)
  tube(parent, [x, 0.1, z - r * 0.56], hub, 0.008, MAT.chrome, 6)
  // The tuning gauge on the hoop, an arc facing the player, a little toward the other drum.
  const gauge = -Math.PI / 2 + gaugeSide * 0.38
  const post = around(gauge, r + 0.022, top + 0.005)
  tube(parent, post, [post[0], top + 0.065, post[2]], 0.004, MAT.chrome, 6)
  add(
    parent,
    new THREE.TorusGeometry(0.05, 0.006, 4, 10, 1.3),
    MAT.chrome,
    post[0],
    top + 0.02,
    post[2],
    0,
    Math.PI / 2 - gauge,
    Math.PI / 2 - 0.65
  )
}

/** « Timbales d'orchestre »: a 29" and a 26" pedal timpano, the lower one on the player's left as most of the world sets them. */
function buildTimpani(root) {
  const model = new THREE.Group()
  root.add(model)
  timpano(model, 0.4, 0, 0.368, 0.82, -1)
  timpano(model, -0.385, 0, 0.33, 0.82, 1)
  centreFootprint(model)
}

/** « Tambourin »: a 10" tambourine held flat by a clip on a straight stand, its head at about 1 m. */
function buildTambourine(root) {
  const model = new THREE.Group()
  root.add(model)
  const r = 0.127
  const y = 0.985
  straightStand(model, 0, 0, { joint: 0.6, top: 0.96, spread: 0.25, hubY: 0.28 })
  // The mount: a clamp on the stand, a short arm out to a clip over the frame, the tambourine beside the stand.
  add(model, cylG(0.016, 0.016, 0.04, 12), MAT.chrome, 0, 0.965, 0)
  tube(model, [0, 0.975, 0], [0.04, y, 0], 0.007, MAT.chrome, 8)
  add(model, boxG(0.026, 0.062, 0.024), MAT.chrome, 0.05, y, 0)
  tileSubject(tambourine(model, 0.05 + r, y, 0, { r }))
  centreFootprint(model)
}

/** « Tambour sur cadre »: a 45 cm frame drum in its holder, its skin toward the player; drawn for a player at +z and turned round. */
function buildFrameDrum(root) {
  const inner = facingUpstage(root)
  const r = 0.225
  const depth = 0.065
  // The skin faces the player and a little up; the top of the rim leans away from them, onto a pad.
  const lean = THREE.MathUtils.degToRad(20)
  const normal = new THREE.Vector3(0, Math.sin(lean), Math.cos(lean))
  const up = new THREE.Vector3(0, Math.cos(lean), -Math.sin(lean))
  const centre = new THREE.Vector3(0, 0.98, -0.07)
  const drum = new THREE.Group()
  drum.position.copy(centre)
  drum.quaternion.setFromUnitVectors(UP, normal)
  inner.add(drum)
  add(drum, new THREE.CylinderGeometry(r, r, depth, 48, 1, true), M.frame)
  add(drum, cylG(r + 0.001, r + 0.001, 0.003, 48), MAT.rawhide, 0, depth / 2, 0)
  // The holder: two rubber cups under the rim, the cradle bar on the stand, and a rod up the back to the pad.
  const cup = centre.clone().addScaledVector(up, -Math.sqrt(r * r - 0.1 * 0.1) - 0.006)
  const barY = cup.y - 0.05
  straightStand(inner, 0, cup.z, { joint: 0.5, top: barY, spread: 0.25, hubY: 0.28 })
  tube(inner, [-0.11, barY, cup.z], [0.11, barY, cup.z], 0.008, MAT.chrome, 8)
  for (const x of [-0.1, 0.1]) {
    tube(inner, [x, barY, cup.z], [x, cup.y, cup.z], 0.007, MAT.chrome, 8)
    add(inner, cylG(0.013, 0.012, 0.03, 10), MAT.rubber, x, cup.y - 0.004, cup.z)
  }
  const pad = centre
    .clone()
    .addScaledVector(normal, -depth / 2 - 0.012)
    .addScaledVector(up, r - 0.005)
  const bend = [0, barY, pad.z]
  tube(inner, [0, barY, cup.z], bend, 0.008, MAT.chrome, 8)
  tube(inner, bend, [0, pad.y - 0.012, pad.z], 0.007, MAT.chrome, 8)
  const cushion = add(inner, cylG(0.018, 0.018, 0.016, 12), MAT.rubber, pad.x, pad.y, pad.z)
  cushion.quaternion.setFromUnitVectors(UP, normal)
  centreFootprint(inner)
}

/** A plane `w` by `h` whose UVs count cloth tiles, so the nap keeps one size on every panel. */
function clothUv(geometry, w, h) {
  const { uv } = geometry.attributes
  for (let i = 0; i < uv.count; i++)
    uv.setXY(i, (uv.getX(i) * w) / CLOTH_TILE, (uv.getY(i) * h) / CLOTH_TILE)
  return geometry
}

/** A drape hanging from its top edge, `w` wide and `h` long, its folds deepening toward the hem; it faces +z. */
function drape(w, h) {
  const folds = Math.max(2, Math.round(w / 0.09))
  const geometry = clothUv(new THREE.PlaneGeometry(w, h, folds * 6, 3), w, h)
  const { position } = geometry.attributes
  for (let i = 0; i < position.count; i++) {
    const down = (h / 2 - position.getY(i)) / h
    position.setZ(i, 0.008 * down * Math.sin((position.getX(i) / w + 0.5) * folds * TAU))
  }
  geometry.computeVertexNormals()
  return geometry
}

/** « Table de percussions »: a small table under a dark cloth, with a tambourine, maracas, shakers, claves and a triangle. */
function buildPercussionTable(root) {
  const [w, d, h] = [0.7, 0.45, 0.84]
  const hang = 0.22
  for (const sx of [-1, 1]) {
    for (const sz of [-1, 1]) {
      const foot = [sx * (w / 2 - 0.03), 0.012, sz * (d / 2 - 0.03)]
      tube(root, [sx * (w / 2 - 0.05), h - 0.01, sz * (d / 2 - 0.05)], foot, 0.012, MAT.steel, 10)
      add(root, cylG(0.014, 0.014, 0.012, 10), MAT.rubber, foot[0], 0.006, foot[2])
    }
  }
  add(root, clothUv(new THREE.PlaneGeometry(w, d), w, d), M.cloth, 0, h, 0, -Math.PI / 2)
  for (const [x, z, turn, width] of [
    [0, d / 2, 0, w],
    [0, -d / 2, Math.PI, w],
    [w / 2, 0, Math.PI / 2, d],
    [-w / 2, 0, -Math.PI / 2, d]
  ]) {
    add(root, drape(width, hang), M.cloth, x, h - hang / 2, z, 0, turn, 0)
  }

  // On the cloth, the player's side being -z: the tambourine and a shaker tube at the back, maracas, eggs, claves, a triangle.
  const y = h + 0.001
  tambourine(root, -0.2, y + 0.025, -0.07, { r: 0.125 })
  tube(root, [0.0, y + 0.025, -0.18], [0.2, y + 0.025, -0.18], 0.025, MAT.chrome, 16)
  for (const x of [-0.004, 0.204])
    add(
      root,
      swatch(cylG(0.026, 0.026, 0.012, 16), 'black'),
      M.palette,
      x,
      y + 0.025,
      -0.18,
      0,
      0,
      Math.PI / 2
    )
  for (const [head, end, colour] of [
    [[0.02, -0.105], [0.2, -0.085], 'red'],
    [[0.04, -0.01], [0.22, 0.02], 'yellow']
  ]) {
    const ball = new THREE.Vector3(head[0], y + 0.04, head[1])
    const tip = new THREE.Vector3(end[0], y + 0.0095, end[1])
    tube(root, tip.toArray(), ball.toArray(), 0.0095, M.frame, 8)
    const shell = add(
      root,
      swatch(new THREE.SphereGeometry(0.04, 16, 12), colour),
      M.palette,
      ball.x,
      ball.y,
      ball.z
    )
    shell.scale.set(1, 1.18, 1)
    shell.quaternion.setFromUnitVectors(UP, ball.clone().sub(tip).normalize())
  }
  for (const [x, z, turn, colour] of [
    [-0.06, 0.085, 0.4, 'red'],
    [-0.005, 0.1, -0.3, 'blue'],
    [-0.04, 0.14, 1.2, 'green']
  ]) {
    const egg = add(
      root,
      swatch(new THREE.SphereGeometry(0.021, 14, 10), colour),
      M.palette,
      x,
      y + 0.021,
      z
    )
    egg.scale.set(1, 1.36, 1)
    egg.quaternion.setFromUnitVectors(UP, new THREE.Vector3(Math.cos(turn), 0, Math.sin(turn)))
  }
  for (const z of [0.155, 0.185])
    swatch(
      tube(root, [-0.31, y + 0.0115, z], [-0.11, y + 0.0115, z], 0.0115, M.palette, 10).geometry,
      'rosewood'
    )
  // The triangle, open at one corner, and its beater.
  const corners = [0, 1, 2].map((i) => {
    const angle = -Math.PI / 2 + (i * TAU) / 3
    return new THREE.Vector3(
      0.19 + Math.cos(angle) * 0.08,
      y + 0.004,
      0.13 + Math.sin(angle) * 0.08
    )
  })
  tube(root, corners[0].toArray(), corners[1].toArray(), 0.0035, MAT.chrome, 6)
  tube(root, corners[1].toArray(), corners[2].toArray(), 0.0035, MAT.chrome, 6)
  tube(
    root,
    corners[2].toArray(),
    corners[2].clone().lerp(corners[0], 0.88).toArray(),
    0.0035,
    MAT.chrome,
    6
  )
  tube(root, [0.06, y + 0.003, 0.205], [0.2, y + 0.003, 0.205], 0.003, MAT.chrome, 6)
  swatch(
    tube(root, [0.2, y + 0.006, 0.205], [0.25, y + 0.006, 0.205], 0.006, M.palette, 8).geometry,
    'black'
  )
}

/** A wood block lying along x, centred at (x, y, z): a hardwood brick with a slot sawn along each long face. */
function woodBlock(parent, x, y, z) {
  const [w, h, d] = [0.18, 0.055, 0.075]
  add(parent, rboxG(w, h, d, 0.008), MAT.maple, x, y, z)
  add(parent, boxG(w - 0.03, 0.007, 0.004), MAT.rubber, x, y + 0.012, z + d / 2 - 0.001)
  add(parent, boxG(w - 0.03, 0.007, 0.004), MAT.rubber, x, y - 0.012, z - d / 2 + 0.001)
}

/** « Cloche et wood-block »: a cowbell and a wood block on a bar clamped to a short stand; drawn for a player at +z and turned round. */
function buildCowbell(root) {
  const inner = facingUpstage(root)
  // At a seated player's hand height, beside congas or a cajón.
  straightStand(inner, 0, 0, { joint: 0.45, top: 0.72, spread: 0.24, hubY: 0.24 })
  // A multi-clamp on the top holds a cross bar: the cowbell on the player's left (-x here), the wood block on their right.
  const barY = 0.74
  const crossBar = tileSubject(new THREE.Group())
  inner.add(crossBar)
  add(crossBar, boxG(0.04, 0.06, 0.05), M.black, 0, barY - 0.01, 0)
  tube(crossBar, [-0.13, barY, 0], [0.19, barY, 0], 0.0075, MAT.chrome, 8)
  add(crossBar, boxG(0.022, 0.026, 0.03), MAT.chrome, -0.12, barY + 0.012, 0)
  // Its mouth toward the player, angled in toward the stand, so the catalogue shows the opening rather than a black box.
  cowbell(crossBar, [-0.12, barY + 0.04, -0.075], new THREE.Vector3(0.3, -0.2, 1))
  add(crossBar, boxG(0.03, 0.03, 0.04), MAT.chrome, 0.17, barY + 0.012, 0)
  woodBlock(crossBar, 0.17, barY + 0.052, 0)
  centreFootprint(inner)
}

/** « Carillon »: a mark tree, thirty-two brass rods hanging from a wooden bar, on a stand whose arm reaches over the bar. */
function buildMarkTree(root) {
  const model = new THREE.Group()
  root.add(model)
  const postZ = -0.08
  const barY = 1.3
  straightStand(model, 0, postZ, { joint: 0.82, top: 1.37, spread: 0.3, hubY: 0.34 })
  // The arm turns over and comes down onto the bar's middle, so the rods hang free in front of the post.
  tube(model, [0, 1.37, postZ], [0, 1.37, 0], 0.008, MAT.chrome, 8)
  add(model, boxG(0.03, 0.05, 0.03), MAT.chrome, 0, 1.34, 0)
  add(model, boxG(0.72, 0.035, 0.035), MAT.mahogany, 0, barY, 0)
  // The long rods at the player's left (+x), shortening toward their right.
  const rods = 32
  for (let i = 0; i < rods; i++) {
    const t = i / (rods - 1)
    const x = -0.33 + t * 0.66
    const length = 0.06 + 0.24 * t ** 1.15
    const top = barY - 0.0175 - 0.008
    add(model, cylG(0.0018, 0.0018, 0.008, 5), MAT.chrome, x, top + 0.004, 0)
    add(model, cylG(0.005, 0.005, length, 8), MAT.brass, x, top - length / 2, 0)
  }
  centreFootprint(model)
}

/** « Gong »: an 80 cm gong with a turned rim, hanging by two cords in a black frame on feet, a mallet hooked on one post. */
function buildGong(root) {
  const r = 0.4
  const centreY = 0.88
  const profile = [
    [0, 0.006],
    [0.1, 0.0058],
    [0.2, 0.005],
    [0.29, 0.0032],
    [0.35, 0.0012],
    [0.375, -0.002],
    [0.39, -0.01],
    [0.398, -0.022],
    [0.4, -0.036]
  ]
  // v runs out from the centre across the face, then over the rim, which takes the last tenth of the texture.
  const face = remapV(
    lathe(profile, 64),
    (radius, y) =>
      (0.9 * Math.min(radius, 0.39)) / 0.39 + 0.1 * THREE.MathUtils.clamp(-y / 0.036, 0, 1)
  )
  add(root, face, M.gong, 0, centreY, 0, Math.PI / 2)
  const postX = 0.53
  const topY = 1.38
  for (const side of [-1, 1]) {
    add(root, boxG(0.04, topY - 0.04, 0.04), M.black, side * postX, (topY + 0.04) / 2, 0)
    add(root, boxG(0.05, 0.04, 0.56), M.black, side * postX, 0.02, 0)
    for (const z of [-0.27, 0.27])
      add(root, boxG(0.055, 0.012, 0.03), MAT.rubber, side * postX, 0.006, z)
    tube(
      root,
      [side * 0.135, topY - 0.022, 0],
      [side * 0.108, centreY + r * 0.955, -0.022],
      0.0035,
      MAT.rubber,
      6
    )
  }
  add(root, boxG(2 * postX + 0.06, 0.05, 0.045), M.black, 0, topY, 0)
  // The mallet hangs from a hook on the outside of a post.
  const mx = postX + 0.065
  tube(root, [postX + 0.02, 1.12, 0], [mx, 1.12, 0], 0.004, MAT.chrome, 6)
  tube(root, [mx, 1.125, 0], [mx, 0.76, 0], 0.011, MAT.maple, 8)
  const head = add(root, new THREE.SphereGeometry(0.055, 18, 14), M.felt, mx, 0.715, 0)
  head.scale.set(1, 0.9, 1)
}

// From a low F: F, F#, G, G#, A, A#, B, C, C#, D, D#, E. True for the naturals.
const NATURAL = [true, false, true, false, true, false, true, true, false, true, false, true]

/**
 * A mallet keyboard for a player at +z (the caller turns it round): naturals in front, the other notes raised behind,
 * low notes on the player's left (-x). Each bar lies on two rails at its nodes over its resonator, on a frame with
 * casters. Returns the frame's ends and each row's header and middle line, which the vibraphone builds on.
 */
function malletKeyboard(parent, spec) {
  const {
    notes,
    width,
    length,
    thickness,
    gap,
    top,
    raise,
    tubes,
    tubeRatio,
    barMaterial,
    tubeMaterial,
    grain = false
  } = spec
  const lerp = THREE.MathUtils.lerp
  const f = (k) => k / (notes - 1)
  const widthOf = (k) => lerp(width[0], width[1], f(k))
  const lengthOf = (k) => length[0] * (length[1] / length[0]) ** f(k)
  // The naturals edge to edge with the gap between them; each other note sits over the gap between its neighbours.
  const x = []
  let cursor = 0
  let previous = -1
  for (let k = 0; k < notes; k++) {
    if (!NATURAL[k % 12]) continue
    if (previous >= 0) cursor += (widthOf(previous) + widthOf(k)) / 2 + gap
    x[k] = cursor
    previous = k
  }
  for (let k = 0; k < notes; k++) if (NATURAL[k % 12]) x[k] -= cursor / 2
  for (let k = 0; k < notes; k++) if (!NATURAL[k % 12]) x[k] = (x[k - 1] + x[k + 1]) / 2
  const middle = 0.008
  const rows = [[], []]
  for (let k = 0; k < notes; k++) {
    const natural = NATURAL[k % 12]
    const L = lengthOf(k)
    const w = widthOf(k) * (natural ? 1 : 0.94)
    const t = lerp(thickness[0], thickness[1], f(k))
    const barTop = top + (natural ? 0 : raise)
    const z = (natural ? 1 : -1) * (middle + L / 2)
    const geometry = boxG(w, t, L)
    add(
      parent,
      grain ? grainAlongZ(geometry, k * 0.37) : geometry,
      barMaterial,
      x[k],
      barTop - t / 2,
      z
    )
    rows[natural ? 0 : 1].push({ k, x: x[k], z, L, w, bottom: barTop - t })
  }
  const xLow = x[0] - widthOf(0) / 2 - 0.045
  const xHigh = x[notes - 1] + widthOf(notes - 1) / 2 + 0.045
  // A straight line through a row's first and last bars, carried out to the frame's ends.
  const lineOf = (row, value) => {
    const [a, b] = [row[0], row.at(-1)]
    return (at) => lerp(value(a), value(b), (at - a.x) / (b.x - a.x))
  }
  const railY = (row) => lineOf(row, (b) => b.bottom - 0.011)
  // Under each row's middle line, the header its resonators hang from.
  const headers = rows.map((row) => lineOf(row, (b) => b.bottom - 0.026))
  const centres = rows.map((row) => lineOf(row, (b) => b.z))
  let [back, front] = [0, 0]
  rows.forEach((row, i) => {
    for (const sign of [-1, 1]) {
      const z = lineOf(row, (b) => b.z + sign * 0.276 * b.L)
      const y = railY(row)
      bar(parent, [xLow, y(xLow), z(xLow)], [xHigh, y(xHigh), z(xHigh)], 0.016, 0.022, M.black)
      back = Math.min(back, z(xLow), z(xHigh))
      front = Math.max(front, z(xLow), z(xHigh))
    }
    const [header, centreZ] = [headers[i], centres[i]]
    bar(
      parent,
      [xLow, header(xLow), centreZ(xLow)],
      [xHigh, header(xHigh), centreZ(xHigh)],
      0.014,
      0.008,
      M.black
    )
    for (const b of row) {
      const tubeLength = tubes[0] * (tubes[1] / tubes[0]) ** f(b.k)
      const radius = b.w * tubeRatio
      add(
        parent,
        cylG(radius, radius, tubeLength, 12),
        tubeMaterial,
        b.x,
        header(b.x) - 0.004 - tubeLength / 2,
        b.z
      )
    }
  })
  // Each end: a cross member under the rails, two legs, a foot rail on two casters; a stretcher joins the feet.
  const naturalRail = railY(rows[0])
  for (const end of [xLow, xHigh]) {
    const y = naturalRail(end) - 0.022
    const [zBack, zFront] = [back - 0.015, front + 0.015]
    bar(parent, [end, y, zBack], [end, y, zFront], 0.03, 0.03, M.black)
    for (const z of [zBack + 0.03, zFront - 0.03]) {
      tube(parent, [end, y, z], [end, 0.085, z], 0.015, M.black, 10)
      add(parent, boxG(0.03, 0.03, 0.036), MAT.steel, end, 0.062, z)
      add(parent, cylG(0.026, 0.026, 0.022, 12), MAT.rubber, end, 0.026, z, 0, 0, Math.PI / 2)
    }
    bar(parent, [end, 0.09, zBack + 0.01], [end, 0.09, zFront - 0.01], 0.034, 0.024, M.black)
  }
  tube(parent, [xLow, 0.12, 0], [xHigh, 0.12, 0], 0.014, M.black, 10)
  return { xLow, xHigh, headers, centres }
}

/** « Xylophone »: 3.5 octaves, F to C, 44 rosewood bars over short steel resonators, on its frame with casters. */
function buildXylophone(root) {
  const inner = facingUpstage(root)
  malletKeyboard(inner, {
    notes: 44,
    width: [0.041, 0.035],
    length: [0.34, 0.18],
    thickness: [0.024, 0.019],
    gap: 0.009,
    top: 0.9,
    raise: 0.02,
    tubes: [0.24, 0.05],
    tubeRatio: 0.4,
    barMaterial: M.rosewood,
    tubeMaterial: MAT.steel,
    grain: true
  })
  centreFootprint(inner)
}

/** « Vibraphone »: 3 octaves, F to F, 37 aluminium bars over gold resonators, the damper bar and its pedal, the motor. */
function buildVibraphone(root) {
  const inner = facingUpstage(root)
  const top = 0.88
  const thickness = [0.013, 0.011]
  const { xLow, xHigh, headers, centres } = malletKeyboard(inner, {
    notes: 37,
    width: [0.054, 0.04],
    length: [0.36, 0.215],
    thickness,
    gap: 0.01,
    top,
    raise: 0.015,
    tubes: [0.4, 0.09],
    tubeRatio: 0.45,
    barMaterial: MAT.silver,
    tubeMaterial: MAT.gold
  })
  // The felt damper under the bars' inner ends, held up by a rod from the pedal at the player's feet.
  const damperY = top - thickness[0] - 0.007
  bar(inner, [xLow + 0.03, damperY, 0], [xHigh - 0.03, damperY, 0], 0.036, 0.012, M.felt)
  bar(inner, [0, 0.045, 0.37], [0, 0.065, 0.27], 0.24, 0.016, M.black)
  add(inner, boxG(0.05, 0.04, 0.04), MAT.steel, 0, 0.05, 0.255)
  tube(inner, [0, 0.05, 0.255], [0, 0.12, 0.02], 0.007, MAT.chrome, 6)
  add(inner, boxG(0.045, 0.045, 0.045), MAT.steel, 0, 0.12, 0)
  tube(inner, [0, 0.12, 0], [0, damperY - 0.006, 0], 0.007, MAT.chrome, 6)
  // The motor at the treble end turns a shaft along the top of each row of resonators, through their fans.
  const motorX = xHigh - 0.08
  const motorY = headers[0](motorX) - 0.1
  add(inner, boxG(0.1, 0.075, 0.09), M.black, motorX, motorY, 0)
  add(
    inner,
    cylG(0.026, 0.026, 0.012, 16),
    MAT.chrome,
    motorX + 0.056,
    motorY,
    0,
    0,
    0,
    Math.PI / 2
  )
  headers.forEach((header, i) => {
    const [from, to] = [xLow + 0.02, xHigh - 0.02]
    tube(
      inner,
      [from, header(from) - 0.02, centres[i](from)],
      [to, header(to) - 0.02, centres[i](to)],
      0.003,
      MAT.chrome,
      6
    )
  })
  centreFootprint(inner)
}

function buildCongas(root) {
  const inner = facingUpstage(root)
  // The player stands at +z here, facing -z: the larger tumba on their right (+x), the conga on their left.
  conga(inner, 0.215, 0.15, 0)
  conga(inner, -0.215, 0.14, Math.PI / 3)
}

/** One stave drum on a basket stand, its head `headRadius` across at about 0.97 m. */
function conga(parent, x, headRadius, legPhase) {
  const shell = 0.75
  const bottom = 0.21
  const top = bottom + shell
  const shape = [
    0.78, 0.8, 0.86, 0.93, 1.0, 1.055, 1.09, 1.105, 1.1, 1.085, 1.06, 1.035, 1.015, 1.0
  ]
  const radiusAt = (y) => {
    const f = THREE.MathUtils.clamp((y - bottom) / shell, 0, 1) * (shape.length - 1)
    const i = Math.min(shape.length - 2, Math.floor(f))
    return headRadius * THREE.MathUtils.lerp(shape[i], shape[i + 1], f - i)
  }
  const profile = shape.map(
    (f, i) => new THREE.Vector2(headRadius * f, bottom + (i / (shape.length - 1)) * shell)
  )
  add(parent, new THREE.LatheGeometry(profile, 32), MAT.staves, x, 0, 0)
  // Two inlaid bands round the belly: the crease that outlines the drum in the plan.
  for (const y of [bottom + 0.4, bottom + 0.43])
    add(
      parent,
      new THREE.TorusGeometry(radiusAt(y), 0.0028, 6, 40),
      MAT.plastic,
      x,
      y,
      0,
      Math.PI / 2
    )

  add(
    parent,
    cylG(headRadius + 0.002, headRadius + 0.002, 0.006, 40),
    MAT.rawhide,
    x,
    top + 0.003,
    0
  )
  add(
    parent,
    new THREE.TorusGeometry(headRadius + 0.008, 0.0085, 6, 40),
    MAT.chrome,
    x,
    top + 0.006,
    0,
    Math.PI / 2
  )
  add(
    parent,
    new THREE.CylinderGeometry(headRadius + 0.012, headRadius + 0.009, 0.024, 40, 1, true),
    MAT.chrome,
    x,
    top - 0.01,
    0
  )
  for (let i = 0; i < 6; i++) {
    const angle = legPhase + Math.PI / 6 + (i * Math.PI) / 3
    const cos = Math.cos(angle)
    const sin = Math.sin(angle)
    const plateY = top - 0.17
    const out = radiusAt(plateY) + 0.012
    tube(
      parent,
      [x + cos * (headRadius + 0.016), top, sin * (headRadius + 0.016)],
      [x + cos * out, top - 0.13, sin * out],
      0.0035,
      MAT.chrome
    )
    add(parent, cylG(0.0065, 0.0065, 0.012, 6), MAT.chrome, x + cos * out, top - 0.126, sin * out)
    const plate = add(
      parent,
      boxG(0.022, 0.07, 0.008),
      MAT.chrome,
      x + cos * (out - 0.008),
      plateY,
      sin * (out - 0.008)
    )
    plate.rotation.y = Math.PI / 2 - angle
  }

  // Basket stand: a ring that catches the shell above its narrow foot, on three splayed legs.
  const ringY = bottom + 0.16
  const ring = radiusAt(ringY) + 0.009
  add(parent, new THREE.TorusGeometry(ring, 0.009, 8, 40), MAT.plastic, x, ringY, 0, Math.PI / 2)
  for (let i = 0; i < 3; i++) {
    const angle = legPhase + (i * Math.PI * 2) / 3
    const cos = Math.cos(angle)
    const sin = Math.sin(angle)
    tube(
      parent,
      [x + cos * ring, ringY, sin * ring],
      [x + cos * 0.215, 0.015, sin * 0.215],
      0.0095,
      MAT.plastic
    )
    const grip = radiusAt(ringY + 0.06) + 0.006
    tube(
      parent,
      [x + cos * ring, ringY, sin * ring],
      [x + cos * grip, ringY + 0.06, sin * grip],
      0.006,
      MAT.rubber
    )
    add(parent, cylG(0.016, 0.016, 0.014, 12), MAT.rubber, x + cos * 0.215, 0.007, sin * 0.215)
  }
}

function buildCajon(root) {
  const w = 0.3
  const h = 0.48
  const d = 0.3
  const feet = 0.008
  const middle = feet + h / 2
  add(root, rboxG(w, h, d - 0.004, 0.006), MAT.spruce, 0, middle, -0.002)
  // The front plate, a darker wood, toward the audience; the sound port is round, at the back.
  add(root, boxG(w - 0.004, h - 0.004, 0.005), MAT.tapa, 0, middle, d / 2 - 0.0025)
  add(
    root,
    new THREE.CircleGeometry(0.055, 32),
    MAT.rubber,
    0,
    feet + h * 0.62,
    -d / 2 - 0.0005,
    0,
    Math.PI,
    0
  )
  add(
    root,
    new THREE.RingGeometry(0.055, 0.062, 32),
    MAT.mahogany,
    0,
    feet + h * 0.62,
    -d / 2 - 0.0004,
    0,
    Math.PI,
    0
  )
  for (const [x, z] of [
    [-1, -1],
    [1, -1],
    [-1, 1],
    [1, 1]
  ]) {
    add(
      root,
      cylG(0.014, 0.016, feet, 16),
      MAT.rubber,
      x * (w / 2 - 0.03),
      feet / 2,
      z * (d / 2 - 0.03)
    )
  }
}

/** None of this family's models takes the element's colour. */
export const COLOURED = []

export const BUILDERS = {
  congas: buildCongas,
  cajon: buildCajon,
  bongos: buildBongos,
  djembe: buildDjembe,
  darbuka: buildDarbuka,
  timbales: buildTimbales,
  timpani: buildTimpani,
  tambourine: buildTambourine,
  frame_drum: buildFrameDrum,
  percussion_table: buildPercussionTable,
  cowbell: buildCowbell,
  mark_tree: buildMarkTree,
  gong: buildGong,
  xylophone: buildXylophone,
  vibraphone: buildVibraphone
}
