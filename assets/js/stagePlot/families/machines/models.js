// Machines and DJ: two turntables and a mixer, a DJ controller and two groove machines, each on the
// table or stand it is played from. Each one faces its player, who stands upstage facing the
// audience, so each is drawn with the player at +z and turned round with facingUpstage(). Knob
// caps, pads and buttons are geometry so the plan draws them; the panels under them are painted.
import * as THREE from 'three'
import {
  add,
  boxG,
  centreFootprint,
  cylG,
  facingUpstage,
  foldingTable,
  laptop,
  oneTexel,
  planeIn,
  profileX,
  rboxG,
  remapUv,
  tripod,
  tube
} from '../../geometry.js'
import { lazyRecord } from '../../lazyRecord.js'
import { MAT, std } from '../../materials.js'
import { canvasTexture, circle, knobRing } from '../../textures.js'
import { isOnStand } from '../../variants.js'
import { VARIANTS } from './catalogue.js'

/** A geometry coloured by one canvas pixel of a shared texture: a swatch painted for it. */
function swatch(geometry, texture, [x, y]) {
  return oneTexel(geometry, (x + 0.5) / texture.image.width, 1 - (y + 0.5) / texture.image.height)
}

/** Paints swatches in a row from (x, y), each `size` square, and returns where each one is. */
function paintSwatches(ctx, x, y, colours, size = 16) {
  return Object.fromEntries(
    Object.entries(colours).map(([name, colour], i) => {
      ctx.fillStyle = colour
      ctx.fillRect(x + i * (size + 4), y, size, size)
      return [name, [x + i * (size + 4) + size / 2, y + size / 2]]
    })
  )
}

// The DJ controller's layout, in metres on its top: x to the DJ's right, z toward the DJ.
const CTRL = { w: 0.72, d: 0.4, h: 0.05 }
const DECK_X = 0.225
const JOG = { z: -0.035, r: 0.077 }
const PADS = { cols: [-0.035, 0, 0.035, 0.07], rows: [0.092, 0.13], size: 0.03 }
const TRANSPORT = { x: -0.072, rows: [0.092, 0.13] }
const PITCH = { x: 0.335, from: -0.1, to: 0.03 }
const MIXER = {
  channels: [-0.04, 0.04],
  knobs: [-0.158, -0.118, -0.078, -0.038, 0.002],
  fader: [0.045, 0.145],
  cross: 0.178
}
const FX = { z: -0.165, cols: [-0.06, -0.02, 0.02] }
// The atlas: the panel spans the top rectangle, the jog's printed top and the swatches sit below it.
const CTRL_PANEL = [0, 0, 1024, 568]
const CTRL_JOG = [16, 584, 168, 168]
const PAD_COLOURS = ['#ef4444', '#f97316', '#22c55e', '#3b82f6']
let CTRL_SWATCH = null

/** A point of the controller's top, in the panel's pixels. */
const ctrlPx = (x, z) => [(x / CTRL.w + 0.5) * CTRL_PANEL[2], (z / CTRL.d + 0.5) * CTRL_PANEL[3]]
const ctrlScale = CTRL_PANEL[2] / CTRL.w

const SAMPLER = { w: 0.36, d: 0.32, front: 0.045, back: 0.062 }
const SAMPLER_PADS = {
  xs: [0.022, 0.062, 0.102, 0.142],
  zs: [-0.005, 0.035, 0.075, 0.115],
  size: 0.034
}
const SAMPLER_KNOBS = { xs: [0.06, 0.09, 0.12, 0.15], zs: [-0.125, -0.088] }
const SAMPLER_SCREEN = { x: -0.098, z: -0.1, w: 0.13, d: 0.075 }
const SAMPLER_TOP = [0, 0, 512, 454]
let SAMPLER_SWATCH = null

const DRUM_MACHINE = { w: 0.52, d: 0.28, h: 0.055 }
const STEPS = { z: 0.088, x0: -0.2325, pitch: 0.031 }
const DM_PADS = { xs: [-0.213, -0.171, -0.129, -0.087], zs: [-0.03, 0.013], size: 0.034 }
const DM_KNOBS = { x0: -0.04, pitch: 0.036, zs: [-0.098, -0.05] }
const DM_TOP = [0, 0, 512, 266]
let DM_SWATCH = null

