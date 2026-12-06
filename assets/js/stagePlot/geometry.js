// Geometry helpers the models are built with. Units are metres, y up, the audience toward +z.
import * as THREE from 'three'
import { RoundedBoxGeometry } from 'three/addons/geometries/RoundedBoxGeometry.js'
import { MAT } from './materials.js'

export const UP = new THREE.Vector3(0, 1, 0)
export const v2 = (x, y) => new THREE.Vector2(x, y)
const Z_AXIS = new THREE.Vector3(0, 0, 1)
export const boxG = (w, h, d) => new THREE.BoxGeometry(w, h, d)
export const rboxG = (w, h, d, r = 0.012) => new RoundedBoxGeometry(w, h, d, 2, r)
/** A rounded box with one segment per edge: a third of rboxG's triangles, for small or repeated parts. */
export const smallBox = (w, h, d, r) => new RoundedBoxGeometry(w, h, d, 1, r)
/** A turned part: [radius, y] points swept round the y axis. */
export const lathe = (points, segments = 24) =>
  new THREE.LatheGeometry(
    points.map(([r, y]) => new THREE.Vector2(r, y)),
    segments
  )
export const cylG = (rTop, rBottom, h, segments = 20) =>
  new THREE.CylinderGeometry(rTop, rBottom, h, segments)

export function add(parent, geometry, material, x = 0, y = 0, z = 0, rx = 0, ry = 0, rz = 0) {
  const mesh = new THREE.Mesh(geometry, material)
  mesh.position.set(x, y, z)
  mesh.rotation.set(rx, ry, rz)
  parent.add(mesh)
  return mesh
}

/** A rod between two points: stand legs, booms, braces, cables. */
export function tube(parent, from, to, radius, material, segments = 8) {
  const start = new THREE.Vector3(...from)
  const direction = new THREE.Vector3(...to).sub(start)
  const length = direction.length()
  const mesh = new THREE.Mesh(cylG(radius, radius, length, segments), material)
  mesh.position.copy(start).addScaledVector(direction, 0.5)
  mesh.quaternion.setFromUnitVectors(UP, direction.normalize())
  parent.add(mesh)
  return mesh
}

/** A flat bar from one point to another, its width across x: footboards, rails, plates, a pedal. */
export function bar(parent, from, to, width, thickness, material) {
  const start = new THREE.Vector3(...from)
  const direction = new THREE.Vector3(...to).sub(start)
  const mesh = add(parent, boxG(width, thickness, direction.length()), material)
  mesh.position.copy(start).addScaledVector(direction, 0.5)
  mesh.quaternion.setFromUnitVectors(Z_AXIS, direction.normalize())
  return mesh
}

export function tripod(parent, x, z, hubY, spread, material, radius = 0.01, phase = Math.PI / 6) {
  for (let i = 0; i < 3; i++) {
    const angle = phase + (i * Math.PI * 2) / 3
    tube(
      parent,
      [x, hubY, z],
      [x + Math.cos(angle) * spread, 0.008, z + Math.sin(angle) * spread],
      radius,
      material
    )
  }
}

export function casters(parent, halfX, halfZ) {
  for (const [x, z] of [
    [-halfX, -halfZ],
    [halfX, -halfZ],
    [-halfX, halfZ],
    [halfX, halfZ]
  ]) {
    add(parent, cylG(0.024, 0.024, 0.026, 12), MAT.rubber, x, 0.024, z, 0, 0, Math.PI / 2)
  }
}

/**
 * The convention every model follows: at rotation 0 the object faces the audience (+z), the way
 * its 2D symbol does. Things a musician faces (mic, wedge, keyboard, desk, stand, laptop, lights
 * aimed at the band) are drawn facing +z and turned round, so their user stands upstage of them.
 * The catalogue then pictures them from their user's side.
 */
export function facingUpstage(root) {
  const inner = new THREE.Group()
  inner.rotation.y = Math.PI
  inner.userData.facesUpstage = true
  root.add(inner)
  return inner
}

/** Beams stay separate meshes (transparent, unpickable, toggleable) on layer 1. */
export function beam(mesh) {
  mesh.userData.keep = true
  mesh.userData.beam = true
  mesh.layers.set(1)
  return mesh
}

