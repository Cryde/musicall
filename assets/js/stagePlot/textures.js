// Textures, drawn on canvases so nothing is downloaded. Each is drawn the first time a material
// asks for it, so the models can be imported where there is no canvas, as in `node --test`.
import * as THREE from 'three'
import { lazyRecord } from './lazyRecord.js'
import { electricGuitarOutline, violinOutline } from './outlines.js'

export function canvasTexture(width, height, draw, { repeat = null } = {}) {
  const canvas = document.createElement('canvas')
  canvas.width = width
  canvas.height = height
  draw(canvas.getContext('2d'), width, height)
  const texture = new THREE.CanvasTexture(canvas)
  texture.colorSpace = THREE.SRGBColorSpace
  texture.anisotropy = 4
  if (repeat) {
    texture.wrapS = THREE.RepeatWrapping
    texture.wrapT = THREE.RepeatWrapping
    texture.repeat.set(repeat[0], repeat[1])
  }
  return texture
}

export function circle(ctx, x, y, r) {
  ctx.beginPath()
  ctx.arc(x, y, r, 0, Math.PI * 2)
  ctx.fill()
}

/** A knob painted on a panel: its dark cap of radius r and a scale of eleven ticks round it. */
export function knobRing(ctx, x, y, r) {
  ctx.fillStyle = '#0b0c0e'
  circle(ctx, x, y, r)
  ctx.strokeStyle = 'rgba(230, 232, 236, 0.45)'
  ctx.lineWidth = 1.5
  for (let i = 0; i <= 10; i++) {
    const angle = Math.PI * 0.75 + (i / 10) * Math.PI * 1.5
    ctx.beginPath()
    ctx.moveTo(x + Math.cos(angle) * (r + 2), y + Math.sin(angle) * (r + 2))
    ctx.lineTo(x + Math.cos(angle) * (r + 5), y + Math.sin(angle) * (r + 5))
    ctx.stroke()
  }
}

