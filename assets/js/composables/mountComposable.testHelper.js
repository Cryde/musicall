import { createRenderer } from 'vue'

const { createApp } = createRenderer({
  createComment: () => ({}),
  insert: () => {},
  remove: () => {},
  parentNode: () => null,
  nextSibling: () => null
})

/** Runs a composable in a component that draws nothing, so its lifecycle hooks fire without a browser. */
export function mountComposable(composable) {
  let result = null
  const app = createApp({
    setup() {
      result = composable()
      return () => null
    }
  })
  app.mount({})
  return { result, unmount: () => app.unmount() }
}

/** Every answer already given has been handled. */
export function settled() {
  return new Promise((resolve) => setImmediate(resolve))
}
