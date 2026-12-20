// What the model tests share: the budget every model keeps, and a canvas that draws nothing (#1540),
// so the models that paint their textures, a guitar's body or an amp's grille, build under `npm test`.
// Node only, for the tests.

export const MAX_TRIANGLES = 10000
export const MAX_MATERIALS = 8

/** A baked model's meshes: one per material. */
export const meshes = (model) => model.children.filter((child) => child.isMesh)

export const triangles = (model) =>
  meshes(model).reduce((sum, mesh) => sum + mesh.geometry.attributes.position.count / 3, 0)

// A class, so the proxy answers `new` as well as a call: every call is accepted and every gradient,
// pattern or path is another such object.
const inert = new Proxy(class {}, {
  get: (_target, name) => (name === Symbol.toPrimitive ? () => 0 : inert),
  set: () => true,
  apply: () => inert,
  construct: () => inert
})

/** Gives `document` a canvas and the global scope a Path2D, both drawing nothing. */
export function drawNothing() {
  globalThis.document = { createElement: () => ({ getContext: () => inert }) }
  globalThis.Path2D = inert
}
