// Geometry helpers the models are built with. Units are metres, y up, the audience toward +z.
import * as THREE from 'three'
import { RoundedBoxGeometry } from 'three/addons/geometries/RoundedBoxGeometry.js'
import { LIGHTS_LAYER } from './constants.js'
import { beamMaterial, MAT, poolMaterial } from './materials.js'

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

/** Four round feet under a cabinet, `y` tall. */
export function feet(parent, halfX, halfZ, material, y) {
  for (const sx of [-1, 1])
    for (const sz of [-1, 1])
      add(parent, cylG(0.018, 0.02, y, 12), material, sx * halfX, y / 2, sz * halfZ)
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

/**
 * Marks the part whose top carries what stands on the model: a table top, an amp's head, a rack.
 * bake() measures its height, which the artwork script writes to the manifest.
 */
export function carryingTop(mesh) {
  mesh.userData.carries = true
  return mesh
}

/**
 * How far in from its edges a resizable model keeps its size as the plot stretches it, in metres:
 * a backdrop's stands, a rug's fringes. bake() keeps it, the artwork script writes it to the manifest,
 * and the Plan and the PDF cut their nine slices there.
 *
 * @param {THREE.Object3D} root
 * @param {{width?: number, depth?: number}} ends
 */
export function fixedEnds(root, ends) {
  root.userData.fixedEnds = ends
  return root
}

/**
 * Marks a model that fills the stage with haze while the « Lumières » switch is on: the scene lays
 * an even haze over the deck and strengthens every beam while one is placed.
 */
export function hazes(root) {
  root.userData.hazes = true
  return root
}

/** Marks a rounded part with no crease to ink: bake() outlines it as seen from above instead. */
export function planOutlined(mesh) {
  mesh.userData.planOutlined = true
  return mesh
}

/** Names the part a catalogue tile frames instead of the whole model: a tambourine, not the stand it is clipped to. */
export function tileSubject(object) {
  object.userData.tileSubject = true
  return object
}

/**
 * Marks a part the « Lumières » switch shows: a lit lens, a beam, a pool. It leaves the model's body,
 * its size and its pictures, and is drawn only while the switch is on. A part that glows keeps its
 * unlit look beneath it, drawn always.
 */
export function lightsUp(mesh) {
  mesh.userData.lightsUp = true
  mesh.layers.set(LIGHTS_LAYER)
  return mesh
}

/** Half-sizes across x and z: a number for a round section. */
const halfSizes = (size) => (Array.isArray(size) ? size : [size, size])

/**
 * An open tube along +y from a section of half-sizes `start` at y = 0 to `end` at y = `length`. Its
 * v runs from 1 at the start to `endV`, which beamFade turns into the beam fading out.
 */
function beamGeometry(length, start, end, segments, endV = 0) {
  const geometry = new THREE.CylinderGeometry(1, 1, length, segments, 1, true)
  const position = geometry.attributes.position
  const uv = geometry.attributes.uv
  for (let i = 0; i < position.count; i++) {
    // CylinderGeometry's top ring has v = 1: it becomes the start.
    const [x, z] = position.getY(i) > 0 ? start : end
    position.setXYZ(
      i,
      position.getX(i) * x,
      position.getY(i) > 0 ? 0 : length,
      position.getZ(i) * z
    )
    if (uv.getY(i) < 1) uv.setY(i, endV)
  }
  return geometry
}

/**
 * A beam leaving `at` of `parent` toward `toward`, fading out over `length`. `start` and `end` are its
 * section's half-sizes where it leaves and where it ends: a number for a round beam, `[x, z]` for a
 * flat one, z being the beam's own, which is `parent`'s -y for a beam toward +z. Where it meets the
 * floor, poolsUnderBeams() cuts it and lays a pool of its colour.
 */
export function beam(parent, colour, options) {
  const { length, start = 0, end, at = [0, 0, 0], toward = [0, 1, 0], segments = 24 } = options
  const { material = beamMaterial(colour) } = options
  const section = { length, start: halfSizes(start), end: halfSizes(end), segments, colour }
  const geometry = beamGeometry(length, section.start, section.end, segments)
  const mesh = lightsUp(add(parent, geometry, material, ...at))
  mesh.quaternion.setFromUnitVectors(UP, new THREE.Vector3(...toward).normalize())
  mesh.userData.beam = section
  return mesh
}

/** Above the floor, so a pool never fights the deck or a riser's top. */
const POOL_LIFT = 0.004

/** A pool of light on the floor of `parent`, round, `radius` wide: a light with no beam lights round itself. */
export function floorPool(parent, colour, radius) {
  const geometry = new THREE.CircleGeometry(radius, 32).rotateX(-Math.PI / 2)
  return lightsUp(add(parent, geometry, poolMaterial(colour), 0, POOL_LIFT, 0))
}

/** The half-sizes of a beam's section `share` of the way along it. */
function sectionAt({ start, end }, share) {
  return [0, 1].map((i) => start[i] + (end[i] - start[i]) * share)
}

/**
 * Where a beam meets the floor (y = 0), in its model's frame: how far along it, its section there,
 * and a matrix laying a flat unit square centred on the origin onto that section, cast along the beam
 * onto the floor. Null when the beam points up or ends before it reaches the floor. Reads the beam's
 * matrixWorld.
 */
export function beamPool(mesh) {
  const origin = new THREE.Vector3().setFromMatrixPosition(mesh.matrixWorld)
  const across = new THREE.Vector3()
  const along = new THREE.Vector3()
  const deep = new THREE.Vector3()
  mesh.matrixWorld.extractBasis(across, along, deep)
  along.normalize()
  if (along.y >= 0) return null

  const distance = -origin.y / along.y
  if (distance > mesh.userData.beam.length) return null

  const section = sectionAt(mesh.userData.beam, distance / mesh.userData.beam.length)
  // A point of the section, slid along the beam down to the floor.
  const onFloor = (axis, size) => {
    const point = axis.normalize().multiplyScalar(size)
    return point.addScaledVector(along, -point.y / along.y)
  }
  const matrix = new THREE.Matrix4().makeBasis(
    onFloor(across, section[0] * 2),
    new THREE.Vector3(0, 1, 0),
    onFloor(deep, section[1] * 2)
  )
  const centre = origin.addScaledVector(along, distance)
  matrix.setPosition(centre.x, POOL_LIFT, centre.z)
  return { distance, section, matrix }
}

/**
 * Each beam of a model that reaches its floor ends there, in a pool of its colour. Run on the model
 * before it is moved, so its frame is its floor's.
 */
export function poolsUnderBeams(root) {
  root.updateMatrixWorld(true)
  const beams = []
  root.traverse((object) => {
    if (object.userData.beam) beams.push(object)
  })
  for (const mesh of beams) {
    const pool = beamPool(mesh)
    if (!pool) continue

    const { length, start, segments, colour } = mesh.userData.beam
    mesh.geometry.dispose()
    mesh.geometry = beamGeometry(
      pool.distance,
      start,
      pool.section,
      segments,
      1 - pool.distance / length
    )
    const square = new THREE.PlaneGeometry(1, 1).rotateX(-Math.PI / 2).applyMatrix4(pool.matrix)
    lightsUp(add(root, square, poolMaterial(colour)))
  }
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

/** A folding table: a white top at height `top` on steel legs, braced at each end. Returns the top. */
export function foldingTable(parent, width, depth, top) {
  const board = add(parent, rboxG(width, 0.035, depth, 0.012), MAT.whitePlastic, 0, top - 0.0175, 0)
  const hx = width / 2 - 0.05
  const hz = depth / 2 - 0.05
  for (const x of [-hx, hx]) {
    for (const z of [-hz, hz]) {
      tube(parent, [x, 0.01, z], [x, top - 0.035, z], 0.014, MAT.steel, 10)
      add(parent, cylG(0.018, 0.018, 0.02, 10), MAT.steel, x, 0.01, z)
    }
    tube(parent, [x, 0.12, -hz], [x, 0.12, hz], 0.011, MAT.steel)
    tube(parent, [x, 0.12, 0], [x * 0.55, top - 0.035, 0], 0.01, MAT.steel)
  }
  return board
}

export function throne(parent, x = 0, z = 0) {
  add(parent, cylG(0.18, 0.165, 0.09, 24), MAT.plastic, x, 0.53, z)
  add(parent, cylG(0.022, 0.022, 0.4, 10), MAT.chrome, x, 0.29, z)
  tripod(parent, x, z, 0.14, 0.27, MAT.chrome, 0.012, Math.PI / 2)
}

/** A high stool: padded seat, four splayed legs, a foot ring. */
export function highStool(parent, x, z) {
  const seat = 0.74
  add(parent, cylG(0.17, 0.16, 0.06, 24), MAT.plastic, x, seat, z)
  add(parent, cylG(0.12, 0.12, 0.02, 20), MAT.chrome, x, seat - 0.04, z)
  for (let i = 0; i < 4; i++) {
    const a = Math.PI / 4 + (i * Math.PI) / 2
    tube(
      parent,
      [x + Math.cos(a) * 0.1, seat - 0.045, z + Math.sin(a) * 0.1],
      [x + Math.cos(a) * 0.2, 0.014, z + Math.sin(a) * 0.2],
      0.011,
      MAT.chrome
    )
    add(
      parent,
      cylG(0.014, 0.016, 0.014, 10),
      MAT.rubber,
      x + Math.cos(a) * 0.2,
      0.007,
      z + Math.sin(a) * 0.2
    )
  }
  add(parent, new THREE.TorusGeometry(0.158, 0.008, 6, 32), MAT.chrome, x, 0.3, z, Math.PI / 2)
}

/**
 * A stage chair without armrests, the backline's « Chaise sans accoudoirs », facing +z. Returns the
 * seat's height. `outlined` draws its seat and back on the plan, for the chair on its own.
 */
export function chair(parent, x = 0, z = 0, { outlined = false } = {}) {
  const seat = 0.46
  const parts = [
    add(parent, rboxG(0.44, 0.05, 0.42, 0.016), MAT.plastic, x, seat - 0.025, z),
    add(parent, rboxG(0.42, 0.22, 0.035, 0.014), MAT.plastic, x, 0.74, z - 0.225, -0.1)
  ]
  if (outlined) parts.forEach(planOutlined)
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

/** Moves a model so its footprint, measured on every vertex with what lights up left out, is centred on the origin. */
export function centreFootprint(group) {
  group.updateMatrixWorld(true)
  const bounds = new THREE.Box3()
  group.traverse((object) => {
    if (object.isMesh && !object.userData.lightsUp) bounds.expandByObject(object, true)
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
 * Leans an instrument, built along +y from the bottom of its body and facing +z, on an A-frame stand
 * fitted to its own back: it rests on two padded rails and against the top pad. The frame stands
 * behind every point of the body, so a round back nests between the arms as a flat one does; without
 * `padHeight` the pad sits where the back reaches furthest, the deepest point of a bowl.
 */
export function aFrame(root, instrument, options) {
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
  const model = new THREE.Group()
  root.add(model)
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
  { faceZ, backZ, keyOut, keySize, postRadius, strings, gauge, stringMaterial = MAT.chrome }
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
      smallBox(keySize[0], keySize[1], 0.005, 0.002),
      MAT.chrome,
      x + side * (0.008 + keyOut + keySize[0] / 2),
      y,
      backZ - 0.006
    )
    tube(guitar, strings[i], [x - side * postRadius, y, faceZ + 0.01], gauge, stringMaterial, 10)
  })
}
