/**
 * An object whose every property is made by its factory on first read, then kept. The models read
 * `MAT.tolex` as a plain property, while nothing draws a canvas until a model is built.
 */
export function lazyRecord(factories) {
  const made = {}
  const record = {}
  for (const [name, make] of Object.entries(factories)) {
    Object.defineProperty(record, name, {
      enumerable: true,
      get: () => {
        made[name] ??= make()
        return made[name]
      }
    })
  }
  return record
}