const TEX = lazyRecord({
  controller: () =>
    canvasTexture(1024, 768, (ctx) => {
      const [, , w, h] = CTRL_PANEL
      const at = ctrlPx
      const m = (metres) => metres * ctrlScale
      ctx.fillStyle = '#1c1e22'
      ctx.fillRect(0, 0, w, h)
      // The two deck plates and the mixer strip between them.
      ctx.fillStyle = '#25282d'
      for (const side of [-1, 1]) {
        const [x] = at(side * DECK_X - 0.135, 0)
        ctx.fillRect(x, m(0.012), m(0.27), h - m(0.024))
      }
      ctx.strokeStyle = '#3a3e45'
      ctx.lineWidth = 3
      ctx.strokeRect(...at(-0.1, -0.188), m(0.2), m(0.376))
      // Under the pads: dark wells; under the jogs: a grey ring that shows round the rim.
      for (const side of [-1, 1]) {
        ctx.fillStyle = '#0e0f12'
        const [px, py] = at(side * DECK_X + (side > 0 ? -0.055 : -0.09), PADS.rows[0] - 0.022)
        ctx.fillRect(px, py, m(0.145), m(0.082))
        ctx.fillStyle = '#4a4e56'
        circle(ctx, ...at(side * DECK_X, JOG.z), m(JOG.r + 0.006))
        // Pitch fader slot and its scale.
        const slotX = side * PITCH.x
        ctx.fillStyle = '#060607'
        ctx.fillRect(
          at(slotX, 0)[0] - m(0.003),
          at(0, PITCH.from)[1],
          m(0.006),
          m(PITCH.to - PITCH.from)
        )
        ctx.fillStyle = 'rgba(220, 222, 226, 0.5)'
        for (let i = 0; i <= 8; i++)
          ctx.fillRect(
            at(slotX, 0)[0] - m(0.012),
            at(0, PITCH.from + ((PITCH.to - PITCH.from) * i) / 8)[1],
            m(0.006),
            2
          )
        for (const x of FX.cols) knobRing(ctx, ...at(side * (DECK_X + x), FX.z), m(0.009))
        // Cue and play: their lit rings.
        TRANSPORT.rows.forEach((z, i) => {
          ctx.fillStyle = i ? '#22c55e' : '#f59e0b'
          circle(ctx, ...at(side * (DECK_X + TRANSPORT.x), z), m(0.014))
        })
      }
      // The mixer: knob rings per channel, fader slots, the crossfader, the level meters.
      for (const x of MIXER.channels) {
        for (const z of MIXER.knobs) knobRing(ctx, ...at(x, z), m(0.009))
        ctx.fillStyle = '#060607'
        ctx.fillRect(
          at(x, 0)[0] - m(0.003),
          at(0, MIXER.fader[0])[1],
          m(0.006),
          m(MIXER.fader[1] - MIXER.fader[0])
        )
        ctx.fillStyle = '#d9dce1'
        ctx.fillRect(at(x, 0)[0] - m(0.012), at(0, 0.03)[1], m(0.024), m(0.006))
      }
      ctx.fillStyle = '#060607'
      ctx.fillRect(at(-0.05, 0)[0], at(0, MIXER.cross)[1] - m(0.003), m(0.1), m(0.006))
      for (const side of [-1, 1]) {
        for (let led = 0; led < 9; led++) {
          ctx.fillStyle = led < 1 ? '#ef4444' : led < 3 ? '#f59e0b' : '#22c55e'
          ctx.fillRect(
            at(side * 0.012, 0)[0] - m(0.003),
            at(0, -0.035 + led * 0.008)[1],
            m(0.006),
            m(0.005)
          )
        }
      }
      knobRing(ctx, ...at(0, -0.16), m(0.009))
      knobRing(ctx, ...at(0, -0.1), m(0.014))
      // The jog's printed top: a grip ring, the platter, a ring of markers, the centre display.
      const [jx, jy, jw] = CTRL_JOG
      const cx = jx + jw / 2
      const cy = jy + jw / 2
      ctx.fillStyle = '#3a3d43'
      circle(ctx, cx, cy, jw / 2)
      ctx.fillStyle = '#15171a'
      circle(ctx, cx, cy, jw * 0.42)
      ctx.fillStyle = 'rgba(225, 228, 232, 0.55)'
      for (let i = 0; i < 24; i++)
        circle(
          ctx,
          cx + Math.cos((i / 24) * Math.PI * 2) * jw * 0.37,
          cy + Math.sin((i / 24) * Math.PI * 2) * jw * 0.37,
          2.2
        )
      ctx.fillStyle = '#2c2f35'
      circle(ctx, cx, cy, jw * 0.17)
      ctx.strokeStyle = '#60a5fa'
      ctx.lineWidth = 4
      ctx.beginPath()
      ctx.arc(cx, cy, jw * 0.15, -Math.PI / 2, Math.PI * 0.9)
      ctx.stroke()
      ctx.fillStyle = '#f4f4f5'
      ctx.fillRect(cx - 2, cy - jw * 0.17, 4, jw * 0.08)
      CTRL_SWATCH = paintSwatches(ctx, 220, 600, {
        red: PAD_COLOURS[0],
        orange: PAD_COLOURS[1],
        green: PAD_COLOURS[2],
        blue: PAD_COLOURS[3],
        cue: '#f59e0b',
        play: '#22c55e',
        cap: '#c9ccd1',
        button: '#2a2d33'
      })
    }),

  sampler: () =>
    canvasTexture(512, 512, (ctx) => {
      const [, , w, h] = SAMPLER_TOP
      const tw = SAMPLER.w - 0.01
      const td = SAMPLER.d - 0.01
      const at = (x, z) => [(x / tw + 0.5) * w, (z / td + 0.5) * h]
      const m = (metres) => (metres / tw) * w
      ctx.fillStyle = '#2b2d32'
      ctx.fillRect(0, 0, w, h)
      ctx.strokeStyle = '#43464e'
      ctx.lineWidth = 3
      ctx.strokeRect(6, 6, w - 12, h - 12)
      // The screen's bezel, the pad well, the knob rings, the data wheel's ring.
      const { x: sx, z: sz, w: sw, d: sd } = SAMPLER_SCREEN
      ctx.fillStyle = '#0b0c0e'
      ctx.fillRect(...at(sx - sw / 2 - 0.008, sz - sd / 2 - 0.008), m(sw + 0.016), m(sd + 0.016))
      ctx.fillStyle = '#141519'
      ctx.fillRect(...at(0.0, -0.03), m(0.166), m(0.17))
      for (const x of SAMPLER_KNOBS.xs)
        for (const z of SAMPLER_KNOBS.zs) knobRing(ctx, ...at(x, z), m(0.01))
      knobRing(ctx, ...at(0.012, -0.105), m(0.019))
      // The buttons, near the player's left hand: a grid, two of them lit.
      for (let c = 0; c < 4; c++) {
        for (let r = 0; r < 3; r++) {
          ctx.fillStyle =
            c === 0 && r === 2 ? '#ef4444' : c === 1 && r === 2 ? '#22c55e' : '#3d4048'
          ctx.fillRect(...at(-0.155 + c * 0.034, 0.03 + r * 0.032), m(0.024), m(0.016))
        }
      }
      SAMPLER_SWATCH = paintSwatches(
        ctx,
        8,
        470,
        {
          red: '#ef4444',
          orange: '#f97316',
          yellow: '#eab308',
          blue: '#3b82f6',
          purple: '#a855f7',
          dim: '#4a4d55'
        },
        24
      )
    }),

  samplerScreen: () =>
    canvasTexture(256, 160, (ctx, w, h) => {
      ctx.fillStyle = '#0d1720'
      ctx.fillRect(0, 0, w, h)
      ctx.fillStyle = '#5eead4'
      for (let x = 8; x < w - 8; x += 2) {
        const amplitude = Math.abs(Math.sin(x * 0.11) * Math.sin(x * 0.023)) * 38 + 3
        ctx.fillRect(x, 62 - amplitude, 1.5, amplitude * 2)
      }
      ctx.fillStyle = '#f8fafc'
      ctx.fillRect(96, 14, 2, 96)
      ctx.fillStyle = '#1e3a4a'
      for (let i = 0; i < 4; i++) ctx.fillRect(10 + i * 61, 122, 52, 26)
    }),

  drumMachine: () =>
    canvasTexture(512, 512, (ctx) => {
      const [, , w, h] = DM_TOP
      const tw = DRUM_MACHINE.w - 0.02
      const td = DRUM_MACHINE.d - 0.02
      const at = (x, z) => [(x / tw + 0.5) * w, (z / td + 0.5) * h]
      const m = (metres) => (metres / tw) * w
      ctx.fillStyle = '#d6d9dd'
      ctx.fillRect(0, 0, w, h)
      // Printed lines: a band behind the steps, the voice columns above the knobs.
      ctx.fillStyle = '#2d3036'
      ctx.fillRect(0, at(0, STEPS.z - 0.025)[1], w, m(0.05))
      ctx.fillStyle = 'rgba(45, 48, 54, 0.35)'
      for (let i = 0; i <= 8; i++)
        ctx.fillRect(
          at(DM_KNOBS.x0 - DM_KNOBS.pitch / 2 + i * DM_KNOBS.pitch, 0)[0] - 1,
          at(0, -0.125)[1],
          2,
          m(0.1)
        )
      // A step's LED over each step button, every fourth one lit.
      for (let i = 0; i < 16; i++) {
        ctx.fillStyle = i % 4 === 0 ? '#ef4444' : '#5a1f1f'
        circle(ctx, ...at(STEPS.x0 + i * STEPS.pitch, STEPS.z - 0.019), m(0.0028))
      }
      // The display and the tempo ring, far left.
      ctx.fillStyle = '#1b1f24'
      ctx.fillRect(...at(-0.24, -0.124), m(0.1), m(0.045))
      ctx.fillStyle = '#f97316'
      for (let i = 0; i < 3; i++) ctx.fillRect(...at(-0.232 + i * 0.03, -0.116), m(0.022), m(0.03))
      knobRing(ctx, ...at(-0.1, -0.1), m(0.018))
      for (let i = 0; i < 16; i++)
        knobRing(ctx, ...at(DM_KNOBS.x0 + (i % 8) * DM_KNOBS.pitch, DM_KNOBS.zs[i >> 3]), m(0.01))
      // Small mode buttons between the pads and the knobs.
      ctx.fillStyle = '#9da2aa'
      for (let i = 0; i < 8; i++) ctx.fillRect(...at(-0.05 + i * 0.036, -0.012), m(0.02), m(0.01))
      DM_SWATCH = paintSwatches(
        ctx,
        8,
        300,
        { orange: '#e8772e', cream: '#ece7db', pad: '#3a3d43', cap: '#24262b' },
        24
      )
    })
})

