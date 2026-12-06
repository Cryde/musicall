// « Lumière »: the lights, their beam and lens tinted in the element's colour.
import * as THREE from 'three'
import { add, beam, boxG, cylG, facingUpstage, rboxG } from '../../geometry.js'
import { beamMaterial, lensMaterial, MAT } from '../../materials.js'

function buildParCan(root, { colour }) {
  const inner = facingUpstage(root)
  add(inner, rboxG(0.3, 0.02, 0.2, 0.006), MAT.plastic, 0, 0.01, 0)
  for (const side of [-1, 1]) add(inner, boxG(0.012, 0.2, 0.05), MAT.plastic, side * 0.135, 0.11, 0)
  const can = new THREE.Group()
  can.position.set(0, 0.17, 0)
  can.rotation.x = THREE.MathUtils.degToRad(50)
  inner.add(can)
  add(can, cylG(0.105, 0.09, 0.3, 24), MAT.plastic)
  add(can, new THREE.TorusGeometry(0.105, 0.01, 8, 28), MAT.plastic, 0, 0.15, 0, Math.PI / 2)
  add(can, new THREE.CircleGeometry(0.098, 28), lensMaterial(colour), 0, 0.151, 0, -Math.PI / 2)
  beam(
    add(
      can,
      new THREE.ConeGeometry(0.9, 3.2, 32, 1, true),
      beamMaterial(colour),
      0,
      0.151 + 1.6,
      0,
      Math.PI
    )
  )
}

function buildLightBar(root, { colour }) {
  const inner = facingUpstage(root)
  for (const side of [-1, 1]) add(inner, boxG(0.05, 0.1, 0.12), MAT.plastic, side * 0.42, 0.05, 0)
  const bar = new THREE.Group()
  bar.position.set(0, 0.11, 0)
  bar.rotation.x = -0.5
  inner.add(bar)
  add(bar, rboxG(1.0, 0.085, 0.09, 0.01), MAT.plastic)
  for (let i = 0; i < 12; i++)
    add(bar, boxG(0.05, 0.05, 0.006), lensMaterial(colour), -0.4125 + i * 0.075, 0, 0.046)
}

function buildStrobe(root) {
  const inner = facingUpstage(root)
  add(inner, rboxG(0.32, 0.02, 0.2, 0.006), MAT.plastic, 0, 0.01, 0)
  for (const side of [-1, 1]) add(inner, boxG(0.012, 0.16, 0.05), MAT.plastic, side * 0.19, 0.09, 0)
  const body = new THREE.Group()
  body.position.set(0, 0.15, 0)
  body.rotation.x = -0.45
  inner.add(body)
  add(body, rboxG(0.36, 0.17, 0.13, 0.012), MAT.plastic)
  add(body, new THREE.PlaneGeometry(0.31, 0.12), MAT.strobeLens, 0, 0, 0.066)
}

/** The slugs whose model takes the element's colour, so the 3D view builds one per colour. */
export const COLOURED = ['par_can', 'light_bar']

export const BUILDERS = {
  par_can: buildParCan,
  light_bar: buildLightBar,
  strobe: buildStrobe
}