/** A drum along its local y: a shell, a head and a hoop at each end. A kit's shell is open, its heads close it. */
export function drum(
  parent,
  {
    r,
    depth,
    x = 0,
    y = 0,
    z = 0,
    rx = 0,
    ry = 0,
    rz = 0,
    shell = MAT.shell,
    open = false,
    segments = 28,
    hoop = [6, 36]
  }
) {
  const group = new THREE.Group()
  add(group, new THREE.CylinderGeometry(r, r, depth, segments, 1, open), shell)
  for (const side of [1, -1]) {
    add(
      group,
      cylG(r * 1.012, r * 1.012, 0.006, segments),
      MAT.head,
      0,
      side * (depth / 2 + 0.003),
      0
    )
    add(
      group,
      new THREE.TorusGeometry(r * 1.018, 0.007, hoop[0], hoop[1]),
      MAT.chrome,
      0,
      (side * depth) / 2,
      0,
      Math.PI / 2
    )
  }
  group.position.set(x, y, z)
  group.rotation.set(rx, ry, rz)
  parent.add(group)
  return group
}

export function cymbalGeometry(r) {
  return new THREE.LatheGeometry(
    [
      new THREE.Vector2(0.004, 0.03),
      new THREE.Vector2(r * 0.12, 0.028),
      new THREE.Vector2(r * 0.2, 0.015),
      new THREE.Vector2(r * 0.6, 0.006),
      new THREE.Vector2(r, 0)
    ],
    40
  )
}

export function mic(parent, at, direction, { length = 0.16, ball = 0.027 } = {}) {
  const group = new THREE.Group()
  add(group, cylG(0.021, 0.014, length, 14), MAT.plastic, 0, length / 2, 0)
  add(group, new THREE.SphereGeometry(ball, 16, 12), MAT.steel, 0, length + ball * 0.6, 0)
  group.position.set(...at)
  group.quaternion.setFromUnitVectors(UP, direction.clone().normalize())
  parent.add(group)
}

/** A laptop open on its keyboard's centre (x, y, z), its screen toward -z and leant by `lidTilt` from upright. */
export function laptop(parent, x, y, z, lidTilt) {
  add(parent, rboxG(0.32, 0.016, 0.22, 0.005), MAT.silver, x, y, z)
  add(parent, new THREE.PlaneGeometry(0.28, 0.1), MAT.panel, x, y + 0.0085, z + 0.025, -Math.PI / 2)
  const lid = new THREE.Group()
  lid.position.set(x, y + 0.008, z - 0.11)
  lid.rotation.x = lidTilt
  parent.add(lid)
  add(lid, rboxG(0.32, 0.21, 0.008, 0.004), MAT.silver, 0, 0.105, 0)
  add(lid, new THREE.PlaneGeometry(0.29, 0.18), MAT.laptopScreen, 0, 0.108, 0.0045)
}

export function throne(parent, x = 0, z = 0) {
  add(parent, cylG(0.18, 0.165, 0.09, 24), MAT.plastic, x, 0.53, z)
  add(parent, cylG(0.022, 0.022, 0.4, 10), MAT.chrome, x, 0.29, z)
  tripod(parent, x, z, 0.14, 0.27, MAT.chrome, 0.012, Math.PI / 2)
}

/** A stage chair without armrests, the backline's « Chaise sans accoudoirs », facing +z. Returns the seat's height. */
export function chair(parent, x = 0, z = 0) {
  const seat = 0.46
  add(parent, rboxG(0.44, 0.05, 0.42, 0.016), MAT.plastic, x, seat - 0.025, z)
  add(parent, rboxG(0.42, 0.22, 0.035, 0.014), MAT.plastic, x, 0.74, z - 0.225, -0.1)
  for (const side of [-1, 1]) {
    const sx = x + side * 0.2
    tube(parent, [sx, 0.012, z + 0.19], [sx, seat - 0.05, z + 0.19], 0.011, MAT.chrome)
    tube(parent, [sx, 0.012, z - 0.19], [sx, 0.86, z - 0.24], 0.011, MAT.chrome)
    tube(parent, [sx, seat - 0.05, z + 0.19], [sx, seat - 0.05, z - 0.2], 0.009, MAT.chrome)
    for (const fz of [z + 0.19, z - 0.19])
      add(parent, cylG(0.014, 0.014, 0.012, 10), MAT.rubber, sx, 0.006, fz)
  }
  tube(parent, [x - 0.2, 0.2, z - 0.19], [x + 0.2, 0.2, z - 0.19], 0.008, MAT.chrome)
  return seat
}