const M = lazyRecord({
  controllerTop: () => std('#ffffff', 0.5, 0.1, { map: TEX.controller }),
  samplerTop: () => std('#ffffff', 0.55, 0.05, { map: TEX.sampler }),
  samplerScreen: () => new THREE.MeshBasicMaterial({ map: TEX.samplerScreen }),
  drumMachineTop: () => std('#ffffff', 0.5, 0.05, { map: TEX.drumMachine }),
  drumMachineBody: () => std('#bfc3c9', 0.42, 0.35)
})

/** A laptop on an aluminium riser, its screen toward the DJ. */
function laptopOnStand(parent, x, y, z) {
  const stand = new THREE.Group()
  stand.position.set(x, y, z)
  parent.add(stand)
  // Two side plates whose top edges rise away from the DJ, and the shelf laid along them.
  const [front, back] = [
    [0.085, 0.07],
    [-0.085, 0.13]
  ]
  for (const side of [-1, 1])
    add(
      stand,
      profileX([[front[0], 0], front, back, [back[0], 0]], 0.008),
      MAT.silver,
      side * 0.12,
      0,
      0
    )
  const slope = Math.atan2(back[1] - front[1], front[0] - back[0])
  const deck = new THREE.Group()
  deck.position.set(0, (front[1] + back[1]) / 2 + 0.003, 0)
  deck.rotation.x = slope
  stand.add(deck)
  add(deck, boxG(0.25, 0.006, 0.19), MAT.silver, 0, 0, 0)
  // The screen leans back a little from upright, whatever the shelf's tilt.
  laptop(deck, 0, 0.011, 0.01, -slope - 0.25)
}

