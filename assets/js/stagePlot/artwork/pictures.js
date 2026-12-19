// The pictures of a model: seen from straight above in the Plan's fill and ink, and its catalogue
// tile. Runs in the headless Chrome render.js drives, never in the app. What lights up stays on
// LIGHTS_LAYER, which no camera here sees, so no picture shows a beam or a lit lens.
import * as THREE from 'three'
import { RoomEnvironment } from 'three/addons/environments/RoomEnvironment.js'
import { LineMaterial } from 'three/addons/lines/LineMaterial.js'
import { LineSegments2 } from 'three/addons/lines/LineSegments2.js'
import { LineSegmentsGeometry } from 'three/addons/lines/LineSegmentsGeometry.js'
import { mergeGeometries } from 'three/addons/utils/BufferGeometryUtils.js'
import { PLAN_EDGE_ANGLE, PLAN_LOOKS } from '../constants.js'
import { stageLights } from '../lights.js'
import { buildModel, MODELS } from '../registry.js'
import { tileShare } from './tile.js'

export { MODELS }

const renderer = new THREE.WebGLRenderer({
  antialias: true,
  alpha: true,
  preserveDrawingBuffer: true
})
renderer.setPixelRatio(1)
renderer.setClearColor(0x000000, 0)

// Pushed back a little, so the ink drawn on its edges always wins the depth test.
const PUSHED_BACK = {
  side: THREE.DoubleSide,
  polygonOffset: true,
  polygonOffsetFactor: 1,
  polygonOffsetUnits: 1
}

/**
 * Every picture of one model of MODELS, keyed by its path under the output directory, and the
 * footprint, the top and the fixed ends the manifest records. The plan pictures are centred on the
 * model's footprint, which buildModel() puts on the origin, and they are `pixelsPerMetre` dense. A
 * variant has no catalogue tile: the catalogue shows its entry's default model.
 */
export function renderPictures(
  { name, slug, variant },
  { pixelsPerMetre, inkWidth, thumbnailSize, webpQuality, darkScale }
) {
  const model = buildModel(slug, { variant })
  const shadow = planShadow(model)
  const frame = {
    width: Math.ceil(shadow.width * pixelsPerMetre),
    height: Math.ceil(shadow.depth * pixelsPerMetre)
  }
  const camera = planCamera(frame.width / pixelsPerMetre, frame.height / pixelsPerMetre)
  const files = {
    [`plan/light/${name}.webp`]: greyAlpha(planFill(model, shadow, 'light', frame, camera)),
    [`plan/dark/${name}.webp`]: webp(
      planFill(model, shadow, 'dark', scaled(frame, darkScale), camera),
      webpQuality
    ),
    [`plan/ink/${name}.webp`]: greyAlpha(planInk(model, inkWidth, frame, camera))
  }
  if (!variant) files[`thumb/${name}.webp`] = webp(thumbnail(model, thumbnailSize), webpQuality)
  shadow.texture.dispose()
  model.traverse((object) => object.geometry?.dispose())
  const { size, top, ends } = model.userData
  return { files, footprint: { width: size.x, depth: size.z }, top, ends }
}

function scaled({ width, height }, scale) {
  return { width: Math.round(width * scale), height: Math.round(height * scale) }
}

/** Seen from straight above, the back of the stage at the top of the picture as in the editor. */
function planCamera(width, depth) {
  const camera = new THREE.OrthographicCamera(
    -width / 2,
    width / 2,
    depth / 2,
    -depth / 2,
    0.1,
    200
  )
  camera.up.set(0, 0, -1)
  camera.position.set(0, 40, 0)
  camera.lookAt(0, 0, 0)
  return camera
}

/** The stage's lights: the fill is lit, so its tops and sides read apart. */
function planScene() {
  const scene = new THREE.Scene()
  const { sky, sun } = stageLights()
  scene.add(sky, sun)
  return scene
}

/** The model in one material, as the Plan draws it. */
function dressed(model, material) {
  const copy = model.clone()
  copy.traverse((object) => {
    if (object.isMesh) object.material = material
  })
  return copy
}

