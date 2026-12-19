// A model is built from dozens of primitives, then merged into one mesh per material, so a drum kit
// costs about six draw calls instead of a hundred. What lights up is merged apart, on its own layer.
import * as THREE from 'three'
import { mergeGeometries } from 'three/addons/utils/BufferGeometryUtils.js'
import { lightsUp } from './geometry.js'

const KEPT_ATTRIBUTES = ['position', 'normal', 'uv']
const SILHOUETTE_SEGMENTS = 28

/**
 * A sphere or a capsule has no crease for EdgesGeometry to ink, so a head or a mic ball would be
 * a white blob on the plan. Its outline as seen from above is added instead: the equator of a
 * sphere, the widest ring of an upright capsule.
 */
function silhouette(mesh, into) {
  const radius = mesh.geometry.parameters.radius
  const isSphere = mesh.geometry.type === 'SphereGeometry'
  const centre = new THREE.Vector3().setFromMatrixPosition(mesh.matrixWorld)
  const scale = new THREE.Vector3().setFromMatrixScale(mesh.matrixWorld)
  const point = (angle) => {
    if (isSphere)
      return new THREE.Vector3(
        Math.cos(angle) * radius * scale.x,
        0,
        Math.sin(angle) * radius * scale.x
      ).add(centre)
    return new THREE.Vector3(Math.cos(angle) * radius, 0, Math.sin(angle) * radius).applyMatrix4(
      mesh.matrixWorld
    )
  }
  for (let i = 0; i < SILHOUETTE_SEGMENTS; i++) {
    const a = point((i / SILHOUETTE_SEGMENTS) * Math.PI * 2)
    const b = point(((i + 1) / SILHOUETTE_SEGMENTS) * Math.PI * 2)
    into.push(a.x, a.y, a.z, b.x, b.y, b.z)
  }
}

/**
 * A rounded box has no crease sharp enough to ink either, so a table top or a cabinet would be a
 * blank block on the plan. The part planOutlined() names gets the rectangle it covers from above.
 */
function outlineFromAbove(mesh, into) {
  const { min, max } = new THREE.Box3().setFromObject(mesh, true)
  const corners = [
    [min.x, min.z],
    [max.x, min.z],
    [max.x, max.z],
    [min.x, max.z]
  ].map(([x, z]) => new THREE.Vector3(x, max.y, z))
  corners.forEach((a, i) => {
    const b = corners[(i + 1) % corners.length]
    into.push(a.x, a.y, a.z, b.x, b.y, b.z)
  })
}

/** A primitive's geometry in its model's frame, with the attributes every merged geometry shares. */
function placed(object) {
  const geometry = object.geometry.index ? object.geometry.toNonIndexed() : object.geometry.clone()
  geometry.applyMatrix4(object.matrixWorld)
  for (const name of Object.keys(geometry.attributes)) {
    if (!KEPT_ATTRIBUTES.includes(name)) geometry.deleteAttribute(name)
  }
  geometry.clearGroups()
  return geometry
}

function addTo(buckets, object) {
  if (!buckets.has(object.material)) buckets.set(object.material, [])
  buckets.get(object.material).push(placed(object))
}

const merged = (material, geometries) =>
  new THREE.Mesh(mergeGeometries(geometries, false), material)

export function bake(root) {
  root.updateMatrixWorld(true)
  const buckets = new Map()
  const lit = new Map()
  const outline = []
  let facesUpstage = false
  let subject = null
  let top = null
  let ends = null
  let hazy = false
  root.traverse((object) => {
    if (object.userData.facesUpstage) facesUpstage = true
    if (object.userData.fixedEnds) ends = object.userData.fixedEnds
    if (object.userData.hazes) hazy = true
    if (object.userData.tileSubject) subject = new THREE.Box3().setFromObject(object, true)
    if (object.userData.carries)
      top = Math.max(top ?? 0, new THREE.Box3().setFromObject(object, true).max.y)
    if (!object.isMesh) return
    if (object.userData.lightsUp) {
      addTo(lit, object)
      return
    }
    if (object.geometry.type === 'SphereGeometry' || object.geometry.type === 'CapsuleGeometry')
      silhouette(object, outline)
    if (object.userData.planOutlined) outlineFromAbove(object, outline)
    addTo(buckets, object)
  })

  const baked = new THREE.Group()
  for (const [material, geometries] of buckets) {
    const mesh = merged(material, geometries)
    // The shadow pass ignores opacity, so glass or acrylic would cast a solid shadow.
    mesh.castShadow = !material.isMeshBasicMaterial && !material.transparent
    mesh.receiveShadow = true
    baked.add(mesh)
  }
  const bounds = new THREE.Box3().setFromObject(baked)
  baked.userData.size = bounds.getSize(new THREE.Vector3())
  baked.userData.radius = Math.max(
    Math.abs(bounds.min.x),
    Math.abs(bounds.max.x),
    Math.abs(bounds.min.z),
    Math.abs(bounds.max.z)
  )
  baked.userData.facesUpstage = facesUpstage
  // How high what stands on the model stands, or null when nothing does: carryingTop() names the part.
  baked.userData.top = top
  // What the plot does not stretch of a resizable model, or null: fixedEnds() names it.
  baked.userData.ends = ends
  baked.userData.hazes = hazy
  // Not in userData, which clone() copies through JSON for every element.
  baked.planOutline = outline
  // What the catalogue tile frames: the part tileSubject() names, or the whole model.
  const framed = subject ?? bounds
  baked.tile = {
    centre: framed.getCenter(new THREE.Vector3()),
    radius: framed.getSize(new THREE.Vector3()).length() / 2
  }

  // After the size: a beam is no part of the model's body.
  for (const [material, geometries] of lit) baked.add(lightsUp(merged(material, geometries)))
  return baked
}