const GUITAR_LEAN = THREE.MathUtils.degToRad(15)

/** UVs for an extruded outline: faces span its bounding box, walls take the one texel `wall`, a body's edge colour. */
export function outlineUv(points, wall = null) {
  const box = new THREE.Box2().setFromPoints(points)
  const size = box.getSize(new THREE.Vector2())
  const face = (vertices, i) =>
    new THREE.Vector2(
      (vertices[i * 3] - box.min.x) / size.x,
      (vertices[i * 3 + 1] - box.min.y) / size.y
    )
  return {
    generateTopUV: (_geometry, vertices, a, b, c) => [a, b, c].map((i) => face(vertices, i)),
    generateSideWallUV: (_geometry, vertices, a, b, c, d) =>
      [a, b, c, d].map((i) => (wall ? new THREE.Vector2(wall[0], wall[1]) : face(vertices, i)))
  }
}

/** An outline in the xy plane given thickness, from z = 0 to z = depth; `bevel` rounds its edges. */
export function slab(points, depth, { uv, bevel = 0, bevelSegments = 1 } = {}) {
  const geometry = new THREE.ExtrudeGeometry(new THREE.Shape(points), {
    depth: depth - bevel * 2,
    bevelEnabled: bevel > 0,
    bevelThickness: bevel,
    bevelSize: bevel,
    bevelSegments,
    UVGenerator: uv
  })
  return geometry.translate(0, 0, bevel)
}

/**
 * A side profile drawn in (z, y) pairs, given its width along x and centred on x = 0. A bevel grows
 * the outline by its size, so a bevelled profile is drawn that much inside.
 */
export function profileX(points, width, { bevel = 0, bevelSegments = 1 } = {}) {
  return slab(
    points.map(([z, y]) => new THREE.Vector2(z, y)),
    width,
    { bevel, bevelSegments }
  )
    .rotateY(-Math.PI / 2)
    .translate(width / 2, 0, 0)
}

/** Every UV on one texel: a part takes a plain colour from a textured material it shares. */
export function oneTexel(geometry, u, v) {
  const uv = geometry.attributes.uv
  for (let i = 0; i < uv.count; i++) uv.setXY(i, u, v)
  return geometry
}

/** Remaps a geometry's 0..1 UVs into the canvas rectangle [x, y, w, h] of `texture`: one painted panel among several. */
export function remapUv(geometry, texture, [rx, ry, rw, rh]) {
  const { width: cw, height: ch } = texture.image
  const uv = geometry.attributes.uv
  for (let i = 0; i < uv.count; i++)
    uv.setXY(i, (rx + uv.getX(i) * rw) / cw, 1 - (ry + (1 - uv.getY(i)) * rh) / ch)
  return geometry
}

/** A plane showing the canvas rectangle [x, y, w, h] of `texture`. */
export function planeIn(width, height, texture, rect) {
  return remapUv(new THREE.PlaneGeometry(width, height), texture, rect)
}

/** archedPlate's ring t, from 0 at the rim to 1 at the crown: the outline drawn in toward `middle`. */
const archRing = (point, middle, t) => [
  point.x * (1 - t * 0.97),
  middle + (point.y - middle) * (1 - t * 0.5)
]

/** How high archedPlate's ring t stands. */
const archRise = (height, t) => height * (1 - (1 - t) ** 2)

