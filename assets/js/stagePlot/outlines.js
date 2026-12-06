import * as THREE from 'three'

/** A closed smooth outline through control points [x, y], as evenly spaced Vector2s, anticlockwise. */
export function smoothOutline(controls, samples = 96) {
  const curve = new THREE.CatmullRomCurve3(
    controls.map(([x, y]) => new THREE.Vector3(x, y, 0)),
    true,
    'centripetal'
  )
  const points = curve
    .getSpacedPoints(samples)
    .slice(0, samples)
    .map((point) => new THREE.Vector2(point.x, point.y))
  return THREE.ShapeUtils.isClockWise(points) ? points.reverse() : points
}

/** The control points of a symmetric outline from its right half, listed bottom centre to top centre. */
export function mirrored(half) {
  return [
    ...half,
    ...half
      .slice(1, -1)
      .reverse()
      .map(([x, y]) => [-x, y])
  ]
}

export function electricGuitarOutline() {
  return smoothOutline([
    [0, 0],
    [0.08, 0.01],
    [0.14, 0.045],
    [0.163, 0.1],
    [0.16, 0.16],
    [0.14, 0.215],
    [0.126, 0.255],
    [0.134, 0.3],
    [0.144, 0.34],
    [0.138, 0.378],
    [0.118, 0.405],
    [0.098, 0.41],
    [0.084, 0.395],
    [0.068, 0.368],
    [0.046, 0.352],
    [0, 0.35],
    [-0.046, 0.356],
    [-0.07, 0.384],
    [-0.086, 0.42],
    [-0.102, 0.447],
    [-0.124, 0.443],
    [-0.142, 0.415],
    [-0.15, 0.37],
    [-0.147, 0.32],
    [-0.134, 0.27],
    [-0.14, 0.22],
    [-0.158, 0.165],
    [-0.164, 0.1],
    [-0.143, 0.045],
    [-0.083, 0.01]
  ])
}

export function violinOutline() {
  return smoothOutline(
    mirrored([
      [0, 0],
      [0.045, 0.004],
      [0.08, 0.02],
      [0.098, 0.048],
      [0.1025, 0.085],
      [0.098, 0.115],
      [0.089, 0.131],
      [0.095, 0.142],
      [0.072, 0.15],
      [0.06, 0.165],
      [0.056, 0.18],
      [0.058, 0.196],
      [0.066, 0.21],
      [0.083, 0.222],
      [0.077, 0.232],
      [0.081, 0.255],
      [0.0825, 0.275],
      [0.078, 0.302],
      [0.063, 0.328],
      [0.035, 0.348],
      [0, 0.355]
    ]),
    120
  )
}