/** The controller on the table top at height `top`, centred on (0, z): body, printed top, jogs, pads, caps. */
function djController(parent, top, z) {
  const unit = new THREE.Group()
  unit.position.set(0, top, z)
  parent.add(unit)
  add(unit, rboxG(CTRL.w, CTRL.h, CTRL.d, 0.012), MAT.panel, 0, CTRL.h / 2, 0)
  const face = CTRL.h + 0.0005
  add(
    unit,
    planeIn(CTRL.w - 0.012, CTRL.d - 0.012, TEX.controller, CTRL_PANEL),
    M.controllerTop,
    0,
    face,
    0,
    -Math.PI / 2
  )
  const tex = TEX.controller
  const coloured = (geometry, name) => swatch(geometry, tex, CTRL_SWATCH[name])
  for (const side of [-1, 1]) {
    const deckX = side * DECK_X
    add(unit, cylG(JOG.r, JOG.r, 0.02, 32), MAT.silver, deckX, face + 0.01, JOG.z)
    add(
      unit,
      remapUv(new THREE.CircleGeometry(JOG.r - 0.004, 32), tex, CTRL_JOG),
      M.controllerTop,
      deckX,
      face + 0.0205,
      JOG.z,
      -Math.PI / 2
    )
    // Pads in two rows of four, a colour per column; cue and play beside them, toward the mixer.
    PADS.cols.forEach((col, c) => {
      for (const row of PADS.rows) {
        add(
          unit,
          coloured(boxG(PADS.size, 0.008, PADS.size), ['red', 'orange', 'green', 'blue'][c]),
          M.controllerTop,
          deckX + side * col,
          face + 0.004,
          row
        )
      }
    })
    TRANSPORT.rows.forEach((row, i) => {
      add(
        unit,
        coloured(cylG(0.011, 0.011, 0.008, 16), i ? 'play' : 'cue'),
        M.controllerTop,
        deckX + side * TRANSPORT.x,
        face + 0.004,
        row
      )
    })
    add(
      unit,
      coloured(boxG(0.022, 0.012, 0.012), 'cap'),
      M.controllerTop,
      side * PITCH.x,
      face + 0.006,
      -0.03
    )
    for (const x of FX.cols)
      add(unit, cylG(0.0065, 0.0075, 0.012, 12), MAT.silver, deckX + side * x, face + 0.006, FX.z)
  }
  for (const x of MIXER.channels) {
    for (const z of MIXER.knobs)
      add(unit, cylG(0.0065, 0.0075, 0.012, 12), MAT.silver, x, face + 0.006, z)
    add(
      unit,
      coloured(boxG(0.024, 0.012, 0.012), 'cap'),
      M.controllerTop,
      x,
      face + 0.006,
      x < 0 ? 0.11 : 0.12
    )
  }
  add(
    unit,
    coloured(boxG(0.012, 0.012, 0.024), 'cap'),
    M.controllerTop,
    0.004,
    face + 0.006,
    MIXER.cross
  )
  add(unit, cylG(0.0065, 0.0075, 0.012, 12), MAT.silver, 0, face + 0.006, -0.16)
  add(unit, cylG(0.012, 0.013, 0.016, 16), MAT.silver, 0, face + 0.008, -0.1)
}