/** A violin's arched plate: rings of the outline drawn in and raised along z; its rim stays the outline, which the plan inks. */
export function archedPlate(points, height, rings = 7) {
  const box = new THREE.Box2().setFromPoints(points)
  const size = box.getSize(new THREE.Vector2())
  const middle = (box.min.y + box.max.y) / 2
  const positions = []
  const uvs = []
  const index = []
  for (let k = 0; k <= rings; k++) {
    const t = k / rings
    const z = archRise(height, t)
    for (const point of points) {
      const [x, y] = archRing(point, middle, t)
      positions.push(x, y, z)
      uvs.push((x - box.min.x) / size.x, (y - box.min.y) / size.y)
    }
  }
  const n = points.length
  for (let k = 0; k < rings; k++) {
    for (let i = 0; i < n; i++) {
      const a = k * n + i
      const b = k * n + ((i + 1) % n)
      index.push(a, b, b + n, a, b + n, a + n)
    }
  }
  // The crown is closed: an open last ring is a slit the Plan view inks as a line down the top.
  const crown = (rings + 1) * n
  positions.push(0, middle, height)
  uvs.push(-box.min.x / size.x, (middle - box.min.y) / size.y)
  for (let i = 0; i < n; i++) index.push(rings * n + i, rings * n + ((i + 1) % n), crown)
  const geometry = new THREE.BufferGeometry()
  geometry.setAttribute('position', new THREE.Float32BufferAttribute(positions, 3))
  geometry.setAttribute('uv', new THREE.Float32BufferAttribute(uvs, 2))
  geometry.setIndex(index)
  geometry.computeVertexNormals()
  return geometry
}

/** Whether (x, y) is inside the closed polygon `ring` of [x, y] pairs. */
export function insidePolygon(x, y, ring) {
  let inside = false
  for (let i = 0, j = ring.length - 1; i < ring.length; j = i++) {
    const [xi, yi] = ring[i]
    const [xj, yj] = ring[j]
    if (yi > y !== yj > y && x < ((xj - xi) * (y - yi)) / (yj - yi) + xi) inside = !inside
  }
  return inside
}

/** How high archedPlate() stands at (x, y): the innermost of its rings that still encloses the point. */
export function archHeight(points, height, x, y) {
  const box = new THREE.Box2().setFromPoints(points)
  const middle = (box.min.y + box.max.y) / 2
  let reached = 0
  for (let k = 1; k <= 28; k++) {
    const t = k / 28
    if (
      !insidePolygon(
        x,
        y,
        points.map((point) => archRing(point, middle, t))
      )
    )
      break
    reached = t
  }
  return archRise(height, reached)
}

/** Gives every mesh of `group` drawn in `from` the material `to`: a shared helper's part in a family's finish. */
export function retint(group, from, to) {
  group.traverse((object) => {
    if (object.material === from) object.material = to
  })
}

/** A headstock group tilted back at the nut, and a function taking a point of the instrument into its frame. */
export function tiltedHead(instrument, nutY, boardTop, angle) {
  const head = new THREE.Group()
  head.position.set(0, nutY + 0.004, boardTop - 0.006)
  head.rotation.x = -angle
  instrument.add(head)
  head.updateMatrix()
  const into = head.matrix.clone().invert()
  return { head, toHead: (point) => new THREE.Vector3(...point).applyMatrix4(into).toArray() }
}

/** A U-bend of tubing in the xy plane, centred on (x, y), its two ends `span` apart, bulging toward `angle`. */
export function uBend(parent, x, y, z, span, radius, material, angle) {
  return add(
    parent,
    new THREE.TorusGeometry(span / 2, radius, 8, 14, Math.PI),
    material,
    x,
    y,
    z,
    0,
    0,
    angle - Math.PI / 2
  )
}

/** A brass bell as a lathe around y: rim at y = 0, flaring hard over its last few centimetres. */
export function bellGeometry(rimRadius, throatRadius, length) {
  const profile = []
  for (let i = 0; i <= 14; i++) {
    const t = (i / 14) ** 1.6
    profile.push(
      new THREE.Vector2(throatRadius + (rimRadius - throatRadius) * (1 - t) ** 4, t * length)
    )
  }
  return new THREE.LatheGeometry(profile, 28)
}

