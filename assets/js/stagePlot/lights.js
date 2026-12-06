import * as THREE from 'three'

/** The stage's light, one rig for the 3D views and the Plan's pictures, so both are lit alike. */
export function stageLights() {
  const sun = new THREE.DirectionalLight('#ffffff', 2.3)
  sun.position.set(-5, 12, 8)

  return { sky: new THREE.HemisphereLight('#ffffff', '#7d838c', 1.4), sun }
}