function planFill(model, shadow, theme, frame, camera) {
  const look = PLAN_LOOKS[theme]
  const fill = new THREE.MeshLambertMaterial({ color: look.fill, ...PUSHED_BACK })
  const shade = new THREE.MeshBasicMaterial({
    color: '#000000',
    map: shadow.texture,
    transparent: true,
    depthWrite: false,
    opacity: look.shadow * shadow.strength
  })
  const shadowMesh = new THREE.Mesh(new THREE.PlaneGeometry(1, 1), shade)
  shadowMesh.rotation.x = -Math.PI / 2
  shadowMesh.scale.set(shadow.width, shadow.depth, 1)
  shadowMesh.position.y = 0.004
  const scene = planScene()
  scene.add(dressed(model, fill), shadowMesh)
  const picture = snapshot(scene, camera, frame)
  for (const disposable of [fill, shade, shadowMesh.geometry]) disposable.dispose()
  return picture
}

/**
 * The ink alone, as an alpha mask: the model is drawn into the depth buffer only, so an edge it
 * covers stays hidden. The colour is the element's, applied where the mask is drawn.
 */
function planInk(model, inkWidth, frame, camera) {
  const depthOnly = new THREE.MeshBasicMaterial({ colorWrite: false, ...PUSHED_BACK })
  const edges = planEdges(model)
  const lineGeometry = new LineSegmentsGeometry().setPositions(edges.attributes.position.array)
  const lineMaterial = new LineMaterial({
    color: '#000000',
    linewidth: inkWidth,
    resolution: new THREE.Vector2(frame.width, frame.height)
  })
  const lines = new LineSegments2(lineGeometry, lineMaterial)
  // After the model, so its depth is there to hide what it covers.
  lines.renderOrder = 1
  const scene = new THREE.Scene()
  scene.add(dressed(model, depthOnly), lines)
  const picture = snapshot(scene, camera, frame)
  for (const disposable of [depthOnly, edges, lineGeometry, lineMaterial]) disposable.dispose()
  return picture
}

/** Every crease sharper than PLAN_EDGE_ANGLE, plus the outline of the round parts, as one set of lines. */
function planEdges(model) {
  const parts = []
  for (const mesh of model.children) {
    if (mesh.isMesh && !mesh.userData.lightsUp)
      parts.push(new THREE.EdgesGeometry(mesh.geometry, PLAN_EDGE_ANGLE))
  }
  if (model.planOutline.length) {
    const outline = new THREE.BufferGeometry()
    outline.setAttribute('position', new THREE.Float32BufferAttribute(model.planOutline, 3))
    parts.push(outline)
  }
  const merged = mergeGeometries(parts, false)
  for (const part of parts) part.dispose()
  return merged
}

/**
 * The soft shadow of an element lit from straight above: its blurred footprint. Big things cast a
 * wide, dark one (a riser, a drum kit); a mic stand or a musician only a light one.
 */
function planShadow(model) {
  const { size } = model.userData
  const footprint = Math.sqrt(size.x * size.z)
  const spread = THREE.MathUtils.clamp(
    0.08 + Math.min(size.y, 1) * 0.1 + footprint * 0.08,
    0.1,
    0.32
  )
  // The blurred shape is a little larger than the footprint, so the shadow is still dark where it leaves the object.
  const grow = spread * 0.25
  const margin = grow + spread * 1.8
  const width = size.x + margin * 2
  const depth = size.z + margin * 2
  const pxPerMetre = Math.min(48, 512 / Math.max(width, depth))
  const footprintCanvas = planFootprint(model, { width, depth, pxPerMetre, grow })
  const canvas = document.createElement('canvas')
  canvas.width = footprintCanvas.width
  canvas.height = footprintCanvas.height
  const ctx = canvas.getContext('2d')
  // The shape is drawn off the canvas and only its blurred shadow lands on it: shadowBlur works in every browser, ctx.filter does not.
  const away = canvas.width + 64
  ctx.shadowColor = '#000000'
  ctx.shadowBlur = spread * pxPerMetre
  ctx.shadowOffsetX = away
  ctx.drawImage(footprintCanvas, -away, 0)
  const strength = THREE.MathUtils.clamp(0.4 + footprint * 0.35, 0.4, 1)
  return { texture: new THREE.CanvasTexture(canvas), width, depth, strength }
}

/**
 * The model seen from above, `grow` wider all round: every opaque triangle laid flat, so an arc of
 * panels or a stand casts its own shape and not its bounding box. Glass casts nothing.
 */