/** Moves a model so its footprint, measured on every vertex with its beams left out, is centred on the origin. */
export function centreFootprint(group) {
  group.updateMatrixWorld(true)
  const bounds = new THREE.Box3()
  group.traverse((object) => {
    if (object.isMesh && !object.userData.keep) bounds.expandByObject(object, true)
  })
  const centre = bounds.getCenter(new THREE.Vector3())
  // The offset is found in world space, the move is made in the parent's, which facingUpstage() turns round.
  const offset = new THREE.Vector3(-centre.x, 0, -centre.z)
  if (group.parent)
    offset.applyQuaternion(group.parent.getWorldQuaternion(new THREE.Quaternion()).invert())
  group.position.add(offset)
}

/** A rounded rectangle centred on the origin, as points for a Shape. */
export function roundedRect(w, h, r) {
  const shape = new THREE.Shape()
  shape.moveTo(-w / 2 + r, -h / 2)
  shape.lineTo(w / 2 - r, -h / 2)
  shape.quadraticCurveTo(w / 2, -h / 2, w / 2, -h / 2 + r)
  shape.lineTo(w / 2, h / 2 - r)
  shape.quadraticCurveTo(w / 2, h / 2, w / 2 - r, h / 2)
  shape.lineTo(-w / 2 + r, h / 2)
  shape.quadraticCurveTo(-w / 2, h / 2, -w / 2, h / 2 - r)
  shape.lineTo(-w / 2, -h / 2 + r)
  shape.quadraticCurveTo(-w / 2, -h / 2, -w / 2 + r, -h / 2)
  return shape.getPoints(4)
}

/** Leans a guitar on an A-frame stand: the guitar is built along +y from its bottom, front +z, centred on z = 0. */
export function standGuitar(root, guitar, depth) {
  const model = new THREE.Group()
  root.add(model)
  const along = new THREE.Vector3(0, Math.cos(GUITAR_LEAN), -Math.sin(GUITAR_LEAN))
  const back = new THREE.Vector3(0, -Math.sin(GUITAR_LEAN), -Math.cos(GUITAR_LEAN))
  const cradle = 0.085
  // The back of the guitar's bottom edge rests on the cradle, just behind z = 0.
  guitar.rotation.x = -GUITAR_LEAN
  guitar.position.set(0, cradle - 0.004, 0).addScaledVector(back, -depth / 2)
  model.add(guitar)

  // The front frame runs parallel to the guitar's back, a pad's thickness behind it.
  const pad = 0.016
  const top = 0.36
  const foot = (0.012 - cradle + pad * Math.sin(GUITAR_LEAN)) / Math.cos(GUITAR_LEAN)
  const spread = (s) => 0.16 + ((s - foot) / (top - foot)) * (0.105 - 0.16)
  const frame = (s, side, inset = 0) =>
    new THREE.Vector3(side * (spread(s) - inset), cradle, 0)
      .addScaledVector(along, s)
      .addScaledVector(back, pad)
      .toArray()
  const backFoot = (side) => [side * 0.13, 0.012, -0.29]
  for (const side of [-1, 1]) {
    tube(model, frame(foot, side), frame(top, side), 0.008, MAT.plastic)
    tube(model, frame(top, side), backFoot(side), 0.008, MAT.plastic)
    for (const [x, y, z] of [frame(foot, side), backFoot(side)])
      add(model, cylG(0.014, 0.014, 0.03, 12), MAT.rubber, x, y, z, 0, 0, Math.PI / 2)
    // The cradle's padded rails turn up at their tips, so the guitar cannot slide off forward.
    const railY = cradle - 0.011
    tube(model, frame(0.02, side), [side * 0.06, railY, -0.02], 0.006, MAT.plastic)
    tube(
      model,
      [side * 0.06, railY, -0.02],
      [side * 0.06, railY, depth + 0.035],
      0.011,
      MAT.rubber,
      12
    )
    tube(
      model,
      [side * 0.06, railY, depth + 0.03],
      [side * 0.06, railY + 0.05, depth + 0.045],
      0.009,
      MAT.rubber,
      12
    )
  }
  tube(model, frame(top, -1, -0.015), frame(top, 1, -0.015), pad, MAT.rubber, 14)
  tube(model, frame(0.12, -1), frame(0.12, 1), 0.006, MAT.plastic)
  tube(model, [-0.125, 0.12, -0.21], [0.125, 0.12, -0.21], 0.006, MAT.plastic)
  centreFootprint(model)
}