/**
 * « Contrôleur DJ »: an all-in-one controller with two jogs and its laptop on a riser, on a folding
 * table, or without the table (#1539).
 */
function buildDjController(root, { variant = null }) {
  const model = new THREE.Group()
  root.add(model)
  const inner = facingUpstage(model)
  const top = isOnStand(VARIANTS.dj_controller, variant) ? 0.92 : 0
  if (top) foldingTable(inner, 1.2, 0.62, top)
  djController(inner, top, 0.07)
  // The laptop sits behind the controller, off to the DJ's right, leaving the jogs in view from the audience.
  laptopOnStand(inner, 0.2, top, -0.22)
  centreFootprint(model)
}

/**
 * « Sampler à pads »: a pad sampler, 4 x 4 pads, screen and knobs, on a tilting stand at waist height,
 * or alone (#1539).
 */
function buildSampler(root, { variant = null }) {
  const model = new THREE.Group()
  root.add(model)
  const inner = facingUpstage(model)
  if (isOnStand(VARIANTS.sampler, variant)) sampler(samplerStand(inner), 0.006)
  else sampler(inner, 0)
  centreFootprint(model)
}

/** The sampler's stand, and the tray that carries it, returned. */
function samplerStand(inner) {
  // The stand: tripod, a column with its height clamp, a tilting head and a tray with lips.
  tripod(inner, 0, 0, 0.3, 0.27, MAT.plastic, 0.011)
  add(inner, cylG(0.03, 0.03, 0.05, 14), MAT.plastic, 0, 0.3, 0)
  tube(inner, [0, 0.3, 0], [0, 0.64, 0], 0.017, MAT.plastic, 12)
  add(inner, cylG(0.026, 0.026, 0.045, 14), MAT.plastic, 0, 0.64, 0)
  tube(inner, [0, 0.64, 0], [0.055, 0.64, 0], 0.007, MAT.plastic)
  add(inner, cylG(0.014, 0.014, 0.016, 12), MAT.plastic, 0.06, 0.64, 0, 0, 0, Math.PI / 2)
  tube(inner, [0, 0.64, 0], [0, 0.875, 0], 0.012, MAT.steel, 12)
  add(inner, boxG(0.05, 0.04, 0.05), MAT.plastic, 0, 0.885, 0)
  const tray = new THREE.Group()
  tray.position.set(0, 0.91, 0)
  tray.rotation.x = 0.12
  inner.add(tray)
  add(tray, boxG(0.4, 0.012, 0.35), MAT.plastic, 0, 0, 0)
  add(tray, boxG(0.4, 0.03, 0.012), MAT.plastic, 0, 0.012, 0.175)
  for (const side of [-1, 1]) add(tray, boxG(0.012, 0.022, 0.35), MAT.plastic, side * 0.2, 0.008, 0)

  return tray
}