/** A perforated metal grille over its speakers, painted for one baffle: cones and horns in metres from its centre. */
export function speakerGrille(width, height, { metal, cones, horns = [], px = 512 }) {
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

/** What fills each rack unit (#1539), by kind: its height in units and how its face is painted. */
const RACK_UNITS = {
  xlr: { units: 2, draw: xlrRows },
  screen: { units: 1, draw: rackScreen },
  display: { units: 1, draw: rackDisplay },
  vents: { units: 2, draw: rackVents },
  blank: { units: 1, draw: () => {} },
  power: { units: 2, draw: rackPower }
}

function xlrRows(ctx, top, height) {
  ctx.fillStyle = '#0b0c0f'
  for (let r = 0; r < 2; r++)
    for (let i = 0; i < 12; i++) circle(ctx, 60 + i * 34, top + height * (r ? 0.7 : 0.3), 10)
}

function rackScreen(ctx, top, height) {
  ctx.fillStyle = '#4cc2ff'
  ctx.fillRect(40, top + height * 0.3, 90, height * 0.4)
  ctx.fillStyle = '#22c55e'
  for (let i = 0; i < 8; i++) circle(ctx, 180 + i * 30, top + height / 2, 4)
}

function rackDisplay(ctx, top, height) {
  ctx.fillStyle = '#0ea5e9'
  ctx.fillRect(40, top + height * 0.28, 120, height * 0.44)
  ctx.fillStyle = '#d8dbe0'
  for (let i = 0; i < 3; i++) circle(ctx, 220 + i * 40, top + height / 2, 8)
}

function rackVents(ctx, top, height) {
  ctx.fillStyle = '#1a1b20'
  for (let i = 0; i < 26; i++) ctx.fillRect(40 + i * 16, top + 10, 8, height - 20)
}

function rackPower(ctx, top, height) {
  ctx.fillStyle = '#f59e0b'
  ctx.fillRect(40, top + height * 0.4, 30, height * 0.2)
  ctx.fillStyle = '#0b0c0f'
  for (let i = 0; i < 8; i++) ctx.fillRect(110 + i * 44, top + height * 0.3, 30, height * 0.4)
}

/** The face of a rack filled from the top with the kinds of `layout`, `height` pixels tall. */
export function rackFace(layout, height) {
  const units = layout.reduce((sum, kind) => sum + RACK_UNITS[kind].units, 0)

  return canvasTexture(512, height, (ctx, w, h) => {
    ctx.fillStyle = '#141519'
    ctx.fillRect(0, 0, w, h)
    const unit = h / units
    let row = 0
    for (const kind of layout) {
      const { units: size, draw } = RACK_UNITS[kind]
      ctx.fillStyle = '#26282e'
      ctx.fillRect(8, row * unit + 2, w - 16, size * unit - 4)
      ctx.fillStyle = '#56595f'
      circle(ctx, 18, row * unit + unit / 2, 4)
      circle(ctx, w - 18, row * unit + unit / 2, 4)
      draw(ctx, row * unit, size * unit)
      row += size
    }
  })
}

export const TEXTURES = lazyRecord({
  // A drum's wood shell, a CylinderGeometry: u runs round the shell, v along its depth.
  woodShell: () =>
    canvasTexture(512, 128, (ctx, w, h) => {
      ctx.fillStyle = '#c58a49'
      ctx.fillRect(0, 0, w, h)
      for (let i = 0; i < 14; i++) {
        ctx.fillStyle = i % 2 ? 'rgba(255, 214, 150, 0.16)' : 'rgba(120, 62, 18, 0.12)'
        ctx.fillRect((i * 97) % w, 0, 12 + ((i * 29) % 30), h)
      }
      woodGrain(ctx, w, h, 'rgba(96, 48, 14, 0.26)', 110)
    }),
  grilleCloth: () =>
    canvasTexture(
      128,
      128,
      (ctx, w, h) => {
        ctx.fillStyle = '#2a2b2f'
        ctx.fillRect(0, 0, w, h)
        ctx.strokeStyle = 'rgba(255, 255, 255, 0.07)'
        for (let i = -h; i < w; i += 6) {
          ctx.beginPath()
          ctx.moveTo(i, 0)
          ctx.lineTo(i + h, h)
          ctx.stroke()
          ctx.beginPath()
          ctx.moveTo(i + h, 0)
          ctx.lineTo(i, h)
          ctx.stroke()
        }
      },
      { repeat: [4, 4] }
    ),

  grilleMetal: () =>
    canvasTexture(
      128,
      128,
      (ctx, w, h) => {
        ctx.fillStyle = '#3b3e44'
        ctx.fillRect(0, 0, w, h)
        ctx.fillStyle = '#141518'
        for (let y = 4, row = 0; y < h; y += 8, row++) {
          for (let x = row % 2 ? 8 : 4; x < w; x += 8) circle(ctx, x, y, 2.6)
        }
      },
      { repeat: [5, 8] }
    ),

  keys: () =>
    canvasTexture(1040, 200, (ctx, w, h) => {
      const whites = 52
      const keyWidth = w / whites
      ctx.fillStyle = '#f6f6f2'
      ctx.fillRect(0, 0, w, h)
      ctx.fillStyle = '#c4c4be'
      for (let i = 1; i < whites; i++) ctx.fillRect(i * keyWidth - 1, 0, 2, h)
      ctx.fillStyle = '#141416'
      for (let i = 0; i < whites - 1; i++) {
        if ([0, 1, 3, 4, 5].includes(i % 7))
          ctx.fillRect((i + 1) * keyWidth - keyWidth * 0.3, 0, keyWidth * 0.6, h * 0.62)
      }
    }),

  desk: () =>
    canvasTexture(1024, 560, (ctx, w, h) => {
      ctx.fillStyle = '#1d2026'
      ctx.fillRect(0, 0, w, h)
      const strips = 24
      const scribble = ['#2563eb', '#16a34a', '#ca8a04', '#dc2626', '#7c3aed', '#0891b2']
      for (let s = 0; s < strips; s++) {
        const x = 28 + s * 36
        const knobs = ['#d8dbe0', '#d8dbe0', '#5b87ae', '#5b87ae', '#ea580c', '#d8dbe0']
        knobs.forEach((colour, k) => {
          ctx.fillStyle = colour
          circle(ctx, x, 30 + k * 34, 8)
        })
        ctx.fillStyle = scribble[Math.floor(s / 4) % scribble.length]
        ctx.fillRect(x - 15, 240, 30, 14)
        ctx.fillStyle = '#3b3f46'
        ctx.fillRect(x - 12, 264, 24, 14)
        ctx.fillRect(x - 12, 284, 24, 14)
        ctx.fillStyle = '#0b0c0f'
        ctx.fillRect(x - 2, 316, 4, 214)
        ctx.fillStyle = '#e5e7eb'
        ctx.fillRect(x - 11, 340 + ((s * 53) % 130), 22, 26)
      }
      ctx.fillStyle = '#272b33'
      ctx.fillRect(900, 10, 114, h - 20)
      for (let m = 0; m < 2; m++) {
        for (let led = 0; led < 22; led++) {
          ctx.fillStyle = led < 3 ? '#ef4444' : led < 7 ? '#f59e0b' : '#22c55e'
          ctx.fillRect(918 + m * 20, 30 + led * 10, 12, 7)
        }
      }
      ctx.fillStyle = '#d8dbe0'
      for (let k = 0; k < 4; k++) circle(ctx, 985, 40 + k * 46, 12)
      ctx.fillStyle = '#0b0c0f'
      ctx.fillRect(955, 316, 4, 214)
      ctx.fillStyle = '#ef4444'
      ctx.fillRect(944, 380, 26, 28)
    }),

  deskScreen: () =>
    canvasTexture(256, 160, (ctx, w, h) => {
      ctx.fillStyle = '#0d1b2a'
      ctx.fillRect(0, 0, w, h)
      for (let c = 0; c < 16; c++) {
        const level = 30 + ((c * 37) % 90)
        ctx.fillStyle = '#22c55e'
        ctx.fillRect(10 + c * 15, h - 14 - level, 10, level)
      }
      ctx.fillStyle = '#5b87ae'
      ctx.fillRect(0, 0, w, 18)
    }),

  laptopScreen: () =>
    canvasTexture(256, 160, (ctx, w, h) => {
      ctx.fillStyle = '#16181d'
      ctx.fillRect(0, 0, w, h)
      const colours = ['#f97316', '#22c55e', '#3b82f6', '#a855f7', '#eab308']
      for (let track = 0; track < 5; track++) {
        for (let clip = 0; clip < 4; clip++) {
          ctx.fillStyle = colours[track]
          ctx.fillRect(20 + clip * 58 + ((track * 13) % 20), 18 + track * 27, 44, 20)
        }
      }
      ctx.fillStyle = '#f8fafc'
      ctx.fillRect(140, 10, 2, h - 20)
    }),

  // The burst darkens along the body's own outline, as a real one does, not in a circle.
  sunburst: () =>
    canvasTexture(256, 352, (ctx, w, h) => {
      const outline = outlinePath(electricGuitarOutline(), w, h)
      ctx.fillStyle = '#1c0c05'
      ctx.fillRect(0, 0, w, h)
      ctx.save()
      ctx.clip(outline)
      // Centred low, on the lower bout, where the pickguard leaves the most wood showing.
      const burst = ctx.createRadialGradient(w * 0.5, h * 0.68, 0, w * 0.5, h * 0.68, w * 0.8)
      burst.addColorStop(0, '#f6c457')
      burst.addColorStop(0.42, '#eaa53a')
      burst.addColorStop(0.62, '#c45a1e')
      burst.addColorStop(0.8, '#6e2610')
      burst.addColorStop(1, '#2a0f06')
      ctx.fillStyle = burst
      ctx.fillRect(0, 0, w, h)
      ctx.lineJoin = 'round'
      ctx.strokeStyle = 'rgba(28, 10, 4, 0.13)'
      for (let i = 1; i <= 9; i++) {
        ctx.lineWidth = i * 7
        ctx.stroke(outline)
      }
      woodGrain(ctx, w, h, 'rgba(60, 20, 4, 0.07)', 46)
      ctx.restore()
    }),

  fretboard: () => fretboardTexture(GUITAR_MARKERS, ROSEWOOD),

  spruce: () =>
    canvasTexture(256, 320, (ctx, w, h) => {
      ctx.fillStyle = '#e3c48c'
      ctx.fillRect(0, 0, w, h)
      woodGrain(ctx, w, h, 'rgba(150, 100, 40, 0.16)', 70)
      const tone = ctx.createRadialGradient(w / 2, h * 0.45, w * 0.2, w / 2, h * 0.45, w * 0.75)
      tone.addColorStop(0, 'rgba(255, 240, 200, 0)')
      tone.addColorStop(1, 'rgba(170, 110, 40, 0.28)')
      ctx.fillStyle = tone
      ctx.fillRect(0, 0, w, h)
    }),

  // The purfling and f-holes are painted rather than cut: up close they read, and the plan only needs the outline.
  violinTop: () =>
    canvasTexture(256, 448, (ctx, w, h) => {
      const points = violinOutline()
      const outline = outlinePath(points, w, h)
      ctx.fillStyle = '#4e1c09'
      ctx.fillRect(0, 0, w, h)
      ctx.save()
      ctx.clip(outline)
      const glow = ctx.createRadialGradient(w * 0.5, h * 0.55, 0, w * 0.5, h * 0.55, w * 0.62)
      glow.addColorStop(0, '#d0782f')
      glow.addColorStop(0.55, '#ac561e')
      glow.addColorStop(1, '#6a280d')
      ctx.fillStyle = glow
      ctx.fillRect(0, 0, w, h)
      ctx.lineJoin = 'round'
      ctx.strokeStyle = 'rgba(40, 12, 3, 0.12)'
      for (let i = 1; i <= 6; i++) {
        ctx.lineWidth = i * 6
        ctx.stroke(outline)
      }
      woodGrain(ctx, w, h, 'rgba(70, 25, 6, 0.1)', 40)
      ctx.restore()
      ctx.lineWidth = 2.2
      ctx.strokeStyle = '#1a0a04'
      ctx.stroke(outlinePath(points, w, h, 1 - 8 / w))
      ctx.fillStyle = '#140804'
      ctx.strokeStyle = '#140804'
      ctx.lineCap = 'round'
      // Placed in body metres, so the f-holes land where a luthier puts them whatever the canvas size.
      const toCanvas = (x, y) => [w / 2 + (x / 0.205) * w, h - (y / 0.355) * h]
      for (const side of [-1, 1]) {
        const lower = toCanvas(side * 0.04, 0.122)
        const upper = toCanvas(side * 0.023, 0.196)
        ctx.lineWidth = 3.2
        ctx.beginPath()
        ctx.moveTo(...lower)
        ctx.bezierCurveTo(
          ...toCanvas(side * 0.047, 0.15),
          ...toCanvas(side * 0.016, 0.168),
          ...upper
        )
        ctx.stroke()
        circle(ctx, ...lower, 4.6)
        circle(ctx, ...upper, 3.8)
        const nick = toCanvas(side * 0.0325, 0.16)
        ctx.lineWidth = 1.6
        ctx.beginPath()
        ctx.moveTo(nick[0] - 4, nick[1])
        ctx.lineTo(nick[0] + 4, nick[1])
        ctx.stroke()
      }
    }),

  // The lathe wraps the canvas once round the shell, so this is the shell unrolled.
  staves: () =>
    canvasTexture(512, 128, (ctx, w, h) => {
      const staves = 16
      const width = w / staves
      for (let i = 0; i < staves; i++) {
        ctx.fillStyle = i % 2 ? '#b3692c' : '#a75e25'
        ctx.fillRect(i * width, 0, width, h)
        ctx.fillStyle = 'rgba(70, 30, 8, 0.25)'
        for (let g = 0; g < 4; g++)
          ctx.fillRect(i * width + 4 + ((i * 7 + g * 9) % (width - 8)), 0, 1, h)
        ctx.fillStyle = '#3a1a08'
        ctx.fillRect(i * width, 0, 2, h)
      }
      const ends = ctx.createLinearGradient(0, 0, 0, h)
      ends.addColorStop(0, 'rgba(40, 16, 4, 0.55)')
      ends.addColorStop(0.3, 'rgba(40, 16, 4, 0)')
      ends.addColorStop(0.75, 'rgba(40, 16, 4, 0)')
      ends.addColorStop(1, 'rgba(40, 16, 4, 0.5)')
      ctx.fillStyle = ends
      ctx.fillRect(0, 0, w, h)
    }),

  // Darker at the rim, where the skin wraps over the edge of the shell.
  rawhide: () =>
    canvasTexture(256, 256, (ctx, w, h) => {
      ctx.fillStyle = '#e7d6b0'
      ctx.fillRect(0, 0, w, h)
      for (const [x, y, r, a] of [
        [0.42, 0.38, 0.3, 0.16],
        [0.62, 0.6, 0.26, 0.12],
        [0.35, 0.7, 0.18, 0.1],
        [0.7, 0.3, 0.16, 0.1]
      ]) {
        const blotch = ctx.createRadialGradient(x * w, y * h, 0, x * w, y * h, r * w)
        blotch.addColorStop(0, `rgba(150, 110, 60, ${a})`)
        blotch.addColorStop(1, 'rgba(150, 110, 60, 0)')
        ctx.fillStyle = blotch
        ctx.fillRect(0, 0, w, h)
      }
      const spine = ctx.createLinearGradient(w * 0.38, 0, w * 0.62, 0)
      spine.addColorStop(0, 'rgba(120, 80, 40, 0)')
      spine.addColorStop(0.5, 'rgba(120, 80, 40, 0.2)')
      spine.addColorStop(1, 'rgba(120, 80, 40, 0)')
      ctx.fillStyle = spine
      ctx.fillRect(0, 0, w, h)
      const collar = ctx.createRadialGradient(w / 2, h / 2, w * 0.36, w / 2, h / 2, w * 0.5)
      collar.addColorStop(0, 'rgba(110, 75, 35, 0)')
      collar.addColorStop(1, 'rgba(110, 75, 35, 0.45)')
      ctx.fillStyle = collar
      ctx.fillRect(0, 0, w, h)
    }),

  // No screws at the two top corners: that loose edge is what gives a cajón its slap.
  tapa: () =>
    canvasTexture(256, 410, (ctx, w, h) => {
      ctx.fillStyle = '#6b3219'
      ctx.fillRect(0, 0, w, h)
      for (let i = 0; i < 26; i++) {
        const x = (i / 26) * w + 4
        ctx.strokeStyle = i % 3 ? 'rgba(40, 14, 4, 0.22)' : 'rgba(160, 90, 50, 0.18)'
        ctx.lineWidth = 1 + (i % 4)
        ctx.beginPath()
        ctx.moveTo(x, 0)
        ctx.bezierCurveTo(x + 9, h * 0.3, x - 9, h * 0.6, x + 5, h)
        ctx.stroke()
      }
      ctx.strokeStyle = 'rgba(25, 8, 2, 0.6)'
      ctx.lineWidth = 4
      ctx.strokeRect(2, 2, w - 4, h - 4)
      const screw = (x, y) => {
        ctx.fillStyle = '#1b0d06'
        circle(ctx, x, y, 3.4)
        ctx.fillStyle = 'rgba(255, 235, 210, 0.35)'
        circle(ctx, x - 0.8, y - 0.8, 1.2)
      }
      for (let i = 1; i < 4; i++) screw((i / 4) * w, 11)
      for (let i = 1; i < 6; i++) screw((i / 6) * w, h - 11)
      for (let i = 1; i < 8; i++) for (const x of [11, w - 11]) screw(x, (i / 8) * h)
    }),

  // The track gaps catch the light, so the disc reads as a record rather than a black circle.
  record: () =>
    canvasTexture(512, 512, (ctx, w, h) => {
      const r = w / 2
      ctx.fillStyle = '#0c0c0e'
      ctx.fillRect(0, 0, w, h)
      for (let ring = 0.36; ring < 0.985; ring += 0.006) {
        const gap = [0.52, 0.66, 0.8].some((track) => Math.abs(ring - track) < 0.004)
        ctx.strokeStyle = gap
          ? 'rgba(255, 255, 255, 0.16)'
          : `rgba(255, 255, 255, ${Math.round(ring * 1000) % 3 ? 0.025 : 0.06})`
        ctx.lineWidth = gap ? 2 : 1
        ctx.beginPath()
        ctx.arc(r, r, ring * r, 0, Math.PI * 2)
        ctx.stroke()
      }
      ctx.fillStyle = '#e8762b'
      circle(ctx, r, r, r * 0.333)
      ctx.fillStyle = 'rgba(70, 20, 0, 0.75)'
      ctx.fillRect(r - 52, r - 52, 104, 9)
      ctx.fillRect(r - 38, r + 30, 76, 6)
      ctx.fillRect(r - 30, r + 42, 60, 6)
      ctx.strokeStyle = 'rgba(70, 20, 0, 0.6)'
      ctx.lineWidth = 2
      ctx.beginPath()
      ctx.arc(r, r, r * 0.3, 0, Math.PI * 2)
      ctx.stroke()
      ctx.fillStyle = '#0c0c0e'
      circle(ctx, r, r, 6)
    }),

  // The DJ stands at the bottom edge; knob and fader caps are geometry, so the plan draws them.
  djMixer: () =>
    canvasTexture(320, 360, (ctx, w, h) => {
      ctx.fillStyle = '#1e2025'
      ctx.fillRect(0, 0, w, h)
      ctx.strokeStyle = '#2f333b'
      ctx.lineWidth = 2
      ctx.strokeRect(6, 6, w - 12, h - 12)
      const knob = (x, y, colour = '#c9cdd3') => {
        ctx.fillStyle = '#0b0c0f'
        circle(ctx, x, y, 11)
        ctx.fillStyle = colour
        circle(ctx, x, y, 8.5)
        ctx.fillStyle = '#0b0c0f'
        ctx.fillRect(x - 1, y - 8, 2, 6)
      }
      for (let c = 0; c < 4; c++) {
        const x = 40 + c * 58
        knob(x, 34)
        for (const y of [74, 106, 138]) knob(x, y, '#d9dce1')
        knob(x, 174, '#5b87ae')
        ctx.fillStyle = '#e6782f'
        ctx.fillRect(x - 10, 196, 20, 11)
        ctx.fillStyle = '#0b0c0f'
        ctx.fillRect(x - 2, 220, 4, 82)
      }
      for (let m = 0; m < 2; m++) {
        for (let led = 0; led < 15; led++) {
          ctx.fillStyle = led < 2 ? '#ef4444' : led < 5 ? '#f59e0b' : '#22c55e'
          ctx.fillRect(272 + m * 16, 30 + led * 11, 10, 7)
        }
      }
      knob(284, 228)
      knob(284, 270, '#e6782f')
      ctx.fillStyle = '#0b0c0f'
      ctx.fillRect(90, 330, 110, 4)
    }),
  glow: () =>
    canvasTexture(128, 128, (ctx, w, h) => {
      const gradient = ctx.createRadialGradient(w / 2, h / 2, 0, w / 2, h / 2, w / 2)
      gradient.addColorStop(0, 'rgba(255, 255, 255, 0.7)')
      gradient.addColorStop(0.55, 'rgba(255, 255, 255, 0.4)')
      gradient.addColorStop(1, 'rgba(255, 255, 255, 0)')
      ctx.fillStyle = gradient
      ctx.fillRect(0, 0, w, h)
    }),

  // The lights' two are data rather than canvases, so the lights build under `npm test` too.
  /** Opaque at the lens (v = 1), gone at the beam's end (v = 0). */
  beamFade: () => alphaTexture(1, 128, (_u, v) => v),
  /** A pool of light: full in the middle, gone at the rim. */
  poolFade: () => alphaTexture(64, 64, (u, v) => (1 - fromMiddle(u, v)) ** 1.6),
  /** A puff of smoke: a soft ball, no edge to see from any side. */
  puff: () => alphaTexture(64, 64, (u, v) => (1 + Math.cos(Math.PI * fromMiddle(u, v))) / 2)
})

/** How far (u, v) is from the texture's middle: 0 there, 1 at the rim and past it. */
function fromMiddle(u, v) {
  return Math.min(1, Math.hypot(u - 0.5, v - 0.5) * 2)
}

/** A texture read as an alphaMap: `alpha(u, v)` from 0 to 1 at each texel's centre. */
function alphaTexture(width, height, alpha) {
  const data = new Uint8Array(width * height * 4)
  for (let row = 0; row < height; row++) {
    for (let column = 0; column < width; column++) {
      const value = Math.round(alpha((column + 0.5) / width, (row + 0.5) / height) * 255)
      data.fill(value, (row * width + column) * 4, (row * width + column + 1) * 4)
    }
  }
  const texture = new THREE.DataTexture(data, width, height)
  texture.magFilter = THREE.LinearFilter
  texture.minFilter = THREE.LinearFilter
  texture.needsUpdate = true
  return texture
}

/** An outline drawn on a texture that spans its bounding box, as a Path2D, optionally shrunk about the middle. */
export function outlinePath(points, w, h, shrink = 1) {
  const box = new THREE.Box2().setFromPoints(points)
  const size = box.getSize(new THREE.Vector2())
  const path = new Path2D()
  points.forEach((point, index) => {
    const u = 0.5 + ((point.x - box.min.x) / size.x - 0.5) * shrink
    const v = 0.5 + ((point.y - box.min.y) / size.y - 0.5) * shrink
    if (index === 0) path.moveTo(u * w, (1 - v) * h)
    else path.lineTo(u * w, (1 - v) * h)
  })
  path.closePath()
  return path
}

/** Faint lengthwise grain, the same every time it is drawn. */
export function woodGrain(ctx, w, h, colour, lines) {
  ctx.fillStyle = colour
  for (let i = 0; i < lines; i++) {
    const x = (((i * 37) % lines) / lines) * w + Math.sin(i * 12.9898) * 3
    ctx.fillRect(x, 0, i % 3 ? 1 : 2, h)
  }
}

/** The frets a guitar's position dots sit behind. */
export const GUITAR_MARKERS = [3, 5, 7, 9, 12, 15, 17, 19, 21, 24]

/** A dark fretboard with pale dots. */
export const ROSEWOOD = {
  wood: '#3a2216',
  grain: 'rgba(14, 6, 3, 0.35)',
  dot: '#e8e2d4',
  fretShadow: '#0e0705'
}

/**
 * A fretboard, its frets at their true spacing from the nut down over 24 frets: each neck maps only
 * the length it covers. A dot sits behind each fret of `markers`, two behind an octave's.
 */
export function fretboardTexture(markers, { wood, grain, dot, fretShadow }) {
  return canvasTexture(64, 1024, (ctx, w, h) => {
    ctx.fillStyle = wood
    ctx.fillRect(0, 0, w, h)
    woodGrain(ctx, w, h, grain, 18)
    const at = (fret) => ((1 - 2 ** (-fret / 12)) / 0.75) * h
    ctx.fillStyle = dot
    for (const fret of markers) {
      const xs = fret % 12 === 0 ? [w * 0.3, w * 0.7] : [w / 2]
      for (const x of xs) circle(ctx, x, (at(fret - 1) + at(fret)) / 2, 4.5)
    }
    for (let fret = 1; fret <= 24; fret++) {
      ctx.fillStyle = fretShadow
      ctx.fillRect(0, at(fret) + 1, w, 2)
      ctx.fillStyle = '#d5d8dd'
      ctx.fillRect(0, at(fret) - 1.5, w, 3)
    }
  })
}

/** The cream of a binding, a pickguard's edge or an inlay. */
export const CREAM = '#efe3c4'

// A swatch in the bottom-left corner of a body texture holds the colour of the sides, for oneTexel().
const SWATCH = 12

/** A body finish across its outline's bounding box, square texels; `paint` draws inside the outline, metres mapped by `at`. */
export function bodyTexture(points, { width = 256, outside, side = null, paint }) {
  const box = new THREE.Box2().setFromPoints(points)
  const size = box.getSize(new THREE.Vector2())
  const height = Math.round((width * size.y) / size.x)
  const texture = canvasTexture(width, height, (ctx, w, h) => {
    const outline = outlinePath(points, w, h)
    const at = (x, y) => [((x - box.min.x) / size.x) * w, (1 - (y - box.min.y) / size.y) * h]
    ctx.fillStyle = outside
    ctx.fillRect(0, 0, w, h)
    if (side) {
      ctx.fillStyle = side
      ctx.fillRect(0, h - SWATCH, SWATCH, SWATCH)
    }
    ctx.save()
    ctx.clip(outline)
    paint(ctx, w, h, { outline, at, scale: w / size.x, points })
    ctx.restore()
  })
  texture.userData.side = [SWATCH / 2 / width, SWATCH / 2 / height]
  return texture
}

/**
 * Fills a canvas with a « Finition » (#1540), as its material shows it: its colour, or for a grained
 * one the shells' wood under it, so a texture can carry it with what is drawn over it.
 */
export function paintFinish(ctx, w, h, { colour, grain = false }) {
  if (grain) {
    ctx.drawImage(TEXTURES.woodShell.image, 0, 0, w, h)
    ctx.globalCompositeOperation = 'multiply'
  }
  ctx.fillStyle = colour
  ctx.fillRect(0, 0, w, h)
  ctx.globalCompositeOperation = 'source-over'
}

/** A band of `px` pixels just inside the outline: binding on a top, as the clip keeps only the inner half of the stroke. */
export function binding(ctx, outline, colour, px) {
  ctx.lineJoin = 'round'
  ctx.lineWidth = px * 2
  ctx.strokeStyle = colour
  ctx.stroke(outline)
}

/** The finish darkening toward the rim along the body's own outline, as a burst does. */
export function rimShade(ctx, outline, colour, steps, step) {
  ctx.lineJoin = 'round'
  ctx.strokeStyle = colour
  for (let i = 1; i <= steps; i++) {
    ctx.lineWidth = i * step
    ctx.stroke(outline)
  }
}