/** Neck, fretboard, nut and strings along +y, the strings leaving the saddles at `bridgeY` over a `scale` long length. */
export function guitarNeck(guitar, options) {
  const {
    face,
    bridgeY,
    bridgeHeight,
    boardHeight,
    scale,
    frets,
    nutWidth,
    endWidth,
    heelY = null
  } = options
  const { neckMaterial, strings, gauge, stringSpread } = options
  const {
    boardMaterial = MAT.fretboard,
    nutMaterial = MAT.whitePlastic,
    stringMaterial = MAT.chrome
  } = options
  const nutY = bridgeY + scale
  const endY = nutY - scale * (1 - 2 ** (-frets / 12)) - 0.008
  const boardTop = face + boardHeight
  const trapezoid = (bottom, top, from, to) => [
    new THREE.Vector2(-bottom / 2, from),
    new THREE.Vector2(bottom / 2, from),
    new THREE.Vector2(top / 2, to),
    new THREE.Vector2(-top / 2, to)
  ]
  const neckFrom = heelY ?? endY
  const widthAt = (y) => endWidth + ((y - endY) / (nutY - endY)) * (nutWidth - endWidth)
  add(
    guitar,
    slab(trapezoid(widthAt(neckFrom) + 0.002, nutWidth + 0.001, neckFrom, nutY + 0.004), 0.022),
    neckMaterial,
    0,
    0,
    boardTop - 0.028
  )
  const board = slab(trapezoid(endWidth, nutWidth, endY, nutY), 0.006, {
    uv: {
      generateTopUV: (_geometry, vertices, ...corners) =>
        corners.map(
          (i) =>
            new THREE.Vector2(
              vertices[i * 3] > 0 ? 1 : 0,
              1 - (nutY - vertices[i * 3 + 1]) / (0.75 * scale)
            )
        ),
      generateSideWallUV: () => Array.from({ length: 4 }, () => new THREE.Vector2(0.25, 0.995))
    }
  })
  add(guitar, board, boardMaterial, 0, 0, boardTop - 0.006)
  add(guitar, boxG(nutWidth + 0.001, 0.005, 0.006), nutMaterial, 0, nutY + 0.002, boardTop + 0.002)

  const atNut = []
  for (let i = 0; i < strings; i++) {
    const f = i / (strings - 1) - 0.5
    atNut.push([f * (nutWidth - 0.008), nutY, boardTop + 0.0015])
    tube(
      guitar,
      [f * stringSpread, bridgeY, face + bridgeHeight],
      atNut[i],
      gauge,
      stringMaterial,
      10
    )
  }
  return { nutY, boardTop, atNut }
}

/** Tuner posts on a headstock face, gears behind it with their keys out past the edge, each string wound on its inner side. */
export function tuners(
  guitar,
  posts,
  { faceZ, backZ, keyOut, keySize, postRadius, strings, gauge }
) {
  posts.forEach(([x, y, side], i) => {
    add(
      guitar,
      cylG(postRadius, postRadius, 0.014, 12),
      MAT.chrome,
      x,
      y,
      faceZ + 0.007,
      Math.PI / 2
    )
    add(
      guitar,
      cylG(postRadius * 1.9, postRadius * 1.9, 0.003, 14),
      MAT.chrome,
      x,
      y,
      faceZ + 0.0015,
      Math.PI / 2
    )
    add(guitar, boxG(0.016, 0.016, 0.012), MAT.chrome, x + side * 0.004, y, backZ - 0.006)
    add(
      guitar,
      cylG(0.0025, 0.0025, keyOut, 8),
      MAT.chrome,
      x + side * (0.008 + keyOut / 2),
      y,
      backZ - 0.006,
      0,
      0,
      Math.PI / 2
    )
    add(
      guitar,
      rboxG(keySize[0], keySize[1], 0.005, 0.002),
      MAT.chrome,
      x + side * (0.008 + keyOut + keySize[0] / 2),
      y,
      backZ - 0.006
    )
    tube(guitar, strings[i], [x - side * postRadius, y, faceZ + 0.01], gauge, MAT.chrome, 10)
  })
}