/** The sampler on what carries it, its underside at `y`. */
function sampler(parent, y) {
  // The sampler: a wedge, thicker at the back; its top tilts toward the player and carries everything.
  const { w, d, front, back } = SAMPLER
  add(
    parent,
    profileX(
      [
        [d / 2, 0],
        [d / 2, front],
        [-d / 2, back],
        [-d / 2, 0]
      ],
      w
    ),
    MAT.panel,
    0,
    y,
    0
  )
  const slope = Math.atan2(back - front, d)
  const deck = new THREE.Group()
  deck.position.set(0, y + (front + back) / 2, 0)
  deck.rotation.x = slope
  parent.add(deck)
  const tex = TEX.sampler
  add(
    deck,
    planeIn(w - 0.01, d / Math.cos(slope) - 0.01, tex, SAMPLER_TOP),
    M.samplerTop,
    0,
    0.0005,
    0,
    -Math.PI / 2
  )
  const lit = [
    'red',
    'dim',
    'dim',
    'orange',
    'dim',
    'yellow',
    'dim',
    'dim',
    'blue',
    'dim',
    'purple',
    'dim',
    'dim',
    'dim',
    'red',
    'blue'
  ]
  SAMPLER_PADS.zs.forEach((z, row) => {
    SAMPLER_PADS.xs.forEach((x, col) => {
      const colour = lit[row * 4 + col]
      add(
        deck,
        swatch(
          rboxG(SAMPLER_PADS.size, 0.01, SAMPLER_PADS.size, 0.003),
          tex,
          SAMPLER_SWATCH[colour]
        ),
        M.samplerTop,
        x,
        0.004,
        z
      )
    })
  })
  for (const x of SAMPLER_KNOBS.xs)
    for (const z of SAMPLER_KNOBS.zs)
      add(deck, cylG(0.0085, 0.0095, 0.013, 12), MAT.steel, x, 0.0065, z)
  add(deck, cylG(0.017, 0.019, 0.016, 20), MAT.steel, 0.012, 0.008, -0.105)
  const { x: sx, z: sz, w: sw, d: sd } = SAMPLER_SCREEN
  add(deck, new THREE.PlaneGeometry(sw, sd), M.samplerScreen, sx, 0.0015, sz, -Math.PI / 2)
}

/** A small square table: a maple top on four black legs with stretchers. */
function sideTable(parent, width, depth, top) {
  add(parent, boxG(width, 0.03, depth), MAT.maple, 0, top - 0.015, 0)
  const hx = width / 2 - 0.035
  const hz = depth / 2 - 0.035
  for (const x of [-hx, hx])
    for (const z of [-hz, hz])
      add(parent, boxG(0.035, top - 0.03, 0.035), MAT.plastic, x, (top - 0.03) / 2, z)
  // Aprons under the top on all four sides, stretchers low down on three.
  for (const z of [-hz, hz])
    add(parent, boxG(width - 0.07, 0.06, 0.02), MAT.plastic, 0, top - 0.06, z)
  for (const x of [-hx, hx]) {
    add(parent, boxG(0.02, 0.06, depth - 0.07), MAT.plastic, x, top - 0.06, 0)
    add(parent, boxG(0.022, 0.03, depth - 0.07), MAT.plastic, x, 0.16, 0)
  }
  add(parent, boxG(width - 0.07, 0.03, 0.022), MAT.plastic, 0, 0.16, -hz)
}

/**
 * « Boîte à rythmes »: a drum machine, a row of 16 step buttons, pads and knobs, on a small table, or
 * alone (#1539).
 */
function buildDrumMachine(root, { variant = null }) {
  const model = new THREE.Group()
  root.add(model)
  const inner = facingUpstage(model)
  const top = isOnStand(VARIANTS.drum_machine, variant) ? 0.9 : 0
  if (top) sideTable(inner, 0.66, 0.46, top)
  drumMachine(inner, top)
  centreFootprint(model)
}

