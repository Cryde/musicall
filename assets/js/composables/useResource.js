import { onMounted, reactive, toValue, watch } from 'vue'

/**
 * What one block of a page reads from the server, so that a failure never passes for « nothing ».
 * Read on mount, then by `read()`, which starts over, or `read({ quiet: true })`, which leaves the
 * screen as it is until the answer and keeps it on a failure.
 *
 * `enabled` false skips the request, for a read the member may not make. The data goes when it turns
 * false, and is read when it turns true.
 *
 * `set()` puts in data the screen already holds, such as an answer the server just returned, and
 * drops any read still on its way, which would otherwise land after it with the older state.
 *
 * @param {() => Promise<unknown>} load
 * @param {object} [options]
 * @param {import('vue').MaybeRefOrGetter<boolean>} [options.enabled]
 * @returns {{ data: unknown, isLoading: boolean, failed: boolean, read: (options?: { quiet?: boolean }) => Promise<void>, set: (data: unknown) => void }} reactive
 */
export function useResource(load, { enabled = true } = {}) {
  // Only the latest read may write: two can overlap, and the older one can answer last.
  let latestRead = 0

  const resource = reactive({ data: null, isLoading: true, failed: false, read, set })

  function set(data) {
    latestRead++
    Object.assign(resource, { data, isLoading: false, failed: false })
  }

  async function read({ quiet = false } = {}) {
    if (!toValue(enabled)) {
      set(null)
      return
    }
    const thisRead = ++latestRead
    if (!quiet) Object.assign(resource, { data: null, isLoading: true, failed: false })
    try {
      const data = await load()
      if (thisRead === latestRead) set(data)
    } catch {
      // A quiet read finds it loading when it overtook another read: nothing is on screen to keep.
      if (thisRead === latestRead && resource.isLoading) {
        Object.assign(resource, { isLoading: false, failed: true })
      }
    }
  }

  onMounted(() => read())
  watch(
    () => toValue(enabled),
    () => read()
  )

  return resource
}