function planFootprint(model, { width, depth, pxPerMetre, grow }) {
  const canvas = document.createElement('canvas')
  canvas.width = Math.max(8, Math.ceil(width * pxPerMetre))
  canvas.height = Math.max(8, Math.ceil(depth * pxPerMetre))
  const ctx = canvas.getContext('2d')
  const px = (x) => (x + width / 2) * pxPerMetre
  const pz = (z) => (z + depth / 2) * pxPerMetre
  ctx.beginPath()
  for (const mesh of model.children) {
    if (!mesh.isMesh || mesh.userData.lightsUp || mesh.material.transparent) continue
    const position = mesh.geometry.attributes.position
    for (let i = 0; i + 2 < position.count; i += 3) {
      const [ax, az, bx, bz, cx, cz] = [i, i + 1, i + 2].flatMap((v) => [
        px(position.getX(v)),
        pz(position.getZ(v))
      ])
      // One winding for every triangle, so the nonzero fill makes a union and no two faces cancel out.
      const turn = (bx - ax) * (cz - az) - (cx - ax) * (bz - az)
      ctx.moveTo(ax, az)
      if (turn >= 0) {
        ctx.lineTo(bx, bz)
        ctx.lineTo(cx, cz)
      } else {
        ctx.lineTo(cx, cz)
        ctx.lineTo(bx, bz)
      }
      ctx.closePath()
    }
  }
  ctx.fillStyle = '#000000'
  ctx.fill('nonzero')
  // The stroke grows the shape, and gives the faces seen edge on (a panel, a tube) their thickness.
  ctx.strokeStyle = '#000000'
  ctx.lineWidth = Math.max(1, grow * 2 * pxPerMetre)
  ctx.lineJoin = 'round'
  ctx.stroke()
  return canvas
}

let thumbnailKit = null

function thumbnailScene() {
  if (thumbnailKit) return thumbnailKit
  const scene = new THREE.Scene()
  scene.environment = new THREE.PMREMGenerator(renderer).fromScene(
    new RoomEnvironment(),
    0.04
  ).texture
  scene.environmentIntensity = 0.7
  const key = new THREE.DirectionalLight('#ffffff', 2.4)
  key.position.set(-2, 5, 4)
  scene.add(new THREE.HemisphereLight('#ffffff', '#7d838c', 1.6), key)
  thumbnailKit = { scene, camera: new THREE.PerspectiveCamera(26, 1, 0.01, 200) }
  return thumbnailKit
}

/**
 * The catalogue tile: the model, or the part of it bake() says to frame, seen from the front and a
 * little above, at the size tileShare() gives it.
 */
function thumbnail(model, size) {
  const { scene, camera } = thumbnailScene()
  const picture = model.clone()
  // What a musician faces is pictured from their side, the side people know it by: keys, pads, a lens, not a back.
  if (model.userData.facesUpstage) picture.rotation.y = Math.PI
  scene.add(picture)
  const { radius } = model.tile
  const centre = model.tile.centre.clone().applyEuler(picture.rotation)
  const framed = radius / tileShare(radius)
  const distance = framed / Math.sin(THREE.MathUtils.degToRad(camera.fov / 2))
  camera.position
    .copy(centre)
    .addScaledVector(new THREE.Vector3(0.62, 0.58, 1).normalize(), distance)
  camera.lookAt(centre)
  const tile = snapshot(scene, camera, { width: size, height: size })
  scene.remove(picture)
  return tile
}

/** Renders into the renderer's canvas, which the picture is then read from before the next render. */
function snapshot(scene, camera, { width, height }) {
  renderer.setSize(width, height, false)
  renderer.render(scene, camera)
  return renderer.domElement
}

function webp(canvas, quality) {
  return { webp: canvas.toDataURL('image/webp', quality).split(',')[1] }
}

/**
 * Two bytes a pixel, base64: the luma and the alpha, which render.js hands to cwebp. The light fill is
 * grey within a few levels (only the floor's bounce light tints it), and the ink is black.
 */
function greyAlpha(canvas) {
  const { width, height } = canvas
  const copy = document.createElement('canvas')
  copy.width = width
  copy.height = height
  const context = copy.getContext('2d')
  context.drawImage(canvas, 0, 0)
  const rgba = context.getImageData(0, 0, width, height).data
  const pixels = new Uint8Array(width * height * 2)
  for (let i = 0, j = 0; i < rgba.length; i += 4, j += 2) {
    pixels[j] = Math.round(0.2126 * rgba[i] + 0.7152 * rgba[i + 1] + 0.0722 * rgba[i + 2])
    pixels[j + 1] = rgba[i + 3]
  }
  let binary = ''
  for (let i = 0; i < pixels.length; i += 0x8000)
    binary += String.fromCharCode(...pixels.subarray(i, i + 0x8000))
  return { greyAlpha: btoa(binary), width, height }
}