/** The drum machine on the top at height `top`. */
function drumMachine(parent, top) {
  const { w, d, h } = DRUM_MACHINE
  add(parent, rboxG(w, h, d, 0.01), M.drumMachineBody, 0, top + h / 2, 0.02)
  const unit = new THREE.Group()
  unit.position.set(0, top + h + 0.0005, 0.02)
  parent.add(unit)
  const tex = TEX.drumMachine
  add(unit, planeIn(w - 0.02, d - 0.02, tex, DM_TOP), M.drumMachineTop, 0, 0, 0, -Math.PI / 2)
  // Sixteen steps in four groups of four, the groups in alternating colours.
  for (let i = 0; i < 16; i++) {
    const colour = Math.floor(i / 4) % 2 ? 'cream' : 'orange'
    add(
      unit,
      swatch(boxG(0.023, 0.01, 0.017), tex, DM_SWATCH[colour]),
      M.drumMachineTop,
      STEPS.x0 + i * STEPS.pitch,
      0.004,
      STEPS.z
    )
  }
  for (const x of DM_PADS.xs)
    for (const z of DM_PADS.zs)
      add(
        unit,
        swatch(rboxG(DM_PADS.size, 0.01, DM_PADS.size, 0.004), tex, DM_SWATCH.pad),
        M.drumMachineTop,
        x,
        0.004,
        z
      )
  for (let i = 0; i < 16; i++) {
    add(
      unit,
      swatch(cylG(0.0085, 0.0095, 0.014, 12), tex, DM_SWATCH.cap),
      M.drumMachineTop,
      DM_KNOBS.x0 + (i % 8) * DM_KNOBS.pitch,
      0.007,
      DM_KNOBS.zs[i >> 3]
    )
  }
  add(
    unit,
    swatch(cylG(0.015, 0.017, 0.018, 18), tex, DM_SWATCH.cap),
    M.drumMachineTop,
    -0.1,
    0.009,
    -0.1
  )
}

function buildDjDecks(root) {
  const inner = facingUpstage(root)
  const top = 0.95
  add(inner, boxG(1.4, 0.03, 0.7), MAT.plastic, 0, top - 0.015, 0)
  for (const x of [-0.65, 0.65]) {
    for (const z of [-0.3, 0.3])
      add(inner, boxG(0.04, top - 0.03, 0.04), MAT.steel, x, (top - 0.03) / 2, z)
    tube(inner, [x, 0.12, -0.3], [x, 0.12, 0.3], 0.012, MAT.steel)
  }
  // The facade on the audience side: a black scrim in a steel frame, dark so the silver decks stand out.
  const facade = top - 0.03
  add(inner, boxG(1.35, facade - 0.05, 0.008), MAT.plastic, 0, facade / 2, -0.34)
  for (const y of [0.0125, facade - 0.0125])
    add(inner, boxG(1.4, 0.025, 0.025), MAT.steel, 0, y, -0.34)
  for (const x of [-0.6875, 0.6875])
    add(inner, boxG(0.025, facade, 0.025), MAT.steel, x, facade / 2, -0.34)

  for (const x of [-0.41, 0.41]) turntable(inner, x, top, 0.12)
  djMixer(inner, 0, top, 0.12)
}

/** A four-channel mixer: its printed panel, with knob and fader caps standing proud for the plan. */
function djMixer(parent, x, y, z) {
  add(parent, rboxG(0.32, 0.1, 0.36, 0.01), MAT.plastic, x, y + 0.05, z)
  const top = y + 0.1
  add(parent, new THREE.PlaneGeometry(0.3, 0.34), MAT.djMixer, x, top + 0.0005, z, -Math.PI / 2)
  // A pixel of the 320 x 360 panel texture, in metres on the mixer's top.
  const at = (px, py) => [x + (px / 320 - 0.5) * 0.3, z + (py / 360 - 0.5) * 0.34]
  const cap = (geometry, px, py) =>
    add(parent, geometry, MAT.silver, at(px, py)[0], top + 0.006, at(px, py)[1])
  for (let c = 0; c < 4; c++) {
    for (const py of [34, 74, 106, 138, 174]) cap(cylG(0.0062, 0.0068, 0.012, 16), 40 + c * 58, py)
    cap(boxG(0.019, 0.012, 0.013), 40 + c * 58, 243 + ((c * 29) % 40))
  }
  for (const py of [228, 270]) cap(cylG(0.0062, 0.0068, 0.012, 16), 284, py)
  cap(boxG(0.013, 0.012, 0.019), 145, 332)
}

