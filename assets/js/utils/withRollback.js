/**
 * Runs `build`, handing it `onRollback(release)` to register how to give back each thing it takes.
 * If `build` throws, every release registered so far runs, the last first, and the error is thrown
 * again: a failure halfway leaves nothing held. A release that throws in turn stops neither the
 * others nor the first error.
 *
 * @template T
 * @param {(onRollback: (release: () => void) => void) => T} build
 * @returns {T}
 */
export function withRollback(build) {
  const releases = []
  try {
    return build((release) => releases.push(release))
  } catch (error) {
    for (const release of releases.reverse()) {
      try {
        release()
      } catch {
        // The first error is the one the caller needs.
      }
    }
    throw error
  }
}