/** A direct-drive deck on its feet: plinth, platter, slipmat, record, tonearm, pitch fader. */
function turntable(parent, x, y, z) {
  const deck = new THREE.Group()
  deck.position.set(x, y, z)
  parent.add(deck)
  for (const [fx, fz] of [
    [-0.19, -0.14],
    [0.19, -0.14],
    [-0.19, 0.14],
    [0.19, 0.14]
  ]) {
    add(deck, cylG(0.032, 0.03, 0.022, 16), MAT.plastic, fx, 0.011, fz)
  }
  const plinth = 0.022 + 0.095
  add(deck, rboxG(0.453, 0.095, 0.36, 0.008), MAT.silver, 0, 0.022 + 0.0475, 0)
  const px = -0.045
  const pz = -0.01
  add(deck, cylG(0.166, 0.166, 0.022, 48), MAT.chrome, px, plinth + 0.011, pz)
  add(deck, cylG(0.152, 0.152, 0.003, 48), MAT.plastic, px, plinth + 0.0235, pz)
  const recordY = plinth + 0.0265
  add(
    deck,
    new THREE.RingGeometry(0.0035, 0.1515, 64, 1),
    MAT.record,
    px,
    recordY,
    pz,
    -Math.PI / 2
  )
  // The label again, raised a hair: its edge is the ring the plan draws inside the record.
  const label = new THREE.RingGeometry(0.0035, 0.05, 40, 1)
  const uv = label.attributes.uv
  for (let i = 0; i < uv.count; i++)
    uv.setXY(i, 0.5 + (uv.getX(i) - 0.5) * 0.33, 0.5 + (uv.getY(i) - 0.5) * 0.33)
  add(deck, label, MAT.record, px, recordY + 0.0003, pz, -Math.PI / 2)
  add(deck, cylG(0.0035, 0.0035, 0.018, 8), MAT.chrome, px, recordY + 0.005, pz)

  // Tonearm: base at the right rear, the arm across to the record's outer grooves.
  const pivot = [0.165, plinth, -0.1]
  add(deck, cylG(0.034, 0.036, 0.012, 24), MAT.plastic, pivot[0], plinth + 0.006, pivot[2])
  add(deck, cylG(0.014, 0.016, 0.04, 16), MAT.chrome, pivot[0], plinth + 0.03, pivot[2])
  const armY = plinth + 0.048
  const arm = new THREE.CatmullRomCurve3([
    new THREE.Vector3(pivot[0], armY, pivot[2]),
    new THREE.Vector3(pivot[0] - 0.01, armY - 0.002, pivot[2] + 0.07),
    new THREE.Vector3(pivot[0] - 0.05, armY - 0.008, pivot[2] + 0.16),
    new THREE.Vector3(pivot[0] - 0.105, armY - 0.016, pivot[2] + 0.205)
  ])
  add(deck, new THREE.TubeGeometry(arm, 20, 0.0042, 8), MAT.chrome)
  tube(
    deck,
    [pivot[0], armY, pivot[2]],
    [pivot[0] + 0.008, armY, pivot[2] - 0.05],
    0.004,
    MAT.chrome
  )
  add(
    deck,
    cylG(0.018, 0.018, 0.036, 16),
    MAT.plastic,
    pivot[0] + 0.01,
    armY,
    pivot[2] - 0.064,
    Math.PI / 2
  )
  const shell = add(
    deck,
    boxG(0.018, 0.006, 0.05),
    MAT.plastic,
    pivot[0] - 0.116,
    armY - 0.018,
    pivot[2] + 0.222
  )
  shell.rotation.y = 0.55
  add(
    deck,
    boxG(0.014, 0.012, 0.022),
    MAT.chrome,
    pivot[0] - 0.118,
    recordY + 0.007,
    pivot[2] + 0.228
  )
  add(deck, cylG(0.004, 0.004, 0.03, 8), MAT.plastic, 0.2, plinth + 0.015, 0.02)

  // Pitch fader at the right front; start-stop, speed buttons and the target light at the left front.
  add(
    deck,
    new THREE.PlaneGeometry(0.012, 0.12),
    MAT.plastic,
    0.19,
    plinth + 0.0008,
    0.085,
    -Math.PI / 2
  )
  add(deck, boxG(0.024, 0.012, 0.014), MAT.plastic, 0.19, plinth + 0.006, 0.09)
  add(deck, boxG(0.05, 0.008, 0.034), MAT.plastic, -0.185, plinth + 0.004, 0.145)
  for (const bx of [-0.125, -0.095])
    add(deck, boxG(0.022, 0.006, 0.012), MAT.plastic, bx, plinth + 0.003, 0.168)
  add(deck, cylG(0.006, 0.006, 0.03, 10), MAT.ledRed, -0.205, plinth + 0.015, 0.09)
}

/** None of this family's models takes the element's colour. */
export const COLOURED = []

export const BUILDERS = {
  dj_decks: buildDjDecks,
  dj_controller: buildDjController,
  sampler: buildSampler,
  drum_machine: buildDrumMachine
}
